-- =====================================================================
-- SnapRent - 03_views_functions_triggers.sql (PostgreSQL 12+) [REVISI v2]
-- Logika bisnis dasar di level database mengikuti alur 7 tahap.
-- Fitur pengembalian bertahap per item & denda 50k+sewa harian diterapkan
-- melalui folder migration/ setelah file ini dan seed/ dijalankan.
-- =====================================================================

-- ---------------------------------------------------------------------
-- 0. Helper: durasi sewa (hari), dibulatkan ke atas per 24 jam, minimal 1
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_hitung_durasi_hari(p_mulai TIMESTAMP, p_kembali TIMESTAMP)
RETURNS INTEGER LANGUAGE sql IMMUTABLE AS $$
    SELECT GREATEST(1, CEIL(EXTRACT(EPOCH FROM (p_kembali - p_mulai))::NUMERIC / 86400)::INTEGER);
$$;

-- ---------------------------------------------------------------------
-- 1. Nomor transaksi otomatis: YYYYMMDD + urut 2 digit (mis. 2026111101)
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION trg_transaksi_before_insert() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
DECLARE
    v_prefix VARCHAR(8);
    v_urut   INTEGER;
BEGIN
    IF NEW.nomor_transaksi IS NULL THEN
        v_prefix := to_char(COALESCE(NEW.tanggal_waktu_pemesanan, CURRENT_TIMESTAMP), 'YYYYMMDD');
        PERFORM pg_advisory_xact_lock(hashtext('nomor_transaksi' || v_prefix));
        SELECT COALESCE(MAX(SUBSTRING(nomor_transaksi FROM 9)::INTEGER), 0) + 1
          INTO v_urut
          FROM transaksi
         WHERE nomor_transaksi LIKE v_prefix || '%';
        NEW.nomor_transaksi := v_prefix || LPAD(v_urut::TEXT, 2, '0');
    END IF;
    RETURN NEW;
END;
$$;

CREATE TRIGGER trg_transaksi_before_insert
    BEFORE INSERT ON transaksi
    FOR EACH ROW EXECUTE FUNCTION trg_transaksi_before_insert();

-- ---------------------------------------------------------------------
-- 2. Cek ketersediaan per unit fisik (id_barang) pada rentang waktu tertentu
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_unit_tersedia(
    p_id_barang          INTEGER,
    p_mulai              TIMESTAMP,
    p_kembali            TIMESTAMP,
    p_kecuali_transaksi  INTEGER DEFAULT NULL
) RETURNS BOOLEAN
LANGUAGE sql STABLE AS $$
    SELECT EXISTS (
        SELECT 1
          FROM barang b
         WHERE b.id_barang = p_id_barang
           AND b.status_barang = 'aktif'
    )
    AND NOT EXISTS (
        SELECT 1
          FROM detail_transaksi dt
          JOIN transaksi t ON t.id_transaksi = dt.id_transaksi
         WHERE dt.id_barang = p_id_barang
           AND t.status_transaksi IN ('menunggu_verifikasi', 'menunggu_diambil', 'disewa')
           AND (p_kecuali_transaksi IS NULL OR t.id_transaksi <> p_kecuali_transaksi)
           AND t.tanggal_waktu_rencana_ambil < p_kembali
           AND p_mulai < CASE
                   WHEN t.status_transaksi = 'disewa' AND t.tanggal_waktu_aktual_kembali IS NULL
                       THEN GREATEST(t.tanggal_waktu_rencana_kembali, CURRENT_TIMESTAMP)
                   ELSE t.tanggal_waktu_rencana_kembali
               END
    );
$$;

-- ---------------------------------------------------------------------
-- 3. Trigger BEFORE INSERT/UPDATE pada detail_transaksi (versi dasar)
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION trg_detail_before_write() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
DECLARE
    v_mulai       TIMESTAMP;
    v_kembali     TIMESTAMP;
    v_status_trx  VARCHAR(20);
    v_status_brg  VARCHAR(15);
    v_kode_brg    VARCHAR(30);
    v_harga       NUMERIC(12,2);
    v_cek         BOOLEAN := TRUE;
BEGIN
    SELECT status_barang, kode_barang, harga_sewa_per_hari
      INTO v_status_brg, v_kode_brg, v_harga
      FROM barang
     WHERE id_barang = NEW.id_barang
       FOR NO KEY UPDATE;

    SELECT tanggal_waktu_rencana_ambil, tanggal_waktu_rencana_kembali, status_transaksi
      INTO v_mulai, v_kembali, v_status_trx
      FROM transaksi
     WHERE id_transaksi = NEW.id_transaksi;

    IF TG_OP = 'UPDATE' THEN
        v_cek := (NEW.id_barang <> OLD.id_barang
                  OR NEW.id_transaksi <> OLD.id_transaksi);
    END IF;

    IF v_cek THEN
        IF v_status_brg IS NOT NULL AND v_status_brg <> 'aktif' THEN
            RAISE EXCEPTION 'Unit barang % (%) tidak dapat disewa (status: %)',
                v_kode_brg, NEW.id_barang, v_status_brg;
        END IF;

        IF v_mulai IS NOT NULL
           AND v_status_trx IN ('menunggu_verifikasi', 'menunggu_diambil', 'disewa')
           AND NOT fn_unit_tersedia(NEW.id_barang, v_mulai, v_kembali, NEW.id_transaksi) THEN
            RAISE EXCEPTION 'Unit barang % (%) sudah dipesan/disewa pada rentang waktu tersebut',
                v_kode_brg, NEW.id_barang;
        END IF;
    END IF;

    IF NEW.harga_sewa_per_hari IS NULL THEN
        NEW.harga_sewa_per_hari := v_harga;
    END IF;

    NEW.subtotal_sewa := NEW.harga_sewa_per_hari * fn_hitung_durasi_hari(v_mulai, v_kembali);

    RETURN NEW;
END;
$$;

CREATE TRIGGER trg_detail_before_write
    BEFORE INSERT OR UPDATE ON detail_transaksi
    FOR EACH ROW EXECUTE FUNCTION trg_detail_before_write();

-- ---------------------------------------------------------------------
-- 4. Sinkronisasi total_tagihan, total_dibayar, dan status_pembayaran
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_refresh_keuangan_transaksi(p_id_transaksi INTEGER)
RETURNS VOID LANGUAGE sql AS $$
    UPDATE transaksi t
       SET total_tagihan = d.total_sewa + t.total_denda_keterlambatan + t.total_biaya_kerusakan,
           total_dibayar = p.total_verif,
           status_pembayaran = CASE
               WHEN t.status_transaksi IN ('menunggu_diambil', 'disewa', 'selesai') THEN
                   CASE
                       WHEN p.total_verif >= (d.total_sewa + t.total_denda_keterlambatan + t.total_biaya_kerusakan)
                       THEN 'lunas'
                       ELSE 'belum_lunas'
                   END
               ELSE t.status_pembayaran
           END
      FROM (SELECT COALESCE(SUM(dt.subtotal_sewa), 0) AS total_sewa
              FROM detail_transaksi dt
             WHERE dt.id_transaksi = p_id_transaksi) d,
           (SELECT COALESCE(SUM(pb.nominal_pembayaran) FILTER (WHERE pb.status_verifikasi = 'terverifikasi'), 0) AS total_verif
              FROM pembayaran pb
             WHERE pb.id_transaksi = p_id_transaksi) p
     WHERE t.id_transaksi = p_id_transaksi;
$$;

CREATE OR REPLACE FUNCTION trg_detail_after_write() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        PERFORM fn_refresh_keuangan_transaksi(OLD.id_transaksi);
    ELSE
        PERFORM fn_refresh_keuangan_transaksi(NEW.id_transaksi);
    END IF;
    RETURN NULL;
END;
$$;

CREATE TRIGGER trg_detail_after_write
    AFTER INSERT OR UPDATE OR DELETE ON detail_transaksi
    FOR EACH ROW EXECUTE FUNCTION trg_detail_after_write();

CREATE OR REPLACE FUNCTION trg_pembayaran_after_write() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        PERFORM fn_refresh_keuangan_transaksi(OLD.id_transaksi);
    ELSE
        PERFORM fn_refresh_keuangan_transaksi(NEW.id_transaksi);
    END IF;
    RETURN NULL;
END;
$$;

CREATE TRIGGER trg_pembayaran_after_write
    AFTER INSERT OR UPDATE OR DELETE ON pembayaran
    FOR EACH ROW EXECUTE FUNCTION trg_pembayaran_after_write();

-- ---------------------------------------------------------------------
-- 5. Mesin status transaksi (BEFORE UPDATE pada transaksi)
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION trg_transaksi_before_update() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
DECLARE
    v_det        RECORD;
    v_ditahan    INTEGER;
    v_ktp        INTEGER;
BEGIN
    IF NEW.status_transaksi <> OLD.status_transaksi THEN

        IF NOT (   (OLD.status_transaksi = 'menunggu_verifikasi' AND NEW.status_transaksi IN ('menunggu_diambil', 'dibatalkan'))
                OR (OLD.status_transaksi = 'menunggu_diambil'    AND NEW.status_transaksi IN ('disewa', 'dibatalkan'))
                OR (OLD.status_transaksi = 'disewa'              AND NEW.status_transaksi = 'selesai')) THEN
            RAISE EXCEPTION 'Perubahan status % -> % tidak diizinkan', OLD.status_transaksi, NEW.status_transaksi;
        END IF;

        IF NEW.status_transaksi = 'dibatalkan'
           AND OLD.status_transaksi = 'menunggu_diambil'
           AND CURRENT_DATE <= OLD.tanggal_waktu_rencana_ambil::DATE THEN
            RAISE EXCEPTION 'Booking belum melewati batas ambil (Hari-H) dan belum dapat dibatalkan';
        END IF;

        IF NEW.status_transaksi = 'disewa' THEN
            IF NEW.tanggal_waktu_aktual_ambil IS NULL
               OR NEW.tanggal_waktu_aktual_ambil::DATE <> NEW.tanggal_waktu_rencana_ambil::DATE THEN
                RAISE EXCEPTION 'Pengambilan barang wajib pada Hari-H tanggal rencana ambil (%)',
                    NEW.tanggal_waktu_rencana_ambil::DATE;
            END IF;
            IF NEW.status_pembayaran <> 'lunas' THEN
                RAISE EXCEPTION 'Tagihan harus lunas sebelum sewa dimulai';
            END IF;
            SELECT COUNT(*) FILTER (WHERE status_jaminan = 'ditahan'),
                   COUNT(*) FILTER (WHERE status_jaminan = 'ditahan' AND jenis_jaminan = 'KTP')
              INTO v_ditahan, v_ktp
              FROM jaminan
             WHERE id_transaksi = NEW.id_transaksi;
            IF v_ditahan < 3 OR v_ktp < 1 THEN
                RAISE EXCEPTION 'Jaminan belum lengkap: butuh 1 KTP asli + 2 kartu identitas pendukung (tercatat: % kartu, % KTP)',
                    v_ditahan, v_ktp;
            END IF;
        END IF;

        IF NEW.status_transaksi = 'selesai' THEN
            IF NEW.status_pembayaran <> 'lunas' THEN
                RAISE EXCEPTION 'Tagihan (termasuk denda/kerusakan) belum lunas';
            END IF;
            IF EXISTS (SELECT 1 FROM jaminan
                        WHERE id_transaksi = NEW.id_transaksi AND status_jaminan = 'ditahan') THEN
                RAISE EXCEPTION 'Masih ada jaminan yang ditahan; kembalikan terlebih dahulu';
            END IF;
        END IF;
    END IF;

    -- Jadwal berubah pada transaksi yang menahan unit -> cek ulang ketersediaan semua unit
    IF NEW.status_transaksi IN ('menunggu_verifikasi', 'menunggu_diambil', 'disewa')
       AND (NEW.tanggal_waktu_rencana_ambil <> OLD.tanggal_waktu_rencana_ambil
            OR NEW.tanggal_waktu_rencana_kembali <> OLD.tanggal_waktu_rencana_kembali) THEN
        FOR v_det IN
            SELECT id_barang FROM detail_transaksi WHERE id_transaksi = NEW.id_transaksi
        LOOP
            IF NOT fn_unit_tersedia(
                   v_det.id_barang,
                   NEW.tanggal_waktu_rencana_ambil,
                   NEW.tanggal_waktu_rencana_kembali,
                   NEW.id_transaksi
               ) THEN
                RAISE EXCEPTION 'Unit barang % tidak tersedia pada jadwal baru', v_det.id_barang;
            END IF;
        END LOOP;
    END IF;

    RETURN NEW;
END;
$$;

CREATE TRIGGER trg_transaksi_before_update
    BEFORE UPDATE ON transaksi
    FOR EACH ROW EXECUTE FUNCTION trg_transaksi_before_update();

-- Jadwal berubah -> subtotal_sewa detail dihitung ulang
CREATE OR REPLACE FUNCTION trg_transaksi_after_update() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.tanggal_waktu_rencana_ambil <> OLD.tanggal_waktu_rencana_ambil
       OR NEW.tanggal_waktu_rencana_kembali <> OLD.tanggal_waktu_rencana_kembali THEN
        UPDATE detail_transaksi
           SET harga_sewa_per_hari = harga_sewa_per_hari
         WHERE id_transaksi = NEW.id_transaksi;
    END IF;
    RETURN NULL;
END;
$$;

CREATE TRIGGER trg_transaksi_after_update
    AFTER UPDATE ON transaksi
    FOR EACH ROW EXECUTE FUNCTION trg_transaksi_after_update();

-- ---------------------------------------------------------------------
-- 6. Prosedur alur admin
-- ---------------------------------------------------------------------

CREATE OR REPLACE PROCEDURE sp_setujui_booking(p_id_transaksi INTEGER, p_id_admin INTEGER)
LANGUAGE plpgsql AS $$
DECLARE
    v_ada_bayar BOOLEAN;
BEGIN
    SELECT EXISTS (
        SELECT 1 FROM pembayaran
         WHERE id_transaksi = p_id_transaksi
           AND status_verifikasi = 'menunggu_verifikasi'
    ) INTO v_ada_bayar;

    IF NOT v_ada_bayar THEN
        RAISE EXCEPTION 'Tidak ada data pembayaran menunggu_verifikasi pada transaksi %', p_id_transaksi;
    END IF;

    UPDATE transaksi
       SET status_transaksi = 'menunggu_diambil',
           id_admin         = p_id_admin
     WHERE id_transaksi = p_id_transaksi
       AND status_transaksi = 'menunggu_verifikasi';
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Transaksi % tidak ditemukan atau tidak berstatus menunggu_verifikasi', p_id_transaksi;
    END IF;

    UPDATE pembayaran
       SET status_verifikasi        = 'terverifikasi',
           id_admin_verifikator     = p_id_admin,
           tanggal_waktu_verifikasi = CURRENT_TIMESTAMP
     WHERE id_transaksi = p_id_transaksi
       AND status_verifikasi = 'menunggu_verifikasi';

    PERFORM fn_refresh_keuangan_transaksi(p_id_transaksi);
END;
$$;

CREATE OR REPLACE PROCEDURE sp_batalkan_booking(p_id_transaksi INTEGER, p_id_admin INTEGER)
LANGUAGE plpgsql AS $$
DECLARE
    v_status_awal VARCHAR(20);
BEGIN
    SELECT status_transaksi INTO v_status_awal
      FROM transaksi
     WHERE id_transaksi = p_id_transaksi
       AND status_transaksi IN ('menunggu_verifikasi', 'menunggu_diambil')
       FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Transaksi % tidak ditemukan atau tidak dapat dibatalkan', p_id_transaksi;
    END IF;

    IF v_status_awal = 'menunggu_verifikasi' THEN
        UPDATE pembayaran
           SET status_verifikasi        = 'ditolak',
               id_admin_verifikator     = p_id_admin,
               tanggal_waktu_verifikasi = CURRENT_TIMESTAMP
         WHERE id_transaksi = p_id_transaksi
           AND status_verifikasi = 'menunggu_verifikasi';

        UPDATE transaksi
           SET status_pembayaran = 'ditolak',
               status_transaksi  = 'dibatalkan',
               id_admin          = p_id_admin
         WHERE id_transaksi = p_id_transaksi;
    ELSE
        UPDATE transaksi
           SET status_pembayaran = 'hangus',
               status_transaksi  = 'dibatalkan',
               id_admin          = p_id_admin
         WHERE id_transaksi = p_id_transaksi;

        UPDATE pembayaran
           SET status_verifikasi        = 'hangus',
               id_admin_verifikator     = p_id_admin,
               tanggal_waktu_verifikasi = CURRENT_TIMESTAMP
         WHERE id_transaksi = p_id_transaksi
           AND status_verifikasi = 'terverifikasi';
    END IF;
END;
$$;

CREATE OR REPLACE PROCEDURE sp_catat_pembayaran(
    p_id_transaksi        INTEGER,
    p_id_admin            INTEGER,
    p_jenis_pembayaran    VARCHAR DEFAULT 'pelunasan',
    p_metode_pembayaran   VARCHAR DEFAULT 'tunai',
    p_nominal             NUMERIC DEFAULT NULL,
    p_path_bukti          VARCHAR DEFAULT NULL,
    p_catatan             TEXT    DEFAULT NULL
)
LANGUAGE plpgsql AS $$
DECLARE
    v_sisa    NUMERIC(12,2);
    v_nominal NUMERIC(12,2);
BEGIN
    SELECT GREATEST(total_tagihan - total_dibayar, 0)
      INTO v_sisa
      FROM transaksi
     WHERE id_transaksi = p_id_transaksi
       AND status_transaksi IN ('menunggu_diambil', 'disewa')
       FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Pembayaran hanya dapat dicatat untuk transaksi menunggu_diambil/disewa (id %)', p_id_transaksi;
    END IF;

    v_nominal := COALESCE(p_nominal, v_sisa);
    IF v_nominal <= 0 THEN
        RAISE EXCEPTION 'Nominal pembayaran harus lebih dari 0 (sisa tagihan saat ini: %)', v_sisa;
    END IF;

    INSERT INTO pembayaran (
        id_transaksi, id_admin_verifikator, jenis_pembayaran, metode_pembayaran,
        nominal_pembayaran, path_bukti_pembayaran, status_verifikasi,
        tanggal_waktu_bayar, tanggal_waktu_verifikasi, catatan_pembayaran
    ) VALUES (
        p_id_transaksi, p_id_admin, p_jenis_pembayaran, p_metode_pembayaran,
        v_nominal, p_path_bukti, 'terverifikasi',
        CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, p_catatan
    );
END;
$$;

CREATE OR REPLACE PROCEDURE sp_mulai_sewa(
    p_id_transaksi  INTEGER,
    p_waktu_ambil   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)
LANGUAGE plpgsql AS $$
BEGIN
    UPDATE transaksi
       SET status_transaksi           = 'disewa',
           tanggal_waktu_aktual_ambil = p_waktu_ambil
     WHERE id_transaksi = p_id_transaksi
       AND status_transaksi = 'menunggu_diambil';
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Transaksi % tidak ditemukan atau tidak berstatus menunggu_diambil', p_id_transaksi;
    END IF;
END;
$$;

-- Pengembalian sekaligus (versi dasar; diperbarui lagi oleh migration/)
CREATE OR REPLACE PROCEDURE sp_proses_pengembalian(
    p_id_transaksi   INTEGER,
    p_waktu_kembali  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)
LANGUAGE plpgsql AS $$
DECLARE
    v_rencana    TIMESTAMP;
    v_status     VARCHAR(20);
    v_telat_jam  NUMERIC;
    v_aturan     denda%ROWTYPE;
    v_id_denda   INTEGER := NULL;
    v_nominal    NUMERIC(12,2) := 0;
BEGIN
    SELECT tanggal_waktu_rencana_kembali, status_transaksi
      INTO v_rencana, v_status
      FROM transaksi
     WHERE id_transaksi = p_id_transaksi
       FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Transaksi % tidak ditemukan', p_id_transaksi;
    END IF;

    IF v_status <> 'disewa' THEN
        RAISE EXCEPTION 'Hanya transaksi berstatus disewa yang dapat dikembalikan (status saat ini: %)', v_status;
    END IF;

    v_telat_jam := GREATEST(0, EXTRACT(EPOCH FROM (p_waktu_kembali - v_rencana))::NUMERIC / 3600);

    SELECT * INTO v_aturan
      FROM denda d
     WHERE v_telat_jam > d.batas_minimal_jam
       AND (d.batas_maksimal_jam IS NULL OR v_telat_jam <= d.batas_maksimal_jam)
     ORDER BY d.batas_minimal_jam DESC
     LIMIT 1;

    IF FOUND THEN
        v_id_denda := v_aturan.id_denda;
        IF v_aturan.jenis_denda = 'nominal_tetap' THEN
            v_nominal := v_aturan.nominal_denda;
        ELSE
            SELECT COALESCE(SUM(harga_sewa_per_hari), 0)
              INTO v_nominal
              FROM detail_transaksi
             WHERE id_transaksi = p_id_transaksi;
        END IF;
    END IF;

    UPDATE transaksi
       SET tanggal_waktu_aktual_kembali = p_waktu_kembali,
           id_denda                     = v_id_denda,
           total_denda_keterlambatan    = v_nominal
     WHERE id_transaksi = p_id_transaksi;

    PERFORM fn_refresh_keuangan_transaksi(p_id_transaksi);
END;
$$;

CREATE OR REPLACE PROCEDURE sp_catat_kerusakan(
    p_id_transaksi    INTEGER,
    p_id_barang       INTEGER,
    p_kondisi_kembali VARCHAR,
    p_biaya_kerusakan NUMERIC DEFAULT 0,
    p_status_barang   VARCHAR DEFAULT NULL
)
LANGUAGE plpgsql AS $$
BEGIN
    UPDATE detail_transaksi
       SET kondisi_saat_kembali = p_kondisi_kembali
     WHERE id_transaksi = p_id_transaksi AND id_barang = p_id_barang;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Unit barang % tidak ada pada transaksi %', p_id_barang, p_id_transaksi;
    END IF;

    UPDATE barang
       SET kondisi_fisik = p_kondisi_kembali,
           status_barang = COALESCE(p_status_barang, status_barang)
     WHERE id_barang = p_id_barang;

    UPDATE transaksi
       SET total_biaya_kerusakan = total_biaya_kerusakan + GREATEST(0, COALESCE(p_biaya_kerusakan, 0)),
           catatan_kerusakan     = concat_ws(E'\n', catatan_kerusakan, p_kondisi_kembali)
     WHERE id_transaksi = p_id_transaksi
       AND status_transaksi = 'disewa';
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Kerusakan hanya dapat dicatat pada transaksi berstatus disewa';
    END IF;

    PERFORM fn_refresh_keuangan_transaksi(p_id_transaksi);
END;
$$;

CREATE OR REPLACE PROCEDURE sp_kembalikan_jaminan(p_id_transaksi INTEGER)
LANGUAGE plpgsql AS $$
BEGIN
    UPDATE jaminan
       SET status_jaminan             = 'dikembalikan',
           tanggal_waktu_dikembalikan = CURRENT_TIMESTAMP
     WHERE id_transaksi = p_id_transaksi
       AND status_jaminan = 'ditahan';
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Tidak ada jaminan berstatus ditahan pada transaksi %', p_id_transaksi;
    END IF;
END;
$$;

CREATE OR REPLACE PROCEDURE sp_selesaikan_transaksi(p_id_transaksi INTEGER)
LANGUAGE plpgsql AS $$
BEGIN
    UPDATE transaksi
       SET status_transaksi = 'selesai'
     WHERE id_transaksi = p_id_transaksi
       AND status_transaksi = 'disewa'
       AND tanggal_waktu_aktual_kembali IS NOT NULL;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Transaksi % harus berstatus disewa dan seluruh unit sudah dikembalikan', p_id_transaksi;
    END IF;
END;
$$;

-- ---------------------------------------------------------------------
-- 7. Katalog & Lacak Pesanan
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_barang_tersedia(
    p_mulai        TIMESTAMP,
    p_kembali      TIMESTAMP,
    p_id_kategori  INTEGER DEFAULT NULL
) RETURNS TABLE (
    id_barang            INTEGER,
    id_kategori          INTEGER,
    kode_barang          VARCHAR,
    nama_barang          VARCHAR,
    path_foto_barang     VARCHAR,
    harga_sewa_per_hari  NUMERIC
)
LANGUAGE sql STABLE AS $$
    SELECT b.id_barang, b.id_kategori, b.kode_barang, b.nama_barang,
           b.path_foto_barang, b.harga_sewa_per_hari
      FROM barang b
     WHERE b.status_barang = 'aktif'
       AND (p_id_kategori IS NULL OR b.id_kategori = p_id_kategori)
       AND fn_unit_tersedia(b.id_barang, p_mulai, p_kembali)
     ORDER BY b.nama_barang, b.kode_barang;
$$;

CREATE OR REPLACE FUNCTION fn_lacak_pesanan(p_nomor_transaksi VARCHAR, p_nomor_telepon VARCHAR)
RETURNS TABLE (
    nomor_transaksi               VARCHAR,
    nama_penyewa                  VARCHAR,
    status_transaksi              VARCHAR,
    status_pembayaran             VARCHAR,
    tanggal_waktu_rencana_ambil   TIMESTAMP,
    tanggal_waktu_rencana_kembali TIMESTAMP,
    tanggal_waktu_aktual_kembali  TIMESTAMP,
    total_tagihan                 NUMERIC,
    total_dibayar                 NUMERIC,
    sisa_tagihan                  NUMERIC,
    total_denda_keterlambatan     NUMERIC,
    total_biaya_kerusakan         NUMERIC
)
LANGUAGE sql STABLE AS $$
    SELECT t.nomor_transaksi, p.nama_penyewa, t.status_transaksi, t.status_pembayaran,
           t.tanggal_waktu_rencana_ambil, t.tanggal_waktu_rencana_kembali, t.tanggal_waktu_aktual_kembali,
           t.total_tagihan, t.total_dibayar,
           GREATEST(t.total_tagihan - t.total_dibayar, 0),
           t.total_denda_keterlambatan, t.total_biaya_kerusakan
      FROM transaksi t
      JOIN penyewa p ON p.id_penyewa = t.id_penyewa
     WHERE t.nomor_transaksi = p_nomor_transaksi
       AND p.nomor_telepon = p_nomor_telepon;
$$;

-- ---------------------------------------------------------------------
-- 8. View dasbor admin, reminder, status unit live, dan pendapatan
-- ---------------------------------------------------------------------
CREATE OR REPLACE VIEW v_dasbor_admin AS
SELECT t.id_transaksi,
       t.nomor_transaksi,
       p.nama_penyewa,
       p.nomor_telepon,
       t.status_transaksi,
       t.status_pembayaran,
       t.tanggal_waktu_rencana_ambil,
       t.tanggal_waktu_aktual_ambil,
       t.tanggal_waktu_rencana_kembali,
       t.tanggal_waktu_aktual_kembali,
       t.total_tagihan,
       t.total_dibayar,
       GREATEST(t.total_tagihan - t.total_dibayar, 0) AS sisa_tagihan,
       (t.status_transaksi = 'menunggu_diambil'
            AND CURRENT_DATE > t.tanggal_waktu_rencana_ambil::DATE) AS lewat_batas_ambil,
       (t.status_transaksi = 'disewa' AND t.tanggal_waktu_aktual_kembali IS NULL
            AND CURRENT_TIMESTAMP >= t.tanggal_waktu_rencana_kembali - INTERVAL '1 hour'
            AND CURRENT_TIMESTAMP <= t.tanggal_waktu_rencana_kembali) AS mendekati_batas,
       CASE WHEN t.status_transaksi = 'disewa' THEN
            ROUND(GREATEST(0, EXTRACT(EPOCH FROM (
                COALESCE(t.tanggal_waktu_aktual_kembali, CURRENT_TIMESTAMP) - t.tanggal_waktu_rencana_kembali))::NUMERIC / 3600), 2)
       END AS jam_terlambat,
       CASE
           WHEN t.status_transaksi = 'selesai' THEN 'hijau'
           WHEN t.status_transaksi = 'disewa'
                AND COALESCE(t.tanggal_waktu_aktual_kembali, CURRENT_TIMESTAMP) > t.tanggal_waktu_rencana_kembali THEN 'merah'
           WHEN t.status_transaksi = 'disewa' THEN 'kuning'
           ELSE 'normal'
       END AS level_baris
  FROM transaksi t
  JOIN penyewa p ON p.id_penyewa = t.id_penyewa;

CREATE OR REPLACE VIEW v_reminder_pengembalian AS
SELECT id_transaksi, nomor_transaksi, nama_penyewa, nomor_telepon,
       tanggal_waktu_rencana_kembali, level_baris AS level_reminder, mendekati_batas, jam_terlambat
  FROM v_dasbor_admin
 WHERE status_transaksi = 'disewa' AND tanggal_waktu_aktual_kembali IS NULL
 ORDER BY tanggal_waktu_rencana_kembali;

-- Status real-time per unit fisik (versi dasar; diperbarui oleh migration/pengembalianPerItem.sql)
CREATE OR REPLACE VIEW v_status_barang_live AS
SELECT b.id_barang,
       b.kode_barang,
       b.nama_barang,
       k.nama_kategori,
       b.status_barang AS status_master,
       CASE
           WHEN b.status_barang <> 'aktif' THEN b.status_barang
           WHEN EXISTS (
               SELECT 1
                 FROM detail_transaksi dt
                 JOIN transaksi t ON t.id_transaksi = dt.id_transaksi
                WHERE dt.id_barang = b.id_barang
                  AND t.status_transaksi = 'disewa'
                  AND t.tanggal_waktu_aktual_kembali IS NULL
           ) THEN 'disewa'
           WHEN EXISTS (
               SELECT 1
                 FROM detail_transaksi dt
                 JOIN transaksi t ON t.id_transaksi = dt.id_transaksi
                WHERE dt.id_barang = b.id_barang
                  AND t.status_transaksi IN ('menunggu_verifikasi', 'menunggu_diambil')
                  AND t.tanggal_waktu_rencana_ambil::DATE <= CURRENT_DATE
                  AND t.tanggal_waktu_rencana_kembali > CURRENT_TIMESTAMP
           ) THEN 'menunggu_diambil'
           ELSE 'tersedia'
       END AS status_live
  FROM barang b
  JOIN kategori k ON k.id_kategori = b.id_kategori;

CREATE OR REPLACE VIEW v_pendapatan_harian AS
SELECT tanggal_waktu_aktual_kembali::DATE AS tanggal,
       COUNT(*)                           AS jumlah_transaksi,
       SUM(total_tagihan)                 AS total_pendapatan
  FROM transaksi
 WHERE status_transaksi = 'selesai'
 GROUP BY tanggal_waktu_aktual_kembali::DATE;

CREATE OR REPLACE VIEW v_pendapatan_bulanan AS
SELECT date_trunc('month', tanggal_waktu_aktual_kembali)::DATE AS bulan,
       COUNT(*)                                                AS jumlah_transaksi,
       SUM(total_tagihan)                                      AS total_pendapatan
  FROM transaksi
 WHERE status_transaksi = 'selesai'
 GROUP BY date_trunc('month', tanggal_waktu_aktual_kembali);

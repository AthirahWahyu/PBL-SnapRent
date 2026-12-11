-- =====================================================================
-- SnapRent - migration/pengembalianPerItem.sql [REVISI v2]
-- Menambahkan fitur durasi & pengembalian bertahap per unit fisik (kode_barang).
-- Jalankan setelah 01..03 dan seed/.
-- =====================================================================

BEGIN;

-- 1. Tambah kolom pengembalian per item pada detail_transaksi
ALTER TABLE detail_transaksi
    ADD COLUMN IF NOT EXISTS durasi_sewa_hari              INTEGER       NOT NULL DEFAULT 1 CHECK (durasi_sewa_hari >= 1),
    ADD COLUMN IF NOT EXISTS tanggal_waktu_rencana_kembali TIMESTAMP     NULL,
    ADD COLUMN IF NOT EXISTS tanggal_waktu_aktual_kembali  TIMESTAMP     NULL,
    ADD COLUMN IF NOT EXISTS status_pengembalian           VARCHAR(20)   NOT NULL DEFAULT 'disewa'
        CHECK (status_pengembalian IN ('disewa', 'dikembalikan')),
    ADD COLUMN IF NOT EXISTS nominal_denda_keterlambatan   NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (nominal_denda_keterlambatan >= 0);

DO $$
BEGIN
    ALTER TABLE detail_transaksi
        ADD CONSTRAINT ck_detail_kembali
        CHECK (status_pengembalian <> 'dikembalikan' OR tanggal_waktu_aktual_kembali IS NOT NULL);
EXCEPTION
    WHEN duplicate_object THEN NULL;
END $$;

-- Backfill data lama di detail_transaksi (jika sudah ada data)
UPDATE detail_transaksi dt
   SET durasi_sewa_hari              = fn_hitung_durasi_hari(t.tanggal_waktu_rencana_ambil, t.tanggal_waktu_rencana_kembali),
       tanggal_waktu_rencana_kembali = t.tanggal_waktu_rencana_kembali,
       tanggal_waktu_aktual_kembali  = t.tanggal_waktu_aktual_kembali,
       status_pengembalian           = CASE WHEN t.status_transaksi = 'selesai' THEN 'dikembalikan' ELSE 'disewa' END
  FROM transaksi t
 WHERE dt.id_transaksi = t.id_transaksi
   AND dt.tanggal_waktu_rencana_kembali IS NULL;

-- 2. Perbarui Trigger BEFORE WRITE pada detail_transaksi
--    - Subtotal = harga_sewa_per_hari * durasi_sewa_hari
--    - tanggal_waktu_rencana_kembali per item otomatis diisi rencana_ambil + durasi_sewa_hari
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
                  OR NEW.id_transaksi <> OLD.id_transaksi
                  OR NEW.durasi_sewa_hari <> OLD.durasi_sewa_hari);
    END IF;

    IF NEW.durasi_sewa_hari IS NULL AND v_mulai IS NOT NULL AND v_kembali IS NOT NULL THEN
        NEW.durasi_sewa_hari := fn_hitung_durasi_hari(v_mulai, v_kembali);
    END IF;

    IF NEW.tanggal_waktu_rencana_kembali IS NULL AND v_mulai IS NOT NULL THEN
        NEW.tanggal_waktu_rencana_kembali := v_mulai + (NEW.durasi_sewa_hari || ' days')::INTERVAL;
    END IF;

    IF v_cek THEN
        IF v_status_brg IS NOT NULL AND v_status_brg <> 'aktif' THEN
            RAISE EXCEPTION 'Unit barang % (%) tidak dapat disewa (status: %)',
                v_kode_brg, NEW.id_barang, v_status_brg;
        END IF;

        IF v_mulai IS NOT NULL
           AND v_status_trx IN ('menunggu_verifikasi', 'menunggu_diambil', 'disewa')
           AND NOT fn_unit_tersedia(
                   NEW.id_barang,
                   v_mulai,
                   COALESCE(NEW.tanggal_waktu_rencana_kembali, v_kembali),
                   NEW.id_transaksi
               ) THEN
            RAISE EXCEPTION 'Unit barang % (%) sudah dipesan/disewa pada rentang waktu tersebut',
                v_kode_brg, NEW.id_barang;
        END IF;
    END IF;

    IF NEW.harga_sewa_per_hari IS NULL THEN
        NEW.harga_sewa_per_hari := v_harga;
    END IF;

    NEW.subtotal_sewa := NEW.harga_sewa_per_hari * GREATEST(1, COALESCE(NEW.durasi_sewa_hari, 1));

    RETURN NEW;
END;
$$;

-- 3. Perbarui trg_transaksi_after_update agar menyesuaikan tanggal_waktu_rencana_kembali per item
CREATE OR REPLACE FUNCTION trg_transaksi_after_update() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.tanggal_waktu_rencana_ambil <> OLD.tanggal_waktu_rencana_ambil
       OR NEW.tanggal_waktu_rencana_kembali <> OLD.tanggal_waktu_rencana_kembali THEN
        UPDATE detail_transaksi
           SET tanggal_waktu_rencana_kembali = NEW.tanggal_waktu_rencana_ambil + (durasi_sewa_hari || ' days')::INTERVAL
         WHERE id_transaksi = NEW.id_transaksi;
    END IF;
    RETURN NULL;
END;
$$;

-- 4. Perbarui fn_unit_tersedia: unit yang sudah dikembalikan bertahap langsung bebas kembali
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
                   WHEN dt.status_pengembalian = 'dikembalikan' AND dt.tanggal_waktu_aktual_kembali IS NOT NULL
                       THEN dt.tanggal_waktu_aktual_kembali
                   WHEN t.status_transaksi = 'disewa' AND dt.tanggal_waktu_aktual_kembali IS NULL
                       THEN GREATEST(COALESCE(dt.tanggal_waktu_rencana_kembali, t.tanggal_waktu_rencana_kembali), CURRENT_TIMESTAMP)
                   ELSE COALESCE(dt.tanggal_waktu_rencana_kembali, t.tanggal_waktu_rencana_kembali)
               END
    );
$$;

-- 5. Perbarui v_status_barang_live agar membaca status_pengembalian per item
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
                  AND dt.status_pengembalian <> 'dikembalikan'
           ) THEN 'disewa'
           WHEN EXISTS (
               SELECT 1
                 FROM detail_transaksi dt
                 JOIN transaksi t ON t.id_transaksi = dt.id_transaksi
                WHERE dt.id_barang = b.id_barang
                  AND t.status_transaksi IN ('menunggu_verifikasi', 'menunggu_diambil')
                  AND t.tanggal_waktu_rencana_ambil::DATE <= CURRENT_DATE
                  AND COALESCE(dt.tanggal_waktu_rencana_kembali, t.tanggal_waktu_rencana_kembali) > CURRENT_TIMESTAMP
           ) THEN 'menunggu_diambil'
           ELSE 'tersedia'
       END AS status_live
  FROM barang b
  JOIN kategori k ON k.id_kategori = b.id_kategori;

-- 6. Stored Procedure pengembalian bertahap per unit fisik
CREATE OR REPLACE PROCEDURE sp_kembalikan_item(
    p_id_transaksi    INTEGER,
    p_id_barang       INTEGER,
    p_waktu_kembali   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    p_kondisi_kembali VARCHAR   DEFAULT NULL,
    p_biaya_kerusakan NUMERIC   DEFAULT 0,
    p_status_barang   VARCHAR   DEFAULT NULL
)
LANGUAGE plpgsql AS $$
DECLARE
    v_rencana_item          TIMESTAMP;
    v_telat_jam             NUMERIC;
    v_status_trx            VARCHAR(20);
    v_aturan                denda%ROWTYPE;
    v_id_denda              INTEGER := NULL;
    v_denda_item            NUMERIC(12,2) := 0;
    v_harga_sewa            NUMERIC(12,2);
    v_masih_ada             INTEGER;
    v_sudah_ada_denda_dasar BOOLEAN := FALSE;
    v_denda_dasar           NUMERIC(12,2) := 0;
BEGIN
    SELECT status_transaksi INTO v_status_trx
      FROM transaksi
     WHERE id_transaksi = p_id_transaksi
       FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Transaksi % tidak ditemukan', p_id_transaksi;
    END IF;

    IF v_status_trx <> 'disewa' THEN
        RAISE EXCEPTION 'Hanya transaksi berstatus disewa yang dapat diproses pengembaliannya (status: %)', v_status_trx;
    END IF;

    SELECT tanggal_waktu_rencana_kembali, harga_sewa_per_hari
      INTO v_rencana_item, v_harga_sewa
      FROM detail_transaksi
     WHERE id_transaksi = p_id_transaksi AND id_barang = p_id_barang
       FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Unit barang % tidak ditemukan pada transaksi %', p_id_barang, p_id_transaksi;
    END IF;

    v_telat_jam := GREATEST(0, EXTRACT(EPOCH FROM (p_waktu_kembali - v_rencana_item))::NUMERIC / 3600);

    IF v_telat_jam > 0 THEN
        SELECT * INTO v_aturan
          FROM denda d
         WHERE v_telat_jam > d.batas_minimal_jam
           AND (d.batas_maksimal_jam IS NULL OR v_telat_jam <= d.batas_maksimal_jam)
         ORDER BY d.batas_minimal_jam DESC
         LIMIT 1;

        IF FOUND THEN
            v_id_denda := v_aturan.id_denda;

            SELECT EXISTS (
                SELECT 1
                  FROM detail_transaksi
                 WHERE id_transaksi = p_id_transaksi
                   AND id_barang <> p_id_barang
                   AND nominal_denda_keterlambatan > 0
            ) INTO v_sudah_ada_denda_dasar;

            v_denda_dasar := CASE
                WHEN v_sudah_ada_denda_dasar THEN 0
                ELSE COALESCE(v_aturan.nominal_denda, 0)
            END;

            IF v_aturan.jenis_denda = 'nominal_tetap' THEN
                v_denda_item := v_denda_dasar;
            ELSE
                v_denda_item := v_denda_dasar + v_harga_sewa;
            END IF;
        END IF;
    END IF;

    UPDATE detail_transaksi
       SET status_pengembalian          = 'dikembalikan',
           tanggal_waktu_aktual_kembali = p_waktu_kembali,
           nominal_denda_keterlambatan  = v_denda_item,
           kondisi_saat_kembali         = COALESCE(p_kondisi_kembali, kondisi_saat_kembali)
     WHERE id_transaksi = p_id_transaksi AND id_barang = p_id_barang;

    IF p_kondisi_kembali IS NOT NULL OR p_status_barang IS NOT NULL THEN
        UPDATE barang
           SET kondisi_fisik = COALESCE(p_kondisi_kembali, kondisi_fisik),
               status_barang = COALESCE(p_status_barang, status_barang)
         WHERE id_barang = p_id_barang;
    END IF;

    UPDATE transaksi
       SET id_denda                  = COALESCE(v_id_denda, id_denda),
           total_denda_keterlambatan = (SELECT COALESCE(SUM(nominal_denda_keterlambatan), 0)
                                          FROM detail_transaksi
                                         WHERE id_transaksi = p_id_transaksi),
           total_biaya_kerusakan     = total_biaya_kerusakan + GREATEST(0, COALESCE(p_biaya_kerusakan, 0)),
           catatan_kerusakan         = CASE
               WHEN p_biaya_kerusakan > 0 AND p_kondisi_kembali IS NOT NULL
               THEN concat_ws(E'\n', catatan_kerusakan, p_kondisi_kembali)
               ELSE catatan_kerusakan
           END
     WHERE id_transaksi = p_id_transaksi;

    SELECT COUNT(*) INTO v_masih_ada
      FROM detail_transaksi
     WHERE id_transaksi = p_id_transaksi AND status_pengembalian <> 'dikembalikan';

    IF v_masih_ada = 0 THEN
        UPDATE transaksi
           SET tanggal_waktu_aktual_kembali = p_waktu_kembali
         WHERE id_transaksi = p_id_transaksi;
    END IF;

    PERFORM fn_refresh_keuangan_transaksi(p_id_transaksi);
END;
$$;

COMMIT;

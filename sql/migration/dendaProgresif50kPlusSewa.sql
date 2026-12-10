-- =====================================================================
-- SnapRent - migration/dendaProgresif50kPlusSewa.sql [REVISI v2]
-- Memperbarui aturan denda > 3 jam menjadi Rp 50.000 + sewa 1 hari penuh
-- serta menyelaraskan sp_proses_pengembalian dan sp_kembalikan_item.
-- Jalankan setelah migration/pengembalianPerItem.sql.
-- =====================================================================

BEGIN;

-- 1. Perbarui aturan denda tingkat 3 (> 3 jam) menjadi Rp 50.000 + sewa 1 hari penuh
UPDATE denda
   SET nominal_denda = 50000,
       keterangan    = 'Terlambat lebih dari 3 jam dikenakan denda Rp 50.000 + sewa 1 hari penuh'
 WHERE jenis_denda = 'sewa_harian';

-- 2. Perbarui sp_proses_pengembalian: sewa_harian = nominal_denda + SUM(harga_sewa_per_hari)
--    dan tandai seluruh detail_transaksi sebagai dikembalikan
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
            SELECT COALESCE(v_aturan.nominal_denda, 0) + COALESCE(SUM(harga_sewa_per_hari), 0)
              INTO v_nominal
              FROM detail_transaksi
             WHERE id_transaksi = p_id_transaksi;
        END IF;
    END IF;

    UPDATE detail_transaksi
       SET status_pengembalian          = 'dikembalikan',
           tanggal_waktu_aktual_kembali = COALESCE(tanggal_waktu_aktual_kembali, p_waktu_kembali)
     WHERE id_transaksi = p_id_transaksi
       AND status_pengembalian <> 'dikembalikan';

    UPDATE transaksi
       SET tanggal_waktu_aktual_kembali = p_waktu_kembali,
           id_denda                     = v_id_denda,
           total_denda_keterlambatan    = v_nominal
     WHERE id_transaksi = p_id_transaksi;

    PERFORM fn_refresh_keuangan_transaksi(p_id_transaksi);
END;
$$;

-- 3. Perbarui sp_kembalikan_item: denda dasar Rp 50.000 hanya sekali per transaksi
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

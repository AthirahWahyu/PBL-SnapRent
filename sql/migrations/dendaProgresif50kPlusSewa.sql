BEGIN;

-- 1. Perbarui aturan denda tingkat 3 (> 3 jam) menjadi Rp 50.000 + sewa 1 hari penuh
UPDATE denda
   SET nilai_denda = 50000,
       keterangan  = 'Terlambat lebih dari 3 jam dikenakan denda Rp 50.000 + sewa 1 hari penuh'
 WHERE jenis_denda = 'sewa_harian';

-- 2. Perbarui sp_proses_pengembalian: sewa_harian = nilai_denda + SUM(harga_satuan * jumlah)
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
    SELECT waktu_rencana_kembali, status_transaksi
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
     WHERE v_telat_jam > d.batas_min_jam
       AND (d.batas_max_jam IS NULL OR v_telat_jam <= d.batas_max_jam)
     ORDER BY d.batas_min_jam DESC
     LIMIT 1;

    IF FOUND THEN
        v_id_denda := v_aturan.id_denda;
        IF v_aturan.jenis_denda = 'nominal_tetap' THEN
            v_nominal := v_aturan.nilai_denda;
        ELSE
            SELECT COALESCE(v_aturan.nilai_denda, 0) + COALESCE(SUM(harga_satuan * jumlah), 0) INTO v_nominal
              FROM detail_transaksi
             WHERE id_transaksi = p_id_transaksi;
        END IF;
    END IF;

    UPDATE transaksi
       SET waktu_aktual_kembali = p_waktu_kembali,
           id_denda             = v_id_denda,
           nominal_denda        = v_nominal
     WHERE id_transaksi = p_id_transaksi;

    PERFORM fn_refresh_total(p_id_transaksi);
END;
$$;

-- 3. Perbarui sp_kembalikan_item: denda dasar Rp 50.000 hanya sekali per transaksi
CREATE OR REPLACE PROCEDURE sp_kembalikan_item(
    p_id_transaksi    INTEGER,
    p_id_barang       INTEGER,
    p_waktu_kembali   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    p_kondisi_akhir   VARCHAR DEFAULT NULL,
    p_biaya_kerusakan NUMERIC DEFAULT 0
)
LANGUAGE plpgsql AS $$
DECLARE
    v_rencana_item          TIMESTAMP;
    v_telat_jam             NUMERIC;
    v_status_trx            VARCHAR(20);
    v_aturan                denda%ROWTYPE;
    v_denda_item            NUMERIC(12,2) := 0;
    v_harga_satuan          NUMERIC(12,2);
    v_jumlah                INTEGER;
    v_masih_ada             INTEGER;
    v_sudah_ada_denda_dasar BOOLEAN := FALSE;
    v_denda_dasar           NUMERIC(12,2) := 0;
BEGIN
    SELECT status_transaksi INTO v_status_trx
      FROM transaksi
     WHERE id_transaksi = p_id_transaksi
       FOR UPDATE;

    IF v_status_trx <> 'disewa' THEN
        RAISE EXCEPTION 'Hanya transaksi berstatus disewa yang dapat diproses pengembaliannya (status: %)', v_status_trx;
    END IF;

    SELECT waktu_rencana_kembali, harga_satuan, jumlah
      INTO v_rencana_item, v_harga_satuan, v_jumlah
      FROM detail_transaksi
     WHERE id_transaksi = p_id_transaksi AND id_barang = p_id_barang
       FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Barang % tidak ditemukan pada transaksi %', p_id_barang, p_id_transaksi;
    END IF;

    -- Hitung keterlambatan untuk item ini
    v_telat_jam := GREATEST(0, EXTRACT(EPOCH FROM (p_waktu_kembali - v_rencana_item))::NUMERIC / 3600);

    IF v_telat_jam > 0 THEN
        SELECT * INTO v_aturan
          FROM denda d
         WHERE v_telat_jam > d.batas_min_jam
           AND (d.batas_max_jam IS NULL OR v_telat_jam <= d.batas_max_jam)
         ORDER BY d.batas_min_jam DESC
         LIMIT 1;

        IF FOUND THEN
            SELECT EXISTS (
                SELECT 1
                  FROM detail_transaksi
                 WHERE id_transaksi = p_id_transaksi
                   AND id_barang <> p_id_barang
                   AND nominal_denda > 0
            ) INTO v_sudah_ada_denda_dasar;

            v_denda_dasar := CASE
                WHEN v_sudah_ada_denda_dasar THEN 0
                ELSE COALESCE(v_aturan.nilai_denda, 0)
            END;

            IF v_aturan.jenis_denda = 'nominal_tetap' THEN
                v_denda_item := v_denda_dasar;
            ELSE
                v_denda_item := v_denda_dasar + (v_harga_satuan * v_jumlah);
            END IF;
        END IF;
    END IF;

    UPDATE detail_transaksi
       SET status_item          = 'kembali',
           waktu_aktual_kembali = p_waktu_kembali,
           nominal_denda        = v_denda_item,
           kondisi_akhir        = COALESCE(p_kondisi_akhir, kondisi_akhir)
     WHERE id_transaksi = p_id_transaksi AND id_barang = p_id_barang;

    IF p_kondisi_akhir IS NOT NULL THEN
        UPDATE barang
           SET kondisi_fisik = p_kondisi_akhir
         WHERE id_barang = p_id_barang;
    END IF;

    UPDATE transaksi
       SET nominal_denda   = (SELECT COALESCE(SUM(nominal_denda), 0) FROM detail_transaksi WHERE id_transaksi = p_id_transaksi),
           biaya_kerusakan = biaya_kerusakan + GREATEST(0, COALESCE(p_biaya_kerusakan, 0))
     WHERE id_transaksi = p_id_transaksi;

    SELECT COUNT(*) INTO v_masih_ada
      FROM detail_transaksi
     WHERE id_transaksi = p_id_transaksi AND status_item <> 'kembali';

    IF v_masih_ada = 0 THEN
        UPDATE transaksi
           SET waktu_aktual_kembali = p_waktu_kembali
         WHERE id_transaksi = p_id_transaksi;
    END IF;

    PERFORM fn_refresh_total(p_id_transaksi);
END;
$$;

COMMIT;

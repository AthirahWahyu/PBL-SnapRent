BEGIN;

-- 1. Buat tabel syarat_ketentuan
CREATE TABLE IF NOT EXISTS syarat_ketentuan (
    id_syarat                INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    judul_syarat             VARCHAR(100) NOT NULL,
    isi_syarat               TEXT         NOT NULL,
    urutan                   INTEGER      NOT NULL DEFAULT 1 CHECK (urutan >= 1),
    status_aktif             BOOLEAN      NOT NULL DEFAULT TRUE,
    tanggal_waktu_dibuat     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tanggal_waktu_diperbarui TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 2. Buat indeks untuk daftar syarat aktif
CREATE INDEX IF NOT EXISTS idx_syarat_ketentuan_aktif_urutan
    ON syarat_ketentuan (urutan)
    WHERE status_aktif = TRUE;

-- 3. Buat fungsi & trigger auto-update tanggal_waktu_diperbarui
CREATE OR REPLACE FUNCTION trg_syarat_ketentuan_before_update() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
BEGIN
    NEW.tanggal_waktu_diperbarui := CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_syarat_ketentuan_before_update ON syarat_ketentuan;
CREATE TRIGGER trg_syarat_ketentuan_before_update
    BEFORE UPDATE ON syarat_ketentuan
    FOR EACH ROW EXECUTE FUNCTION trg_syarat_ketentuan_before_update();

-- 4. Seed awal (hanya insert jika tabel masih kosong)
INSERT INTO syarat_ketentuan (judul_syarat, isi_syarat, urutan, status_aktif)
SELECT v.judul_syarat, v.isi_syarat, v.urutan, v.status_aktif
FROM (VALUES
    ('Syarat Jaminan Identitas',
     'Penyewa wajib menyerahkan 1 KTP asli dan 2 kartu identitas pendukung (SIM/KTM/STNK/Paspor/Kartu Pelajar) saat pengambilan alat.',
     1, TRUE),
    ('Pembayaran & Pelunasan',
     'Booking dapat dilakukan dengan DP minimal 50% atau lunas di awal. Seluruh tagihan sewa wajib lunas sebelum alat dibawa keluar toko.',
     2, TRUE),
    ('Batas Pengambilan Hari-H',
     'Pengambilan alat wajib dilakukan pada tanggal mulai sewa (Hari-H). Jika melewati Hari-H tanpa konfirmasi, booking dibatalkan dan pembayaran hangus.',
     3, TRUE),
    ('Denda Keterlambatan',
     'Toleransi keterlambatan 1 jam. Terlambat >1-3 jam dikenakan denda Rp 50.000. Terlambat >3 jam dikenakan denda Rp 50.000 ditambah biaya sewa 1 hari penuh.',
     4, TRUE),
    ('Tanggung Jawab Kerusakan & Kehilangan',
     'Penyewa bertanggung jawab penuh atas segala kerusakan atau kehilangan alat selama masa sewa dan wajib menanggung biaya perbaikan atau penggantian.',
     5, TRUE)
) AS v(judul_syarat, isi_syarat, urutan, status_aktif)
WHERE NOT EXISTS (SELECT 1 FROM syarat_ketentuan);

COMMIT;
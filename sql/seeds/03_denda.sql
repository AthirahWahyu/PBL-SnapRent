-- SnapRent - seed aturan denda progresif (versi dasar)
-- Aturan berlaku jika: batas_minimal_jam < keterlambatan (jam) <= batas_maksimal_jam
-- Aturan tingkat 3 diperbarui oleh migration/dendaProgresif50kPlusSewa.sql
INSERT INTO denda (jenis_denda, batas_minimal_jam, batas_maksimal_jam, nominal_denda, keterangan) VALUES
    ('nominal_tetap', 0, 1,    0,     'Masa toleransi, tanpa denda'),
    ('nominal_tetap', 1, 3,    50000, 'Terlambat lebih dari 1 sampai 3 jam'),
    ('sewa_harian',   3, NULL, 0,     'Terlambat lebih dari 3 jam dihitung sewa 1 hari penuh');

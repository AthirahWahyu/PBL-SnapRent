-- SnapRent - seed barang (173 unit) [REVISI v2: inventaris per unit dengan kode_barang]
-- Format kode_barang: <PREFIX_KATEGORI>-<NO_URUT>-01 (unit ke-1).
-- Untuk menambah unit fisik kedua dari alat yang sama, INSERT baris baru dengan akhiran -02, dst.
-- Jalankan setelah 01_kategori.sql.

BEGIN;

-- Lighting Equipment (8 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('LGT-001-01', 'Reflektor 5 in 1', 20000, NULL),
    ('LGT-002-01', 'Filter Cokin ND/GND', 20000, NULL),
    ('LGT-003-01', 'Variable ND Filter K&F (82mm)', 20000, NULL),
    ('LGT-004-01', 'Softbox Godox Square 60x90', 30000, NULL),
    ('LGT-005-01', 'Softbox Godox Octa 120', 40000, NULL),
    ('LGT-006-01', 'Payung Flash', 5000, NULL),
    ('LGT-007-01', 'Godox S Bracket', 10000, NULL),
    ('LGT-008-01', 'Godox Projection SA Lens 85mm', 120000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Lighting Equipment';

-- Video Equipment (6 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('VID-001-01', 'Clapper Board', 5000, NULL),
    ('VID-002-01', 'Kabel HDMI 10m', 15000, NULL),
    ('VID-003-01', 'Hollyland Mars 400S Pro (Video Transmitter)', 150000, NULL),
    ('VID-004-01', 'Monitor Godox GM55 5 inch', 50000, NULL),
    ('VID-005-01', 'Monitor Feelworld Master 7 inch', 50000, NULL),
    ('VID-006-01', 'HDMI Capture (HDMI to USB)', 15000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Video Equipment';

-- Audio - Recorder (17 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('AUD-001-01', 'Takstar SGC-598 Videomic', 25000, NULL),
    ('AUD-002-01', 'Godox VD Mic', 25000, NULL),
    ('AUD-003-01', 'RODE Videomic GO', 25000, NULL),
    ('AUD-004-01', 'RODE Videomic Micro', 25000, NULL),
    ('AUD-005-01', 'RODE NTG 4+ Condenser Mic', 75000, NULL),
    ('AUD-006-01', 'Clip On Boya WM4 (2 mic)', 50000, NULL),
    ('AUD-007-01', 'Clip On Godox Movelink M2 (2 mic)', 60000, NULL),
    ('AUD-008-01', 'Clip On Saramonic Blink B2 (2 mic)', 60000, NULL),
    ('AUD-009-01', 'Clip On Hollyland Lark M2 Combo (2 mic)', 90000, NULL),
    ('AUD-010-01', 'Clip On DJI Mic Mini 2s', 110000, NULL),
    ('AUD-011-01', 'Kabel XLR Audio', 10000, NULL),
    ('AUD-012-01', 'Boompole 3m', 25000, NULL),
    ('AUD-013-01', 'Zoom H1N Pro', 50000, NULL),
    ('AUD-014-01', 'Zoom H4N Audio Recorder', 70000, NULL),
    ('AUD-015-01', 'Zoom H8N', 150000, NULL),
    ('AUD-016-01', 'Headset AudioTechnica M40x', 25000, NULL),
    ('AUD-017-01', 'HT WLN (Handy Talky)', 15000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Audio - Recorder';

-- Battery & Memory (15 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('BAT-001-01', 'Sony NP-FW50 Battery (KINGMA)', 20000, NULL),
    ('BAT-002-01', 'Sony NP-FZ100 Battery (KINGMA)', 20000, NULL),
    ('BAT-003-01', 'Fujifilm NP-W126 Battery', 20000, NULL),
    ('BAT-004-01', 'Canon LP-E6 Battery (60D,6D,5D)', 20000, NULL),
    ('BAT-005-01', 'Canon LP-E8 Battery (700D)', 20000, NULL),
    ('BAT-006-01', 'Sony NP-F570 (Monitor/LED)', 20000, NULL),
    ('BAT-007-01', 'DJI Mini 3 Battery', 100000, NULL),
    ('BAT-008-01', 'DJI Phantom 4 Pro Battery', 125000, NULL),
    ('BAT-009-01', 'DJI Mavic Pro Battery', 125000, NULL),
    ('BAT-010-01', 'Baterai AA Rechargeable (4pcs)', 10000, NULL),
    ('BAT-011-01', 'V-Mount Battery 154WH', 50000, NULL),
    ('BAT-012-01', 'Smallrig V-Mount Batt Distributor', 50000, NULL),
    ('BAT-013-01', 'Memori SD Card 16 GB (Sandisk Ultra)', 15000, NULL),
    ('BAT-014-01', 'Memori SD Card 32 GB (Lexar)', 25000, NULL),
    ('BAT-015-01', 'Memori SD Card 64 GB (Lexar/VGen)', 30000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Battery & Memory';

-- Equipment (14 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('EQP-001-01', 'Lightstand Kecil (1,8m)', 5000, NULL),
    ('EQP-002-01', 'Lightstand Besar (2,8m)', 10000, NULL),
    ('EQP-003-01', 'Stand Background (3,3m)', 20000, NULL),
    ('EQP-004-01', 'C Stand', 25000, NULL),
    ('EQP-005-01', 'Sandbag 2pc', 10000, NULL),
    ('EQP-006-01', 'Tripod Standard Takara Eco', 20000, NULL),
    ('EQP-007-01', 'Tripod Video Bilico', 40000, NULL),
    ('EQP-008-01', 'Tripod Video Takara', 40000, NULL),
    ('EQP-009-01', 'Tripod Beike QZSD (monopod & horizontal)', 30000, NULL),
    ('EQP-010-01', 'Video Monopod Yungteng / Jieyang', 20000, NULL),
    ('EQP-011-01', 'RIG Andoer C500 for Sony', 50000, NULL),
    ('EQP-012-01', 'Slider Jieyang Carbon (100cm)', 80000, NULL),
    ('EQP-013-01', 'Magic Arm 11 inch', 5000, NULL),
    ('EQP-014-01', 'Head Strap / Chest Strap GoPro', 10000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Equipment';

-- Lighting Video (7 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('LVD-001-01', 'Yongnuo YN 300 Air (-BATT)', 40000, NULL),
    ('LVD-002-01', 'Yongnuo YN 300 LED Video (-BATT)', 40000, NULL),
    ('LVD-003-01', 'Godox LED 260c (-BATT)', 40000, NULL),
    ('LVD-004-01', 'Photoolex Portable Zoomlight', 40000, NULL),
    ('LVD-005-01', 'GVM LED Studio 800d (RGB)', 80000, NULL),
    ('LVD-006-01', 'Godox SL150w ii', 110000, NULL),
    ('LVD-007-01', 'Godox SL200w ii', 120000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Lighting Video';

-- Lighting Photo - Flash (12 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('FLS-001-01', 'Flash YN560 Speedlite Mk IV (-BATT)', 25000, NULL),
    ('FLS-002-01', 'Flash Godox TT-520 ii (-BATT)', 20000, NULL),
    ('FLS-003-01', 'Flash Godox TT-685 for Sony (-BATT)', 30000, NULL),
    ('FLS-004-01', 'Flash Godox TT-600 (-BATT)', 25000, NULL),
    ('FLS-005-01', 'Flash Godox V860 for Sony (+BATT)', 40000, NULL),
    ('FLS-006-01', 'Flash Studio Godox MS300', 80000, NULL),
    ('FLS-007-01', 'Flash Studio Godox AD600 BM II (+BATT)', 150000, NULL),
    ('FLS-008-01', 'Trigger Godox X2T (Sony/Canon)', 20000, NULL),
    ('FLS-009-01', 'Trigger FONIK AC-04A', 10000, NULL),
    ('FLS-010-01', 'Paket Strobist Basic', 75000, 'Isi paket: 2 Flash Godox TT-520 ii, 2 Lightstand Kecil, 1 Trigger, 2 Payung, Tas'),
    ('FLS-011-01', 'Paket Strobist Pro HSS', 90000, 'Isi paket: 2 Flash Godox TT-600, 2 Lightstand Kecil, 1 Trigger X2t (Sony/Canon), 2 Payung, Tas'),
    ('FLS-012-01', 'Paket Lighting Studio', 120000, 'Isi paket: 2 Strobe Flash Godox MS300, 2 Lightstand Besar, 1 Trigger, 2 Payung / Softbox, Tas')
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Lighting Photo - Flash';

-- Sony Lens APSC (9 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('SLA-001-01', 'SONY E 20mm F/2,8', 60000, NULL),
    ('SLA-002-01', 'SONY E 35mm F/1.8', 60000, NULL),
    ('SLA-003-01', 'SONY E 50mm F/1.8', 60000, NULL),
    ('SLA-004-01', 'SONY E 10-18mm F/4', 80000, NULL),
    ('SLA-005-01', 'SONY E 18-105mm F/4 G Lens', 70000, NULL),
    ('SLA-006-01', 'SIGMA DC 16mm F/1.4', 75000, NULL),
    ('SLA-007-01', 'SIGMA DC 30mm F/1.4', 75000, NULL),
    ('SLA-008-01', 'SIGMA DC 56mm F/1.4', 75000, NULL),
    ('SLA-009-01', 'SIGMA DC 18-50mm F/2.8', 100000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Sony Lens APSC';

-- Sony Lens Fullframe (16 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('SLF-001-01', 'SONY F.E 28mm F/2', 70000, NULL),
    ('SLF-002-01', 'SONY F.E 50mm F/1.8', 60000, NULL),
    ('SLF-003-01', 'SONY F.E 85mm F/1.8', 70000, NULL),
    ('SLF-004-01', 'SONY F.E 55mm F/1.8 ZEISS', 90000, NULL),
    ('SLF-005-01', 'SONY F.E 16-35mm F/4 ZEISS', 110000, NULL),
    ('SLF-006-01', 'SONY F.E 70-200mm F/4 G Lens', 150000, NULL),
    ('SLF-007-01', 'SONY F.E 16-35mm F/2.8 G Master', 200000, NULL),
    ('SLF-008-01', 'SONY F.E 24-70mm F/2.8 G Master', 200000, NULL),
    ('SLF-009-01', 'SONY F.E 50mm F/1.4 G Master', 200000, NULL),
    ('SLF-010-01', 'SIGMA ART 24-70mm F/2.8 FE Sony', 150000, NULL),
    ('SLF-011-01', 'SIGMA ART 35mm F/1.2 FE Sony', 150000, NULL),
    ('SLF-012-01', 'SIGMA ART 35mm F/1.4 FE Sony', 100000, NULL),
    ('SLF-013-01', 'Samyang AF 24mm F/1.8 FE', 75000, NULL),
    ('SLF-014-01', 'Samyang AF 45mm F/1.8 FE', 75000, NULL),
    ('SLF-015-01', 'Samyang AF 75mm F/1.8 FE', 75000, NULL),
    ('SLF-016-01', 'Tamron 28-75mm F/2.8 FE', 140000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Sony Lens Fullframe';

-- Fujifilm Lens (6 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('FJL-001-01', 'FUJIFILM XF 10-24mm F/4', 120000, NULL),
    ('FJL-002-01', 'FUJIFILM XF 16-55mm F/2.8', 160000, NULL),
    ('FJL-003-01', 'FUJIFILM XF 18mm F/2', 50000, NULL),
    ('FJL-004-01', 'FUJIFILM XF 23mm F/1.4', 100000, NULL),
    ('FJL-005-01', 'FUJIFILM XF 35mm F/1.4', 75000, NULL),
    ('FJL-006-01', 'FUJIFILM XF 56mm F/1.2', 125000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Fujifilm Lens';

-- Canon Lens (9 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('CNL-001-01', 'CANON FIX 50mm F/1.8 STM', 40000, NULL),
    ('CNL-002-01', 'CANON FIX 100mm F/2.8 Macro', 100000, NULL),
    ('CNL-003-01', 'CANON 17-40mm F/4 L Series', 100000, NULL),
    ('CNL-004-01', 'CANON 24-70mm F/2.8 L Series', 120000, NULL),
    ('CNL-005-01', 'CANON 70-200mm F/2.8 L (Non IS)', 150000, NULL),
    ('CNL-006-01', 'SIGMA ART 18-35mm F/1.8', 100000, NULL),
    ('CNL-007-01', 'SIGMA ART 24-35mm F/2', 120000, NULL),
    ('CNL-008-01', 'SIGMA ART 35mm F/1.4 EF Canon', 100000, NULL),
    ('CNL-009-01', 'YONGNUO YN 50mm F/1.4 EF', 55000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Canon Lens';

-- Lens Adapter (2 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('ADP-001-01', 'Adapter Viltrox IV (Canon Lens - Sony) AF', 25000, NULL),
    ('ADP-002-01', 'Adapter Original Canon EF-EOS M', 25000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Lens Adapter';

-- Stabilizer - Gimbal (8 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('GMB-001-01', 'DJI Osmo Mobile 2 (for smartphone)', 40000, NULL),
    ('GMB-002-01', 'DJI Osmo Mobile 3 (for smartphone)', 40000, NULL),
    ('GMB-003-01', 'DJI Osmo Mobile SE (for smartphone)', 60000, NULL),
    ('GMB-004-01', 'DJI RS Mini 3 (<1.9kg)', 120000, NULL),
    ('GMB-005-01', 'DJI RS Mini 4 (<1.9kg)', 150000, NULL),
    ('GMB-006-01', 'DJI Ronin - SC (<2kg)', 130000, NULL),
    ('GMB-007-01', 'DJI Ronin - SC 2 (<3kg)', 150000, NULL),
    ('GMB-008-01', 'Zhiyun Crane Plus', 120000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Stabilizer - Gimbal';

-- Multimedia (4 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('MLT-001-01', 'Proyektor EPSON EB-E500 + Screen (3600LM)', 250000, NULL),
    ('MLT-002-01', 'Proyektor EPSON EB-E500 (tanpa screen)', 200000, NULL),
    ('MLT-003-01', 'Screen Proyektor', 50000, NULL),
    ('MLT-004-01', 'Stand Proyektor', 25000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Multimedia';

-- Mirrorless Sony (15 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('MRS-001-01', 'SONY ZV-E10 (Kit 16-50mm)', 130000, NULL),
    ('MRS-002-01', 'SONY A6000 (Kit 16-50mm)', 110000, NULL),
    ('MRS-003-01', 'SONY A6300 (Kit 16-50mm)', 140000, NULL),
    ('MRS-004-01', 'SONY A6300 (Kit 18-105mm F/4)', 190000, NULL),
    ('MRS-005-01', 'SONY A6400 (Body Only)', 140000, NULL),
    ('MRS-006-01', 'SONY A6400 (Kit 16-50mm)', 160000, NULL),
    ('MRS-007-01', 'SONY A6500 (Body Only)', 140000, NULL),
    ('MRS-008-01', 'SONY A6500 (Kit 16-50mm)', 160000, NULL),
    ('MRS-009-01', 'SONY A7 Mk II (Body Only)', 200000, NULL),
    ('MRS-010-01', 'SONY A7 Mk II (50mm F.E F/1.8)', 240000, NULL),
    ('MRS-011-01', 'SONY A7 Mk II (Kit 16-35mm F.E F/4)', 300000, NULL),
    ('MRS-012-01', 'SONY A7 Mk III (Body Only)', 240000, NULL),
    ('MRS-013-01', 'SONY A7 Mk IV (Body Only)', 350000, NULL),
    ('MRS-014-01', 'SONY A7C (Body Only)', 240000, NULL),
    ('MRS-015-01', 'SONY FX 30 (Body Only)', 300000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Mirrorless Sony';

-- Mirrorless Fuji/Canon (11 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('MRF-001-01', 'INSTAX Mini Evo (Tanpa Paper Film) +16GB', 130000, NULL),
    ('MRF-002-01', 'FUJIFILM X-A5 (Kit 16-50mm)', 100000, NULL),
    ('MRF-003-01', 'FUJIFILM X-A7 (Kit 15-45mm)', 120000, NULL),
    ('MRF-004-01', 'FUJIFILM X-T20 (Kit 15-45mm)', 120000, NULL),
    ('MRF-005-01', 'FUJIFILM X-T20 (35mm F/1.4)', 180000, NULL),
    ('MRF-006-01', 'FUJIFILM X-T30 (Kit 15-45mm)', 140000, NULL),
    ('MRF-007-01', 'FUJIFILM X-T30 (35mm F/1.4)', 200000, NULL),
    ('MRF-008-01', 'CANON EOS M6 (Kit 18-150mm)', 100000, NULL),
    ('MRF-009-01', 'CANON EOS M6 mark II (Kit 18-150mm)', 110000, NULL),
    ('MRF-010-01', 'CANON EOS R100 (Kit 18-45mm)', 120000, NULL),
    ('MRF-011-01', 'CANON G7x mark III', 160000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Mirrorless Fuji/Canon';

-- Actioncam (5 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('ACT-001-01', 'DJI Osmo Nano', 150000, NULL),
    ('ACT-002-01', 'DJI Action 3 (2 batt, cage, tongsis)', 150000, NULL),
    ('ACT-003-01', 'DJI Osmo Pocket 3 (Creator Combo+Mic)', 200000, NULL),
    ('ACT-004-01', 'DJI Osmo Pocket 4 (Creator Combo+Mic+LED)', 250000, NULL),
    ('ACT-005-01', 'INSTA ONE X5 360 Camera +Invisible Stick', 200000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Actioncam';

-- Camcorder (3 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('CMC-001-01', 'SONY HXR NX100P', 250000, NULL),
    ('CMC-002-01', 'SONY HXR NX100P + TRIPOD', 275000, NULL),
    ('CMC-003-01', 'Feelworld Livepro L2 (video switcher)', 200000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'Camcorder';

-- DSLR Camera (6 unit)
INSERT INTO barang (id_kategori, kode_barang, nama_barang, harga_sewa_per_hari, kondisi_fisik)
SELECT k.id_kategori, v.kode_barang, v.nama_barang, v.harga, v.kondisi_fisik
FROM (VALUES
    ('DSL-001-01', 'CANON 700D (Kit 18-55mm)', 110000, NULL),
    ('DSL-002-01', 'CANON 60D (Kit 18-55mm)', 120000, NULL),
    ('DSL-003-01', 'CANON 6D (Body Only)', 180000, NULL),
    ('DSL-004-01', 'CANON 6D (Kit 24-70mm f/2.8L)', 280000, NULL),
    ('DSL-005-01', 'CANON 5D Mk III (Body Only)', 200000, NULL),
    ('DSL-006-01', 'CANON 5D Mk III (Kit 24-70mm f/2.8L)', 300000, NULL)
) AS v(kode_barang, nama_barang, harga, kondisi_fisik)
JOIN kategori k ON k.nama_kategori = 'DSLR Camera';

COMMIT;

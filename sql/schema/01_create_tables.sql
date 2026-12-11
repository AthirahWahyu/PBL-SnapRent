-- =====================================================================
-- SnapRent - 01_create_tables.sql (PostgreSQL 12+) [REVISI v2]
-- Perubahan utama:
--   1. Tabel pembayaran dipisah dari tabel transaksi.
--   2. Standarisasi penamaan atribut (tanggal_waktu_*, nomor_*, total_*,
--      kondisi_saat_ambil/kembali, dll.).
--   3. Inventaris per unit fisik: atribut stok dihapus dari barang dan
--      diganti kode_barang (UNIQUE); atribut jumlah dihapus dari detail_transaksi.
-- Urutan pembuatan: tabel induk dahulu, baru tabel yang memakai FK.
-- Jalankan: psql -U <user> -d snaprent_db -f 01_create_tables.sql
-- =====================================================================

BEGIN;

-- ---------------------------------------------------------------------
-- Tabel induk (tidak memiliki FK)
-- ---------------------------------------------------------------------

CREATE TABLE admin (
    id_admin       INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    username       VARCHAR(50)  NOT NULL UNIQUE,
    password_hash  VARCHAR(255) NOT NULL,          -- simpan hash (password_hash() PHP)
    nama_lengkap   VARCHAR(100) NOT NULL
);

-- Guest checkout: penyewa dicari lewat nomor_telepon (UNIQUE), INSERT jika belum ada
CREATE TABLE penyewa (
    id_penyewa     INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nama_penyewa   VARCHAR(100) NOT NULL,
    nomor_telepon  VARCHAR(15)  NOT NULL UNIQUE
);

CREATE TABLE kategori (
    id_kategori     INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nama_kategori   VARCHAR(50)  NOT NULL UNIQUE,
    syarat_jaminan  VARCHAR(255) NOT NULL
);

-- Master aturan denda KETERLAMBATAN (progresif). Biaya kerusakan tidak disimpan di sini.
CREATE TABLE denda (
    id_denda           INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    jenis_denda        VARCHAR(15)   NOT NULL
                       CHECK (jenis_denda IN ('nominal_tetap', 'sewa_harian')),
    batas_minimal_jam  INTEGER       NOT NULL CHECK (batas_minimal_jam >= 0),   -- eksklusif (>)
    batas_maksimal_jam INTEGER       NULL,                                      -- inklusif (<=); NULL = tanpa batas atas
    nominal_denda      NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (nominal_denda >= 0),
    keterangan         VARCHAR(255)  NULL,
    CONSTRAINT ck_denda_rentang_jam
        CHECK (batas_maksimal_jam IS NULL OR batas_maksimal_jam > batas_minimal_jam)
);

-- ---------------------------------------------------------------------
-- Tabel dengan FK
-- ---------------------------------------------------------------------

-- Inventaris per unit fisik: 1 baris = 1 unit barang yang diidentifikasi oleh kode_barang
CREATE TABLE barang (
    id_barang            INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_kategori          INTEGER       NOT NULL,
    kode_barang          VARCHAR(30)   NOT NULL UNIQUE,   -- identitas unik tiap unit fisik (mis. MRS-001-01)
    nama_barang          VARCHAR(100)  NOT NULL,
    path_foto_barang     VARCHAR(255)  NULL,
    kondisi_fisik        VARCHAR(255)  NULL,              -- diperbarui admin saat pengembalian jika ada kerusakan
    harga_sewa_per_hari  NUMERIC(12,2) NOT NULL CHECK (harga_sewa_per_hari >= 0),
    -- Status MASTER/kondisi alat. Status "tersedia / menunggu_diambil / disewa"
    -- diturunkan real-time dari transaksi (lihat view v_status_barang_live).
    status_barang        VARCHAR(15)   NOT NULL DEFAULT 'aktif'
                         CHECK (status_barang IN ('aktif', 'rusak', 'maintenance', 'nonaktif')),
    CONSTRAINT fk_barang_kategori
        FOREIGN KEY (id_kategori) REFERENCES kategori (id_kategori)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE transaksi (
    id_transaksi                  INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nomor_transaksi               VARCHAR(20)   NOT NULL UNIQUE,   -- diisi trigger: YYYYMMDD + urut 2 digit (2026111101)
    id_penyewa                    INTEGER       NOT NULL,
    id_admin                      INTEGER       NULL,              -- NULL selama booking belum diproses admin
    id_denda                      INTEGER       NULL,              -- aturan denda keterlambatan terakhir yang terpakai
    tanggal_waktu_pemesanan       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tanggal_waktu_rencana_ambil   TIMESTAMP     NOT NULL,          -- jadwal pengambilan (Hari-H mulai sewa)
    tanggal_waktu_aktual_ambil    TIMESTAMP     NULL,              -- diisi saat admin klik "Mulai Sewa"
    tanggal_waktu_rencana_kembali TIMESTAMP     NOT NULL,          -- jadwal rencana pengembalian
    tanggal_waktu_aktual_kembali  TIMESTAMP     NULL,              -- diisi saat seluruh unit telah dikembalikan
    setuju_syarat_ketentuan       BOOLEAN       NOT NULL CHECK (setuju_syarat_ketentuan),
    status_pembayaran             VARCHAR(20)   NOT NULL DEFAULT 'menunggu_verifikasi'
                                  CHECK (status_pembayaran IN
                                         ('menunggu_verifikasi', 'belum_lunas', 'lunas', 'ditolak', 'hangus')),
    status_transaksi              VARCHAR(20)   NOT NULL DEFAULT 'menunggu_verifikasi'
                                  CHECK (status_transaksi IN
                                         ('menunggu_verifikasi', 'menunggu_diambil', 'disewa', 'selesai', 'dibatalkan')),
    -- Kolom ringkasan keuangan (dikelola trigger/prosedur, jangan diisi manual dari aplikasi)
    total_tagihan                 NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (total_tagihan >= 0),            -- sewa + denda + kerusakan
    total_dibayar                 NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (total_dibayar >= 0),            -- akumulasi pembayaran terverifikasi
    total_denda_keterlambatan     NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (total_denda_keterlambatan >= 0),
    total_biaya_kerusakan         NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (total_biaya_kerusakan >= 0),
    catatan_kerusakan             TEXT          NULL,
    CONSTRAINT ck_transaksi_jadwal_rencana
        CHECK (tanggal_waktu_rencana_kembali > tanggal_waktu_rencana_ambil),
    CONSTRAINT ck_transaksi_jadwal_aktual
        CHECK (tanggal_waktu_aktual_kembali IS NULL OR tanggal_waktu_aktual_kembali >= tanggal_waktu_rencana_ambil),
    CONSTRAINT fk_transaksi_penyewa
        FOREIGN KEY (id_penyewa) REFERENCES penyewa (id_penyewa)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transaksi_admin
        FOREIGN KEY (id_admin) REFERENCES admin (id_admin)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transaksi_denda
        FOREIGN KEY (id_denda) REFERENCES denda (id_denda)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

-- Tabel pembayaran terpisah (relasi 1-to-many dari transaksi: DP, pelunasan, lunas awal, denda/kerusakan)
CREATE TABLE pembayaran (
    id_pembayaran            INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_transaksi             INTEGER       NOT NULL,
    id_admin_verifikator     INTEGER       NULL,      -- diisi saat admin memverifikasi/menolak pembayaran
    jenis_pembayaran         VARCHAR(20)   NOT NULL
                             CHECK (jenis_pembayaran IN ('dp_50', 'lunas_awal', 'pelunasan', 'denda_kerusakan')),
    metode_pembayaran        VARCHAR(15)   NOT NULL
                             CHECK (metode_pembayaran IN ('transfer', 'qris', 'tunai')),
    nominal_pembayaran       NUMERIC(12,2) NOT NULL CHECK (nominal_pembayaran > 0),
    path_bukti_pembayaran    VARCHAR(255)  NULL,      -- wajib untuk transfer/qris; boleh NULL untuk tunai
    status_verifikasi        VARCHAR(20)   NOT NULL DEFAULT 'menunggu_verifikasi'
                             CHECK (status_verifikasi IN ('menunggu_verifikasi', 'terverifikasi', 'ditolak', 'hangus')),
    tanggal_waktu_bayar      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tanggal_waktu_verifikasi TIMESTAMP     NULL,
    catatan_pembayaran       TEXT          NULL,
    CONSTRAINT ck_pembayaran_bukti
        CHECK (metode_pembayaran = 'tunai' OR path_bukti_pembayaran IS NOT NULL),
    CONSTRAINT ck_pembayaran_verifikasi
        CHECK (status_verifikasi = 'menunggu_verifikasi'
               OR (id_admin_verifikator IS NOT NULL AND tanggal_waktu_verifikasi IS NOT NULL)),
    CONSTRAINT fk_pembayaran_transaksi
        FOREIGN KEY (id_transaksi) REFERENCES transaksi (id_transaksi)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_pembayaran_admin
        FOREIGN KEY (id_admin_verifikator) REFERENCES admin (id_admin)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

-- Detail unit fisik yang disewa pada transaksi (1 baris = 1 unit barang unik)
-- Kolom pengembalian per item ditambahkan lewat migration/pengembalianPerItem.sql
CREATE TABLE detail_transaksi (
    id_transaksi          INTEGER       NOT NULL,
    id_barang             INTEGER       NOT NULL,
    harga_sewa_per_hari   NUMERIC(12,2) NOT NULL CHECK (harga_sewa_per_hari >= 0),   -- snapshot harga saat transaksi
    subtotal_sewa         NUMERIC(12,2) NOT NULL CHECK (subtotal_sewa >= 0),         -- turunan: harga_sewa_per_hari x durasi hari
    kondisi_saat_ambil    VARCHAR(255)  NULL,                                        -- hasil cek fisik saat pengambilan
    kondisi_saat_kembali  VARCHAR(255)  NULL,                                        -- hasil cek fisik saat pengembalian
    CONSTRAINT pk_detail_transaksi PRIMARY KEY (id_transaksi, id_barang),
    CONSTRAINT fk_detail_transaksi
        FOREIGN KEY (id_transaksi) REFERENCES transaksi (id_transaksi)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_detail_barang
        FOREIGN KEY (id_barang) REFERENCES barang (id_barang)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

-- Jaminan: 1 KTP asli + 2 kartu identitas pendukung (relasi 1-to-many ke transaksi)
CREATE TABLE jaminan (
    id_jaminan                 INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_transaksi               INTEGER      NOT NULL,
    jenis_jaminan              VARCHAR(20)  NOT NULL
                               CHECK (jenis_jaminan IN ('KTP', 'SIM', 'KTM', 'STNK', 'Paspor', 'Kartu Pelajar', 'Lainnya')),
    nomor_identitas            VARCHAR(30)  NOT NULL,
    status_jaminan             VARCHAR(15)  NOT NULL DEFAULT 'ditahan'
                               CHECK (status_jaminan IN ('ditahan', 'dikembalikan')),
    tanggal_waktu_diterima     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tanggal_waktu_dikembalikan TIMESTAMP    NULL,
    catatan_jaminan            TEXT         NULL,
    CONSTRAINT uq_jaminan_per_transaksi UNIQUE (id_transaksi, jenis_jaminan, nomor_identitas),
    CONSTRAINT ck_jaminan_kembali
        CHECK (status_jaminan <> 'dikembalikan' OR tanggal_waktu_dikembalikan IS NOT NULL),
    CONSTRAINT fk_jaminan_transaksi
        FOREIGN KEY (id_transaksi) REFERENCES transaksi (id_transaksi)
        ON UPDATE CASCADE ON DELETE CASCADE
);

COMMIT;

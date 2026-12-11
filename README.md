# SnapRent — Sistem Informasi Penyewaan Kamera & Peralatan Visual

**SnapRent** adalah aplikasi web penyewaan kamera, lensa, audio, lighting, dan peralatan fotografi/videografi berbasis **PHP (PDO)** dan **PostgreSQL**

---

## Fitur Utama

### Sisi Pelanggan (Guest Checkout — Tanpa Login)
- **Katalog Real-Time (`index.php`)**: Menampilkan inventaris per unit fisik (`kode_barang`) lengkap dengan filter rentang tanggal & jam sewa anti-bentrok (`fn_barang_tersedia` & `fn_unit_tersedia`), filter kategori, pencarian nama/kode unit, serta paginasi AJAX.
- **Detail Unit & Keranjang (`booking/detail.php`, `keranjang/`)**: Pop-up detail spesifikasi, syarat jaminan kategori, estimasi biaya otomatis, dan keranjang berbasis session dengan pengaturan durasi sewa per unit (mendukung pengembalian bertahap).
- **Checkout & Pembayaran (`booking/checkout.php`)**: Mendukung metode **Transfer Bank** dan **QRIS** dengan pilihan skema **Lunas (100%)** atau **DP 50%**, unggah bukti transfer (`JPG/PNG/WEBP/PDF`, maks. 5 MB), serta halaman bukti pesanan siap cetak (`booking/sukses.php`).
- **Lacak & Riwayat Sewa (`riwayat/`)**: Pelanggan dapat memantau status pesanan dan riwayat transaksi menggunakan nomor WhatsApp (nama penyewa disamarkan demi privasi).
- **Profil & Pusat Bantuan (`tentang.php`, `bantuan.php`)**: Informasi operasional toko (terhubung dengan pengaturan admin), FAQ dengan aturan denda yang dibaca dinamis dari tabel `denda`, serta daftar Syarat & Ketentuan resmi dari tabel `syarat_ketentuan`.

### Sisi Admin (`/auth/login.php`)
- **Keamanan Autentikasi**: Login menggunakan hash BCRYPT (`password_hash` / `password_verify`), proteksi token CSRF pada seluruh form, dan pembatasan percobaan gagal (blokir 60 detik setelah 5 kali gagal).
- **Dashboard Operasional (`dashboard/`)**: 4 kartu ringkasan statistik, tabel aktivitas & pengembalian hari ini dengan auto-refresh setiap 60 detik, indikator keterlambatan (kuning/merah), serta tombol pengingat WhatsApp (`wa.me`).
- **Manajemen Inventaris Per Unit Fisik (`barang/`)**: CRUD unit peralatan dengan identitas unik `kode_barang`, kategori, tarif sewa/hari, kondisi fisik, unggah foto (`JPG/PNG`, maks. 2 MB), status master (`aktif`, `maintenance`, `rusak`, `nonaktif`), serta status ketersediaan live (`v_status_barang_live`).
- **Manajemen Transaksi & Jaminan (`transaksi/`)**: Verifikasi pembayaran awal (`sp_setujui_booking`), kirim invoice otomatis via WhatsApp, pencatatan 3 kartu identitas jaminan fisik (1 KTP asli wajib + 2 identitas pendukung), pelunasan DP 50% (`sp_catat_pembayaran`), serah terima unit (`sp_mulai_sewa`), dan pembatalan (`sp_batalkan_booking`).
- **Pengembalian & Denda Progresif (`pengembalian/`)**: Mendukung pengembalian bertahap per unit (`sp_kembalikan_item`) maupun pengembalian sekaligus (`sp_proses_pengembalian`), pratinjau denda real-time, pelunasan denda, pengembalian kartu jaminan (`sp_kembalikan_jaminan`), penyelesaian transaksi (`sp_selesaikan_transaksi`), serta arsip riwayat selesai.
- **Laporan Pendapatan (`laporan/`)**: Rekapitulasi pendapatan bulanan (sewa murni & denda), grafik 12 bulan terakhir (Chart.js), ringkasan per kategori, dan tampilan cetak A4 (`laporan/cetak.php`).
- **Syarat & Ketentuan (`syarat_ketentuan/`)**: CRUD poin syarat & ketentuan penyewaan (judul, uraian, urutan tampil, status aktif/nonaktif) yang otomatis tercermin di halaman Checkout dan Pusat Bantuan pelanggan.
- **Pengaturan (`pengaturan/`)**: Ubah password akun admin dan perbarui informasi profil toko publik (`config/pengaturan_toko.json`).

---

## Teknologi yang Digunakan

- **Backend**: PHP 8.1+ (PDO PostgreSQL, `fileinfo`, native session)
- **Database**: PostgreSQL 12+ (Constraint, Index, Trigger, Function, Stored Procedure, View)
- **Frontend**: Tailwind CSS (CDN), Custom CSS (`assets/css/`), Vanilla JavaScript (`assets/js/`), Chart.js

---

## Arsitektur Database

Skema database berada di folder `sql/` dan terdiri dari **10 tabel utama**:

| Tabel | Keterangan |
| :--- | :--- |
| `admin` | Akun administrator (`password_hash` BCRYPT) |
| `penyewa` | Data pelanggan guest checkout (`nomor_telepon` unik) |
| `kategori` | 19 kategori peralatan beserta syarat jaminan |
| `denda` | Master aturan denda keterlambatan progresif |
| `barang` | Inventaris per unit fisik (`kode_barang` unik, `path_foto_barang`, tanpa `stok`) |
| `transaksi` | Header transaksi, jadwal rencana & aktual, status, dan ringkasan keuangan |
| `pembayaran` | Riwayat pembayaran terpisah 1-to-many (`dp_50`, `lunas_awal`, `pelunasan`, `denda_kerusakan`) |
| `detail_transaksi` | Unit fisik yang disewa per transaksi (`durasi_sewa_hari`, jadwal & status pengembalian per unit) |
| `jaminan` | Dokumen identitas fisik yang ditahan (maks. 1 KTP + kartu pendukung per transaksi) |
| `syarat_ketentuan` | Poin syarat & ketentuan penyewaan dinamis (urutan, status aktif/nonaktif, auto-update timestamp) |

**View & Logika Database Utama:**
- **Views**: `v_dasbor_admin`, `v_reminder_pengembalian`, `v_status_barang_live`, `v_pendapatan_harian`, `v_pendapatan_bulanan`.
- **Functions**: `fn_hitung_durasi_hari`, `fn_unit_tersedia`, `fn_barang_tersedia`, `fn_lacak_pesanan`, `fn_refresh_keuangan_transaksi`.
- **Stored Procedures**: `sp_setujui_booking`, `sp_batalkan_booking`, `sp_catat_pembayaran`, `sp_mulai_sewa`, `sp_proses_pengembalian`, `sp_kembalikan_item`, `sp_catat_kerusakan`, `sp_kembalikan_jaminan`, `sp_selesaikan_transaksi`.

---

## Struktur Folder

```text
.
├── .env.example               # Template konfigurasi environment (DB & APP_URL)
├── index.php                  # Halaman utama / katalog pelanggan
├── tentang.php                # Profil & informasi toko
├── bantuan.php                # Pusat bantuan, FAQ (denda dinamis), & Syarat & Ketentuan (dari DB)
├── README.md                  # Dokumentasi utama proyek
├── Keterangan_ folder.md      # Panduan struktur kode & pembagian peran folder
├── assets/                    # CSS & JavaScript (pelanggan & admin)
├── auth/                      # Login, proses login (rate-limit), logout admin
├── barang/                    # CRUD inventaris per unit fisik
├── booking/                   # Detail produk, checkout, proses checkout, bukti pesanan
├── config/                    # Konfigurasi profil toko (pengaturan_toko.json)
├── dashboard/                 # Dasbor admin & endpoint auto-refresh JSON
├── includes/                  # Koneksi PDO, auth, CSRF, helper, ketersediaan, denda, syarat_ketentuan, upload, WA
├── keranjang/                 # Endpoint session keranjang belanja (AJAX)
├── laporan/                   # Laporan pendapatan bulanan & halaman cetak
├── pengaturan/                # Ubah password admin & informasi profil toko
├── pengembalian/              # Proses pengembalian (per unit / sekaligus) & riwayat selesai
├── riwayat/                   # Lacak riwayat pemesanan pelanggan via nomor WA
├── sql/
│   ├── schema/                # 01_create_tables, 02_constraints_indexes, 03_views_functions_triggers
│   ├── seeds/                 # 00_admin, 01_kategori, 02_barang (173 unit), 03_denda
│   └── migration/             # pengembalianPerItem.sql, dendaProgresif50kPlusSewa.sql, syaratKetentuan.sql
├── syarat_ketentuan/          # CRUD syarat & ketentuan penyewaan (admin)
├── transaksi/                 # Daftar transaksi, detail, verifikasi status, input 3 jaminan
└── uploads/                   # Penyimpanan foto barang & bukti pembayaran
```

---

## Panduan Instalasi & Menjalankan Lokal

### 1. Prasyarat
- **PHP 8.1+** dengan ekstensi `pdo_pgsql` dan `fileinfo` aktif
- **PostgreSQL 12+**
- Web server lokal (**Laragon** / **Apache**) atau PHP Built-in Server

### 2. Buat & Import Database PostgreSQL
Buat database baru bernama `snaprent`, lalu jalankan seluruh skrip SQL **secara berurutan**:

```bash
createdb -U postgres snaprent

# 1. Schema, Constraint, Index, Trigger, View, Function & Stored Procedure
psql -U postgres -d snaprent -f sql/schema/01_create_tables.sql
psql -U postgres -d snaprent -f sql/schema/02_constraints_indexes.sql
psql -U postgres -d snaprent -f sql/schema/03_views_functions_triggers.sql

# 2. Seed Data Awal (Admin, 19 Kategori, 173 Unit Barang, Aturan Denda)
psql -U postgres -d snaprent -f sql/seeds/00_admin.sql
psql -U postgres -d snaprent -f sql/seeds/01_kategori.sql
psql -U postgres -d snaprent -f sql/seeds/02_barang.sql
psql -U postgres -d snaprent -f sql/seeds/03_denda.sql

# 3. Migration Fitur Pengembalian Per Unit, Denda Progresif & Syarat Ketentuan
psql -U postgres -d snaprent -f sql/migration/pengembalianPerItem.sql
psql -U postgres -d snaprent -f sql/migration/dendaProgresif50kPlusSewa.sql
psql -U postgres -d snaprent -f sql/migration/syaratKetentuan.sql
```

### 3. Konfigurasi Koneksi & Environment
1. Salin `.env.example` menjadi `.env`, lalu atur kredensial PostgreSQL (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`) dan `APP_URL` sesuai lingkungan Anda (misalnya `APP_URL=http://localhost:8000`).
2. Jika nilai di `.env` dibiarkan kosong, `includes/koneksi.php` otomatis menggunakan konfigurasi lokal default (database `snaprent`).

### 4. Jalankan Aplikasi
Menggunakan PHP Built-in Server dari direktori root proyek:

```bash
php -S localhost:8000
```

Buka di browser:
- **Halaman Pelanggan**: `http://localhost:8000`
- **Panel Admin**: `http://localhost:8000/auth/login.php`

### 5. Akun Default Admin
Sesuai `sql/seeds/00_admin.sql`:
- **Username**: `admin`
- **Password**: `admin`

> Segera ubah password default melalui menu **Pengaturan** setelah login pertama.

---

## Ringkasan Aturan Bisnis

1. **Durasi Sewa**: Dihitung per **24 jam penuh** (dibulatkan ke atas, minimal 1 hari) sejak pengambilan pada Hari-H.
2. **Syarat Jaminan Fisik**: Wajib menyerahkan **3 kartu identitas asli** di toko (minimal **1 KTP asli** + **2 kartu pendukung** seperti SIM, KTM, STNK, Paspor, atau Kartu Pelajar) sebelum status transaksi dapat diubah ke `disewa`.
3. **Aturan Denda Keterlambatan Progresif**:
   - **≤ 1 jam**: Masa toleransi (Rp 0)
   - **> 1 s.d. 3 jam**: Denda tetap **Rp 50.000**
   - **> 3 jam**: Denda **Rp 50.000 + tarif sewa 1 hari penuh** per unit yang terlambat

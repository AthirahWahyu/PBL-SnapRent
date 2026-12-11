<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/ketersediaan.php';

if (!is_post()) {
    kirim_json('error', 'Metode permintaan tidak diizinkan. Gunakan metode POST.', 405);
}

// Verifikasi token CSRF untuk endpoint JSON
$tokenDikirim = (string) ($_POST['_csrf_token'] ?? '');
$tokenSesi    = (string) ($_SESSION['_csrf_token'] ?? '');
if ($tokenSesi === '' || !hash_equals($tokenSesi, $tokenDikirim)) {
    kirim_json('error', 'Permintaan tidak valid (token keamanan tidak cocok). Silakan muat ulang halaman.');
}

$tzJakarta = new DateTimeZone('Asia/Jakarta');
$sekarang  = new DateTimeImmutable('now', $tzJakarta);
$hariIni   = $sekarang->format('Y-m-d');

/**
 * Bentuk jadwal SQL (tanggal_waktu_rencana_ambil & tanggal_waktu_rencana_kembali) dari Tanggal Ambil (Y-m-d) dan Durasi (hari).
 */
$bentukJadwalDariDurasi = function (string $tanggalMulai, int $durasiHari) use ($tzJakarta, $sekarang, $hariIni): array {
    $durasiHari = max(1, min(60, $durasiHari));
    $dtTanggal  = DateTimeImmutable::createFromFormat('Y-m-d', $tanggalMulai, $tzJakarta);
    if (!$dtTanggal || $dtTanggal->format('Y-m-d') !== $tanggalMulai) {
        return ['valid' => false, 'pesan' => 'Format tanggal ambil tidak valid.'];
    }

    if ($tanggalMulai < $hariIni) {
        return ['valid' => false, 'pesan' => 'Tanggal ambil sewa tidak boleh berada di masa lalu.'];
    }

    if ($tanggalMulai === $hariIni) {
        $dtMulai = $sekarang;
    } else {
        $dtMulai = $dtTanggal->setTime(8, 0, 0);
    }
    $dtSelesai = $dtMulai->modify('+' . $durasiHari . ' days');

    return [
        'valid'         => true,
        'tanggal_mulai' => $tanggalMulai,
        'hari'          => $durasiHari,
        'mulai_sql'     => $dtMulai->format('Y-m-d H:i:s'),
        'selesai_sql'   => $dtSelesai->format('Y-m-d H:i:s'),
        'mulai_input'   => $dtMulai->format('Y-m-d\TH:i'),
        'selesai_input' => $dtSelesai->format('Y-m-d\TH:i'),
    ];
};

$aksi = trim((string) ($_POST['aksi'] ?? ''));

// ── Mode A: Atur Tanggal Ambil di Dalam Keranjang ────────────────────────────
if ($aksi === 'atur_jadwal') {
    $tanggalMulai = trim((string) ($_POST['tanggal_mulai'] ?? ($_SESSION['keranjang']['tanggal_mulai'] ?? $hariIni)));
    if ($tanggalMulai === '' || $tanggalMulai < $hariIni) {
        $tanggalMulai = $hariIni;
    }

    if (empty($_SESSION['keranjang']) || !is_array($_SESSION['keranjang'])) {
        $_SESSION['keranjang'] = ['items' => []];
    }

    $dtTanggal = DateTimeImmutable::createFromFormat('Y-m-d', $tanggalMulai, $tzJakarta) ?: $sekarang;
    $dtMulai   = ($tanggalMulai === $hariIni) ? $sekarang : $dtTanggal->setTime(8, 0, 0);

    $_SESSION['keranjang']['tanggal_mulai'] = $tanggalMulai;
    $_SESSION['keranjang']['mulai']         = $dtMulai->format('Y-m-d H:i:s');
    $_SESSION['keranjang']['mulai_input']   = $dtMulai->format('Y-m-d\TH:i');

    kirim_json('ok', [
        'message'       => 'Tanggal pengambilan diperbarui menjadi ' . $tanggalMulai . '.',
        'tanggal_mulai' => $tanggalMulai,
        'mulai'         => $_SESSION['keranjang']['mulai'],
        'jumlah_item'   => hitung_item_keranjang(),
    ]);
}

// ── Mode A2: Ubah Durasi Hari Khusus 1 Barang di Keranjang ────────────────────
if ($aksi === 'ubah_durasi_item') {
    $idBarang = ambil_int('id_barang', 'post');
    $durasiBaru = max(1, min(60, (int) ($_POST['durasi_hari'] ?? 1)));

    if ($idBarang === null || empty($_SESSION['keranjang']['items'][$idBarang])) {
        kirim_json('error', 'Barang tidak ditemukan di keranjang.');
    }

    $_SESSION['keranjang']['items'][$idBarang]['hari'] = $durasiBaru;

    kirim_json('ok', [
        'message'     => 'Durasi sewa berhasil diubah menjadi ' . $durasiBaru . ' hari.',
        'id_barang'   => $idBarang,
        'durasi_hari' => $durasiBaru,
        'jumlah_item' => hitung_item_keranjang(),
    ]);
}

// ── Validasi Unit Barang untuk Mode Tambah (Inventaris Per Unit Fisik v2) ─────
$idBarang = ambil_int('id_barang', 'post');
if ($idBarang === null) {
    kirim_json('error', 'ID peralatan tidak valid.');
}

$stmtBrg = $pdo->prepare('
    SELECT id_barang, kode_barang, nama_barang, harga_sewa_per_hari, status_barang
      FROM barang
     WHERE id_barang = :id
     LIMIT 1
');
$stmtBrg->execute([':id' => $idBarang]);
$barang = $stmtBrg->fetch(PDO::FETCH_ASSOC);

if (!$barang) {
    kirim_json('error', 'Peralatan tidak ditemukan di katalog.');
}

if ($barang['status_barang'] !== 'aktif') {
    kirim_json('error', 'Maaf, unit "' . $barang['nama_barang'] . '" (' . $barang['kode_barang'] . ') sedang tidak aktif dan tidak dapat disewa.');
}

// Ambil durasi hari & tanggal ambil jika dikirim spesifik dari form pop-up detail (misal: Pesan Langsung)
$itemsSaatIni   = $_SESSION['keranjang']['items'] ?? [];
$sudahDiKeranjang = isset($itemsSaatIni[$idBarang]);
$durasiKirim    = isset($_POST['durasi_hari']) ? max(1, min(60, (int) $_POST['durasi_hari'])) : null;
$durasiItemIni  = $durasiKirim ?? ($itemsSaatIni[$idBarang]['hari'] ?? 1);

// Tentukan jadwal sewa aktif untuk keranjang
$tanggalMulaiPost      = trim((string) ($_POST['tanggal_mulai'] ?? ''));
$tanggalMulaiKeranjang = $tanggalMulaiPost !== ''
    ? $tanggalMulaiPost
    : (string) ($_SESSION['keranjang']['tanggal_mulai'] ?? '');
$durasiHariKeranjang   = $durasiItemIni;

if ($tanggalMulaiKeranjang === '') {
    $rawMulaiFilter   = trim((string) ($_POST['mulai'] ?? ($_SESSION['rentang_sewa']['mulai'] ?? '')));
    $rawSelesaiFilter = trim((string) ($_POST['selesai'] ?? ($_SESSION['rentang_sewa']['selesai'] ?? '')));

    if ($rawMulaiFilter !== '' && $rawSelesaiFilter !== '') {
        try {
            $dtM = new DateTimeImmutable($rawMulaiFilter, $tzJakarta);
            $dtS = new DateTimeImmutable($rawSelesaiFilter, $tzJakarta);
            if ($dtM->format('Y-m-d') >= $hariIni && $dtS > $dtM) {
                $tanggalMulaiKeranjang = $dtM->format('Y-m-d');
                if ($durasiKirim === null) {
                    $durasiItemIni       = db_hitung_hari($pdo, $dtM->format('Y-m-d H:i:s'), $dtS->format('Y-m-d H:i:s'));
                    $durasiHariKeranjang = $durasiItemIni;
                }
            }
        } catch (Exception) {
            // Gunakan default di bawah
        }
    }
}

if ($tanggalMulaiKeranjang === '' || $tanggalMulaiKeranjang < $hariIni) {
    $tanggalMulaiKeranjang = $hariIni;
}
if ($durasiHariKeranjang < 1) {
    $durasiHariKeranjang = 1;
}

$jadwal = $bentukJadwalDariDurasi($tanggalMulaiKeranjang, $durasiHariKeranjang);
if (!$jadwal['valid']) {
    kirim_json('error', $jadwal['pesan']);
}

$mulaiSql   = $jadwal['mulai_sql'];
$selesaiSql = $jadwal['selesai_sql'];
$tersedia   = cek_unit_tersedia($pdo, $idBarang, $mulaiSql, $selesaiSql);

if (!$tersedia) {
    kirim_json(
        'error',
        'Maaf, unit "' . $barang['nama_barang'] . '" (' . $barang['kode_barang'] . ') tidak tersedia (sudah dipesan/disewa) pada jadwal tersebut.'
    );
}

// 1 baris barang = 1 unit fisik: bila sudah ada di keranjang tanpa perubahan durasi dari modal detail, beri info
if ($sudahDiKeranjang && $durasiKirim === null) {
    kirim_json(
        'error',
        'Unit "' . $barang['nama_barang'] . '" (' . $barang['kode_barang'] . ') sudah ada di keranjang Anda.'
    );
}

if (empty($_SESSION['keranjang']) || !is_array($_SESSION['keranjang'])) {
    $_SESSION['keranjang'] = ['items' => []];
}

$_SESSION['keranjang']['tanggal_mulai'] = $jadwal['tanggal_mulai'];
$_SESSION['keranjang']['hari']          = max((int) ($_SESSION['keranjang']['hari'] ?? 1), $durasiItemIni);
$_SESSION['keranjang']['mulai']         = $jadwal['mulai_sql'];
$_SESSION['keranjang']['selesai']       = $jadwal['selesai_sql'];
$_SESSION['keranjang']['mulai_input']   = $jadwal['mulai_input'];
$_SESSION['keranjang']['selesai_input'] = $jadwal['selesai_input'];
$_SESSION['keranjang']['items'][$idBarang] = [
    'id_barang'    => $idBarang,
    'hari'         => $durasiItemIni,
    'waktu_tambah' => $itemsSaatIni[$idBarang]['waktu_tambah'] ?? time(),
];

$jumlahItem = hitung_item_keranjang();

kirim_json('ok', [
    'message'     => $sudahDiKeranjang
        ? 'Durasi unit "' . $barang['nama_barang'] . '" (' . $barang['kode_barang'] . ') diperbarui di keranjang.'
        : '"' . $barang['nama_barang'] . '" (' . $barang['kode_barang'] . ') berhasil ditambahkan ke keranjang.',
    'id_barang'   => $idBarang,
    'jumlah_item' => $jumlahItem,
    'hari'        => $durasiItemIni,
    'mulai'       => $jadwal['mulai_sql'],
    'selesai'     => $jadwal['selesai_sql'],
]);
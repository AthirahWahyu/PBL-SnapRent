<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/ketersediaan.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_post()) {
    echo json_encode(['status' => 'error', 'message' => 'Metode request tidak valid.']);
    exit;
}

csrf_verifikasi();

$rawInput = file_get_contents('php://input');
$data     = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

$idBarang     = ambil_int('id_barang', 'post') ?? (isset($data['id_barang']) ? (int) $data['id_barang'] : 0);
$durasiHari   = ambil_int('durasi_hari', 'post') ?? (isset($data['durasi_hari']) ? (int) $data['durasi_hari'] : 1);
$tanggalMulai = trim((string) ($data['tanggal_mulai'] ?? ($_POST['tanggal_mulai'] ?? '')));

if ($idBarang <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Peralatan tidak valid.']);
    exit;
}

$durasiHari = max(1, min(60, $durasiHari));

$tzJakarta = new DateTimeZone('Asia/Jakarta');
$sekarang  = new DateTimeImmutable('now', $tzJakarta);
$hariIni   = $sekarang->format('Y-m-d');

if ($tanggalMulai === '' || $tanggalMulai < $hariIni) {
    $tanggalMulai = $hariIni;
}

$dtTanggal = DateTimeImmutable::createFromFormat('Y-m-d', $tanggalMulai, $tzJakarta) ?: $sekarang;
$dtMulai   = ($tanggalMulai === $hariIni) ? $sekarang : $dtTanggal->setTime(8, 0, 0);
$mulaiSql  = $dtMulai->format('Y-m-d H:i:s');
$dtSelesai = $dtMulai->modify('+' . $durasiHari . ' days');
$selesaiSql = $dtSelesai->format('Y-m-d H:i:s');

// Cek ketersediaan barang di DB
$stmt = $pdo->prepare('
    SELECT b.id_barang, b.nama_barang, b.harga_sewa_per_hari, b.stok, b.status_barang
    FROM barang b
    WHERE b.id_barang = :id
    LIMIT 1
');
$stmt->execute([':id' => $idBarang]);
$barang = $stmt->fetch();

if (!$barang || $barang['status_barang'] !== 'aktif') {
    echo json_encode(['status' => 'error', 'message' => 'Peralatan tidak ditemukan atau sedang tidak aktif.']);
    exit;
}

$sisaStok = ambil_sisa_stok($pdo, $idBarang, $mulaiSql, $selesaiSql);
if ($sisaStok < 1) {
    echo json_encode(['status' => 'error', 'message' => 'Maaf, peralatan ini tidak tersedia pada jadwal yang dipilih.']);
    exit;
}

// Simpan data ke session khusus checkout langsung (Buy Now)
// PENTING: $_SESSION['keranjang'] TIDAK DISENTUH SAMA SEKALI
$_SESSION['checkout_langsung'] = [
    'id_barang'     => $idBarang,
    'jumlah'        => 1,
    'hari'          => $durasiHari,
    'tanggal_mulai' => $tanggalMulai,
    'mulai'         => $mulaiSql,
    'selesai'       => $selesaiSql,
];

echo json_encode([
    'status'   => 'ok',
    'message'  => 'Menuju halaman checkout...',
    'redirect' => base_url('booking/checkout.php?mode=direct'),
]);

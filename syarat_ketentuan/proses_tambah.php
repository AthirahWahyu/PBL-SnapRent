<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/koneksi.php';

wajib_login();

if (!is_post()) {
    redirect('syarat_ketentuan/list.php');
}

csrf_verifikasi();

$judulSyarat = trim((string) ($_POST['judul_syarat'] ?? ''));
$isiSyarat   = trim((string) ($_POST['isi_syarat'] ?? ''));
$urutanRaw   = trim((string) ($_POST['urutan'] ?? '1'));
$statusRaw   = trim((string) ($_POST['status_aktif'] ?? '1'));

$_SESSION['_old_syarat'] = [
    'judul_syarat' => $judulSyarat,
    'isi_syarat'   => $isiSyarat,
    'urutan'       => $urutanRaw,
    'status_aktif' => $statusRaw,
];

if ($judulSyarat === '' || mb_strlen($judulSyarat, 'UTF-8') > 100) {
    flash_set('error', 'Judul syarat wajib diisi (maksimal 100 karakter).');
    redirect('syarat_ketentuan/tambah.php');
}

if ($isiSyarat === '') {
    flash_set('error', 'Isi / uraian ketentuan wajib diisi.');
    redirect('syarat_ketentuan/tambah.php');
}

if ($urutanRaw === '' || !ctype_digit($urutanRaw) || strlen($urutanRaw) > 4 || (int) $urutanRaw < 1 || (int) $urutanRaw > 9999) {
    flash_set('error', 'Nomor urutan harus berupa bilangan bulat antara 1 sampai 9999.');
    redirect('syarat_ketentuan/tambah.php');
}

if (!in_array($statusRaw, ['0', '1'], true)) {
    flash_set('error', 'Status tampil tidak valid.');
    redirect('syarat_ketentuan/tambah.php');
}

$urutan      = (int) $urutanRaw;
$statusAktif = ($statusRaw === '1');

try {
    $stmt = $pdo->prepare('
        INSERT INTO syarat_ketentuan (judul_syarat, isi_syarat, urutan, status_aktif)
        VALUES (:judul, :isi, :urutan, :status_aktif)
    ');
    $stmt->bindValue(':judul', $judulSyarat, PDO::PARAM_STR);
    $stmt->bindValue(':isi', $isiSyarat, PDO::PARAM_STR);
    $stmt->bindValue(':urutan', $urutan, PDO::PARAM_INT);
    $stmt->bindValue(':status_aktif', $statusAktif, PDO::PARAM_BOOL);
    $stmt->execute();

    unset($_SESSION['_old_syarat']);
    flash_set('sukses', 'Poin syarat & ketentuan "' . $judulSyarat . '" berhasil ditambahkan.');
    redirect('syarat_ketentuan/list.php');
} catch (PDOException $e) {
    error_log('[SnapRent] Error syarat_ketentuan/proses_tambah.php: ' . $e->getMessage());
    flash_set('error', 'Gagal menyimpan syarat & ketentuan ke database. Pastikan migrasi syaratKetentuan.sql sudah dijalankan.');
    redirect('syarat_ketentuan/tambah.php');
}

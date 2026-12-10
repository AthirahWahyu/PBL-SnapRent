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

$idSyarat  = ambil_int('id_syarat', 'post');
$statusRaw = trim((string) ($_POST['status_aktif'] ?? ''));

if ($idSyarat === null || !in_array($statusRaw, ['0', '1'], true)) {
    flash_set('error', 'Permintaan perubahan status syarat & ketentuan tidak valid.');
    redirect('syarat_ketentuan/list.php');
}

$statusBaru = ($statusRaw === '1');

try {
    $stmt = $pdo->prepare('
        UPDATE syarat_ketentuan
           SET status_aktif = :status_aktif
         WHERE id_syarat = :id
        RETURNING judul_syarat
    ');
    $stmt->bindValue(':status_aktif', $statusBaru, PDO::PARAM_BOOL);
    $stmt->bindValue(':id', $idSyarat, PDO::PARAM_INT);
    $stmt->execute();
    $judul = $stmt->fetchColumn();

    if ($judul === false) {
        flash_set('error', 'Data syarat & ketentuan tidak ditemukan.');
    } else {
        $label = $statusBaru ? 'diaktifkan' : 'dinonaktifkan';
        flash_set('sukses', 'Poin "' . $judul . '" berhasil ' . $label . '.');
    }
} catch (PDOException $e) {
    error_log('[SnapRent] Error syarat_ketentuan/proses_status.php: ' . $e->getMessage());
    flash_set('error', 'Gagal memperbarui status syarat & ketentuan.');
}

redirect('syarat_ketentuan/list.php');

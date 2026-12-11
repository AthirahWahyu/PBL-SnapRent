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

$idSyarat = ambil_int('id_syarat', 'post');
if ($idSyarat === null) {
    flash_set('error', 'ID syarat & ketentuan tidak valid.');
    redirect('syarat_ketentuan/list.php');
}

try {
    $stmt = $pdo->prepare('DELETE FROM syarat_ketentuan WHERE id_syarat = :id RETURNING judul_syarat');
    $stmt->bindValue(':id', $idSyarat, PDO::PARAM_INT);
    $stmt->execute();
    $judul = $stmt->fetchColumn();

    if ($judul === false) {
        flash_set('error', 'Data syarat & ketentuan tidak ditemukan.');
    } else {
        flash_set('sukses', 'Poin syarat & ketentuan "' . $judul . '" berhasil dihapus.');
    }
} catch (PDOException $e) {
    error_log('[SnapRent] Error syarat_ketentuan/hapus.php: ' . $e->getMessage());
    flash_set('error', 'Tidak dapat menghapus poin syarat & ketentuan saat ini. Silakan coba lagi.');
}

redirect('syarat_ketentuan/list.php');

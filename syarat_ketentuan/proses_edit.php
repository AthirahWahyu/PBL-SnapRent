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

$idSyarat    = ambil_int('id_syarat', 'post');
$judulSyarat = trim((string) ($_POST['judul_syarat'] ?? ''));
$isiSyarat   = trim((string) ($_POST['isi_syarat'] ?? ''));
$urutanRaw   = trim((string) ($_POST['urutan'] ?? '1'));
$statusRaw   = trim((string) ($_POST['status_aktif'] ?? '1'));

if ($idSyarat === null) {
    flash_set('error', 'ID syarat & ketentuan tidak valid.');
    redirect('syarat_ketentuan/list.php');
}

$urlEdit = 'syarat_ketentuan/edit.php?id=' . $idSyarat;

$_SESSION['_old_syarat_edit'] = [
    'id_syarat'    => $idSyarat,
    'judul_syarat' => $judulSyarat,
    'isi_syarat'   => $isiSyarat,
    'urutan'       => $urutanRaw,
    'status_aktif' => $statusRaw,
];

if ($judulSyarat === '' || mb_strlen($judulSyarat, 'UTF-8') > 100) {
    flash_set('error', 'Judul syarat wajib diisi (maksimal 100 karakter).');
    redirect($urlEdit);
}

if ($isiSyarat === '') {
    flash_set('error', 'Isi / uraian ketentuan wajib diisi.');
    redirect($urlEdit);
}

if ($urutanRaw === '' || !ctype_digit($urutanRaw) || strlen($urutanRaw) > 4 || (int) $urutanRaw < 1 || (int) $urutanRaw > 9999) {
    flash_set('error', 'Nomor urutan harus berupa bilangan bulat antara 1 sampai 9999.');
    redirect($urlEdit);
}

if (!in_array($statusRaw, ['0', '1'], true)) {
    flash_set('error', 'Status tampil tidak valid.');
    redirect($urlEdit);
}

$urutan      = (int) $urutanRaw;
$statusAktif = ($statusRaw === '1');

try {
    // Trigger trg_syarat_ketentuan_before_update di PostgreSQL otomatis memperbarui tanggal_waktu_diperbarui
    $stmt = $pdo->prepare('
        UPDATE syarat_ketentuan
           SET judul_syarat = :judul,
               isi_syarat   = :isi,
               urutan       = :urutan,
               status_aktif = :status_aktif
         WHERE id_syarat = :id
    ');
    $stmt->bindValue(':judul', $judulSyarat, PDO::PARAM_STR);
    $stmt->bindValue(':isi', $isiSyarat, PDO::PARAM_STR);
    $stmt->bindValue(':urutan', $urutan, PDO::PARAM_INT);
    $stmt->bindValue(':status_aktif', $statusAktif, PDO::PARAM_BOOL);
    $stmt->bindValue(':id', $idSyarat, PDO::PARAM_INT);
    $stmt->execute();

    if ($stmt->rowCount() === 0) {
        unset($_SESSION['_old_syarat_edit']);
        flash_set('error', 'Data syarat & ketentuan tidak ditemukan.');
        redirect('syarat_ketentuan/list.php');
    }

    unset($_SESSION['_old_syarat_edit']);
    flash_set('sukses', 'Poin syarat & ketentuan "' . $judulSyarat . '" berhasil diperbarui.');
    redirect('syarat_ketentuan/list.php');
} catch (PDOException $e) {
    error_log('[SnapRent] Error syarat_ketentuan/proses_edit.php: ' . $e->getMessage());
    flash_set('error', 'Gagal memperbarui syarat & ketentuan. Silakan coba lagi.');
    redirect($urlEdit);
}

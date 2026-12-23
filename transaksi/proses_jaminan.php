<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/koneksi.php';

wajib_login();

if (!is_post()) {
    redirect('transaksi/list.php');
}

csrf_verifikasi();

$idTransaksi = ambil_int('id_transaksi', 'post');
if ($idTransaksi === null) {
    flash_set('error', 'ID transaksi tidak valid.');
    redirect('transaksi/list.php');
}

$urlDetail = 'transaksi/detail.php?id=' . $idTransaksi . '#panelJaminanFisik';

$jenisArr   = $_POST['jenis_jaminan'] ?? [];
$nomorArr   = $_POST['nomor_identitas'] ?? ($_POST['no_identitas'] ?? []);
$catatanArr = $_POST['catatan_jaminan'] ?? ($_POST['catatan'] ?? []);

if (!is_array($jenisArr) || !is_array($nomorArr) || count($nomorArr) < 3) {
    flash_set('error', 'Jaminan wajib terdiri dari 3 kartu identitas (1 KTP + 2 kartu pendukung).');
    redirect($urlDetail);
}

$jenisValid    = ['KTP', 'SIM', 'KTM', 'STNK', 'Paspor', 'Kartu Pelajar', 'Lainnya'];
$barisBersih   = [];
$kombinasiUnik = [];

for ($i = 0; $i < 3; $i++) {
    $jenis   = ($i === 0) ? 'KTP' : trim((string) ($jenisArr[$i] ?? ''));
    $nomor   = trim((string) ($nomorArr[$i] ?? ''));
    $catatan = trim((string) ($catatanArr[$i] ?? ''));

    if (!in_array($jenis, $jenisValid, true)) {
        flash_set('error', 'Jenis jaminan pada kartu ke-' . ($i + 1) . ' tidak valid.');
        redirect($urlDetail);
    }

    // Indeks unik uq_jaminan_satu_ktp membatasi maksimal 1 KTP per transaksi
    if ($i > 0 && $jenis === 'KTP') {
        flash_set('error', 'Kartu pendukung ke-' . ($i + 1) . ' tidak boleh KTP (maksimal 1 KTP per transaksi).');
        redirect($urlDetail);
    }

    if ($nomor === '') {
        flash_set('error', 'Nomor identitas pada kartu ke-' . ($i + 1) . ' (' . $jenis . ') wajib diisi.');
        redirect($urlDetail);
    }

    if (mb_strlen($nomor) > 30) {
        flash_set('error', 'Nomor identitas pada kartu ke-' . ($i + 1) . ' maksimal 30 karakter.');
        redirect($urlDetail);
    }

    // Cek duplikasi pasangan (jenis_jaminan, nomor_identitas) sesuai UNIQUE (id_transaksi, jenis_jaminan, nomor_identitas)
    $kunciUnik = mb_strtoupper($jenis . '|' . $nomor);
    if (isset($kombinasiUnik[$kunciUnik])) {
        flash_set('error', 'Kartu jaminan ' . $jenis . ' dengan nomor "' . $nomor . '" tidak boleh diinput ganda.');
        redirect($urlDetail);
    }
    $kombinasiUnik[$kunciUnik] = true;

    $barisBersih[] = [
        'jenis_jaminan'   => $jenis,
        'nomor_identitas' => $nomor,
        'catatan_jaminan' => ($catatan !== '') ? $catatan : null,
    ];
}

try {
    $pdo->beginTransaction();

    // Kunci baris transaksi untuk memastikan statusnya masih boleh diubah jaminannya
    $stmtCek = $pdo->prepare('SELECT status_transaksi FROM transaksi WHERE id_transaksi = :id FOR UPDATE');
    $stmtCek->execute([':id' => $idTransaksi]);
    $statusSaatIni = $stmtCek->fetchColumn();

    if ($statusSaatIni === false) {
        $pdo->rollBack();
        flash_set('error', 'Transaksi tidak ditemukan.');
        redirect('transaksi/list.php');
    }

    if (!in_array((string) $statusSaatIni, ['menunggu_diambil', 'disewa'], true)) {
        $pdo->rollBack();
        if ((string) $statusSaatIni === 'menunggu_verifikasi') {
            flash_set('error', 'Jaminan hanya dapat diisi setelah transaksi disetujui terlebih dahulu.');
        } else {
            flash_set('error', 'Jaminan tidak dapat diubah karena transaksi sudah berstatus ' . ucfirst((string) $statusSaatIni) . '.');
        }
        redirect($urlDetail);
    }

    // Perbarui jaminan: hapus baris jaminan lama pada transaksi ini lalu masukkan 3 baris baru
    $stmtDel = $pdo->prepare('DELETE FROM jaminan WHERE id_transaksi = :id');
    $stmtDel->execute([':id' => $idTransaksi]);

    $stmtIns = $pdo->prepare("
        INSERT INTO jaminan (id_transaksi, jenis_jaminan, nomor_identitas, status_jaminan, catatan_jaminan)
        VALUES (:id_transaksi, :jenis_jaminan, :nomor_identitas, 'ditahan', :catatan_jaminan)
    ");

    foreach ($barisBersih as $item) {
        $stmtIns->execute([
            ':id_transaksi'    => $idTransaksi,
            ':jenis_jaminan'   => $item['jenis_jaminan'],
            ':nomor_identitas' => $item['nomor_identitas'],
            ':catatan_jaminan' => $item['catatan_jaminan'],
        ]);
    }

    $pdo->commit();
    flash_set('sukses', 'Data 3 kartu jaminan identitas fisik berhasil disimpan.');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[SnapRent] Error transaksi/proses_jaminan.php: ' . $e->getMessage());

    if ($e->getCode() === '23505') {
        flash_set('error', 'Terdapat duplikasi jenis kartu dan nomor identitas pada transaksi ini.');
    } else {
        flash_set('error', 'Gagal menyimpan data jaminan ke database. Silakan coba lagi.');
    }
}

redirect($urlDetail);

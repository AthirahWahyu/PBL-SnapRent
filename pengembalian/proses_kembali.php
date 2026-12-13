<?php
require_once __DIR__ . '/../includes/auth.php';
wajib_login();

require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';

if (!is_post()) {
    flash_set('error', 'Metode request tidak diizinkan.');
    redirect('pengembalian/kembali.php');
}

csrf_verifikasi();

$aksi               = trim((string) ($_POST['aksi'] ?? ''));
$id_transaksi       = ambil_int('id_transaksi', 'post');
$id_barang          = ambil_int('id_barang', 'post');
$waktu_kembali_raw  = trim((string) ($_POST['waktu_kembali'] ?? ''));
$kembalikan_jaminan  = !empty($_POST['kembalikan_jaminan']);
$terima_semua_barang = !empty($_POST['terima_semua_barang']);
$bayar_denda        = !empty($_POST['bayar_denda']);

if ($id_transaksi === null || ($aksi !== 'lunasi_dan_selesaikan' && $waktu_kembali_raw === '')) {
    flash_set('error', 'Data pengembalian tidak lengkap.');
    redirect('pengembalian/kembali.php');
}

$waktuKembaliSql = null;
$dtKembali       = null;
$tz              = new DateTimeZone('Asia/Jakarta');

if ($waktu_kembali_raw !== '') {
    try {
        $dtKembali       = new DateTime(str_replace('T', ' ', $waktu_kembali_raw), $tz);
        $waktuKembaliSql = $dtKembali->format('Y-m-d H:i:s');
    } catch (Throwable) {
        flash_set('error', 'Format waktu pengembalian tidak valid.');
        redirect('pengembalian/kembali.php?id=' . $id_transaksi);
    }
}

$admin   = admin_saat_ini();
$idAdmin = (int) ($admin['id_admin'] ?? 0);
if ($idAdmin <= 0) {
    flash_set('error', 'Sesi admin tidak valid. Silakan login kembali.');
    redirect('auth/login.php');
}

try {
    // Pastikan transaksi valid & berstatus disewa
    $stmtCek = $pdo->prepare('
        SELECT tanggal_waktu_rencana_ambil,
               tanggal_waktu_aktual_kembali,
               status_transaksi,
               status_pembayaran
          FROM transaksi
         WHERE id_transaksi = :id
    ');
    $stmtCek->execute([':id' => $id_transaksi]);
    $trxAwal = $stmtCek->fetch(PDO::FETCH_ASSOC);

    if (!$trxAwal) {
        flash_set('error', 'Transaksi tidak ditemukan.');
        redirect('pengembalian/kembali.php');
    }

    if ($trxAwal['status_transaksi'] !== 'disewa') {
        flash_set('error', 'Hanya transaksi berstatus disewa yang dapat dikembalikan.');
        redirect('pengembalian/kembali.php');
    }

    if ($dtKembali !== null) {
        $dtMulai = new DateTime($trxAwal['tanggal_waktu_rencana_ambil'], $tz);
        if ($dtKembali < $dtMulai) {
            flash_set('error', 'Waktu aktual kembali tidak boleh lebih awal dari jadwal rencana ambil (' . format_tanggal($trxAwal['tanggal_waktu_rencana_ambil']) . ').');
            redirect('pengembalian/kembali.php?id=' . $id_transaksi);
        }
    }

    // ── Mode 1: Pengembalian Bertahap Per Unit Barang (sp_kembalikan_item) ───────
    if ($aksi === 'kembalikan_item' && $id_barang !== null) {
        $pdo->beginTransaction();

        $stmtSpItem = $pdo->prepare('CALL sp_kembalikan_item(:id_transaksi, :id_barang, :waktu, NULL, 0, NULL)');
        $stmtSpItem->execute([
            ':id_transaksi' => $id_transaksi,
            ':id_barang'    => $id_barang,
            ':waktu'        => $waktuKembaliSql,
        ]);

        $pdo->commit();

        flash_set('sukses', 'Pengembalian unit barang berhasil dicatat.');
        redirect('pengembalian/kembali.php?id=' . $id_transaksi);
    }

    // ── Mode 2: Selesaikan Pengembalian (+ Pelunasan Denda & Jaminan) ───────────
    $pdo->beginTransaction();

    if ($aksi !== 'lunasi_dan_selesaikan') {
        // Cek apakah masih ada unit belum kembali atau jaminan belum dicentang
        $stmtCekBelum = $pdo->prepare("SELECT COUNT(*) FROM detail_transaksi WHERE id_transaksi = :id AND status_pengembalian <> 'dikembalikan'");
        $stmtCekBelum->execute([':id' => $id_transaksi]);
        $jumlahBelum = (int) $stmtCekBelum->fetchColumn();

        if ($jumlahBelum > 0 && !$terima_semua_barang) {
            $pdo->rollBack();
            flash_set('error', 'Masih ada ' . $jumlahBelum . ' unit barang yang belum diterima. Centang "Seluruh barang sudah diterima kembali" atau klik "Terima Barang Ini" satu per satu terlebih dahulu.');
            redirect('pengembalian/kembali.php?id=' . $id_transaksi);
        }

        $stmtCekJamDitahanAwal = $pdo->prepare("SELECT COUNT(*) FROM jaminan WHERE id_transaksi = :id AND status_jaminan = 'ditahan'");
        $stmtCekJamDitahanAwal->execute([':id' => $id_transaksi]);
        $jumlahJamDitahanAwal = (int) $stmtCekJamDitahanAwal->fetchColumn();
        if ($jumlahJamDitahanAwal > 0 && !$kembalikan_jaminan) {
            $pdo->rollBack();
            flash_set('error', 'Kartu identitas jaminan belum ditandai dikembalikan. Centang seluruh kartu jaminan terlebih dahulu sebelum menyelesaikan pengembalian.');
            redirect('pengembalian/kembali.php?id=' . $id_transaksi);
        }

        if ($jumlahBelum > 0 || empty($trxAwal['tanggal_waktu_aktual_kembali'])) {
            // 1. Panggil stored procedure sp_proses_pengembalian di PostgreSQL
            $stmtSp = $pdo->prepare('CALL sp_proses_pengembalian(:id, :waktu)');
            $stmtSp->execute([
                ':id'    => $id_transaksi,
                ':waktu' => $waktuKembaliSql,
            ]);

            // Pastikan seluruh detail_transaksi bertanda dikembalikan
            $stmtUpdDetail = $pdo->prepare("
                UPDATE detail_transaksi
                   SET status_pengembalian          = 'dikembalikan',
                       tanggal_waktu_aktual_kembali = COALESCE(tanggal_waktu_aktual_kembali, :waktu)
                 WHERE id_transaksi = :id
                   AND status_pengembalian <> 'dikembalikan'
            ");
            $stmtUpdDetail->execute([
                ':id'    => $id_transaksi,
                ':waktu' => $waktuKembaliSql,
            ]);
        }
    }

    // 2. Jika ada konfirmasi bayar denda / sisa tagihan & status belum lunas, catat pembayaran ke tabel pembayaran
    if ($bayar_denda) {
        $stmtCekBayar = $pdo->prepare('SELECT status_pembayaran FROM transaksi WHERE id_transaksi = :id');
        $stmtCekBayar->execute([':id' => $id_transaksi]);
        if ($stmtCekBayar->fetchColumn() !== 'lunas') {
            $stmtBayar = $pdo->prepare("CALL sp_catat_pembayaran(:id, :id_admin, 'denda_kerusakan', 'tunai')");
            $stmtBayar->execute([
                ':id'       => $id_transaksi,
                ':id_admin' => $idAdmin,
            ]);
        }
    }

    // 3. Bila checkbox dicentang, kembalikan seluruh jaminan transaksi melalui stored procedure (jika masih ada yang ditahan)
    if ($kembalikan_jaminan) {
        $stmtCekJamDitahan = $pdo->prepare("SELECT 1 FROM jaminan WHERE id_transaksi = :id AND status_jaminan = 'ditahan' LIMIT 1");
        $stmtCekJamDitahan->execute([':id' => $id_transaksi]);
        if ($stmtCekJamDitahan->fetchColumn()) {
            $stmtJam = $pdo->prepare('CALL sp_kembalikan_jaminan(:id)');
            $stmtJam->execute([':id' => $id_transaksi]);
        }
    }

    // 4. Jika waktu kembali tercatat, pembayaran lunas, dan tidak ada jaminan ditahan -> selesaikan transaksi
    $stmtCekSelesai = $pdo->prepare(<<<'SQL'
        SELECT t.status_pembayaran,
               t.tanggal_waktu_aktual_kembali,
               EXISTS (
                   SELECT 1 FROM jaminan j
                    WHERE j.id_transaksi = t.id_transaksi
                      AND j.status_jaminan = 'ditahan'
               ) AS masih_ditahan
          FROM transaksi t
         WHERE t.id_transaksi = :id
    SQL);
    $stmtCekSelesai->execute([':id' => $id_transaksi]);
    $cekSelesai = $stmtCekSelesai->fetch(PDO::FETCH_ASSOC);

    if (
        $cekSelesai
        && !empty($cekSelesai['tanggal_waktu_aktual_kembali'])
        && $cekSelesai['status_pembayaran'] === 'lunas'
        && !$cekSelesai['masih_ditahan']
    ) {
        $stmtSelesai = $pdo->prepare('CALL sp_selesaikan_transaksi(:id)');
        $stmtSelesai->execute([':id' => $id_transaksi]);
    }

    $pdo->commit();

    // 5. Baca status & rincian denda final langsung dari database
    $stmtFinal = $pdo->prepare(<<<'SQL'
        SELECT t.id_transaksi,
               t.status_transaksi,
               t.status_pembayaran,
               t.tanggal_waktu_aktual_kembali,
               t.total_denda_keterlambatan,
               t.total_tagihan,
               t.total_dibayar,
               d.jenis_denda,
               d.keterangan AS keterangan_denda
          FROM transaksi t
          LEFT JOIN denda d ON d.id_denda = t.id_denda
         WHERE t.id_transaksi = :id
    SQL);
    $stmtFinal->execute([':id' => $id_transaksi]);
    $final = $stmtFinal->fetch(PDO::FETCH_ASSOC);

    $kodeSr      = '#SR-' . str_pad((string) $id_transaksi, 4, '0', STR_PAD_LEFT);
    $ketDenda    = $final['keterangan_denda'] ?? 'Tepat waktu (tanpa denda)';
    $sisaTagihan = max(0.0, (float) ($final['total_tagihan'] ?? 0) - (float) ($final['total_dibayar'] ?? 0));

    if (($final['status_transaksi'] ?? '') === 'selesai') {
        $pesanSukses = sprintf(
            'Pengembalian %s berhasil diproses dan transaksi dinyatakan SELESAI. Denda Final: %s (%s) | Total Tagihan Akhir: %s.',
            $kodeSr,
            format_rupiah($final['total_denda_keterlambatan'] ?? 0),
            $ketDenda,
            format_rupiah($final['total_tagihan'] ?? 0)
        );
        flash_set('sukses', $pesanSukses);
    } elseif ($sisaTagihan > 0) {
        $pesanInfo = sprintf(
            'Pengembalian barang %s dicatat. Menunggu pelunasan denda sebesar %s untuk menyelesaikan transaksi.',
            $kodeSr,
            format_rupiah($sisaTagihan)
        );
        flash_set('info', $pesanInfo);
    } else {
        $pesanInfo = sprintf(
            'Pengembalian barang %s dicatat. Kembalikan kartu jaminan yang masih ditahan untuk menyelesaikan transaksi.',
            $kodeSr
        );
        flash_set('info', $pesanInfo);
    }

    redirect('pengembalian/kembali.php?id=' . $id_transaksi . '&hasil=1');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash_set('error', 'Gagal memproses pengembalian: ' . $e->getMessage());
    redirect('pengembalian/kembali.php?id=' . $id_transaksi);
}

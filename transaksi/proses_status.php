<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/ketersediaan.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/whatsapp.php';

wajib_login();

if (!is_post()) {
    redirect('transaksi/list.php');
}

csrf_verifikasi();

$idTransaksi = ambil_int('id_transaksi', 'post');
$aksi        = trim($_POST['aksi'] ?? '');

if ($idTransaksi === null) {
    flash_set('error', 'ID transaksi tidak valid.');
    redirect('transaksi/list.php');
}

$urlDetail = 'transaksi/detail.php?id=' . $idTransaksi . '#panelTindakanAdmin';
$admin     = admin_saat_ini();
$idAdmin   = (int) ($admin['id_admin'] ?? 0);

if ($idAdmin <= 0) {
    flash_set('error', 'Sesi admin tidak valid. Silakan login ulang.');
    redirect('auth/login.php');
}

// Daftar transisi status_transaksi yang diizinkan oleh mesin status
$transisiDiizinkan = [
    'setujui'  => ['dari' => ['menunggu_verifikasi'],                        'ke' => 'menunggu_diambil'],
    'disewa'   => ['dari' => ['menunggu_diambil'],                           'ke' => 'disewa'],
    'batalkan' => ['dari' => ['menunggu_verifikasi', 'menunggu_diambil'],    'ke' => 'dibatalkan'],
];

try {
    $pdo->beginTransaction();

    // Kunci baris transaksi agar tidak terjadi race condition
    $stmt = $pdo->prepare('
        SELECT t.id_transaksi,
               t.status_transaksi,
               t.status_pembayaran,
               t.tanggal_waktu_rencana_ambil,
               t.tanggal_waktu_rencana_kembali,
               pb.jenis_pembayaran AS jenis_pembayaran_awal
        FROM transaksi t
        LEFT JOIN LATERAL (
            SELECT jenis_pembayaran
            FROM pembayaran
            WHERE id_transaksi = t.id_transaksi
            ORDER BY id_pembayaran ASC
            LIMIT 1
        ) pb ON TRUE
        WHERE t.id_transaksi = :id
        FOR UPDATE OF t
    ');
    $stmt->execute([':id' => $idTransaksi]);
    $transaksi = $stmt->fetch();

    if (!$transaksi) {
        $pdo->rollBack();
        flash_set('error', 'Data transaksi tidak ditemukan.');
        redirect('transaksi/list.php');
    }

    $statusSaatIni = (string) $transaksi['status_transaksi'];
    $bayarSaatIni  = (string) $transaksi['status_pembayaran'];
    $skemaSaatIni  = (string) ($transaksi['jenis_pembayaran_awal'] ?? 'lunas_awal');

    // ── Aksi 1: Tandai Lunas (Khusus Pelunasan DP 50% sebelum barang diambil) ─
    if ($aksi === 'lunas') {
        if (in_array($statusSaatIni, ['dibatalkan', 'selesai'], true)) {
            $pdo->rollBack();
            flash_set('error', 'Pembayaran tidak dapat diubah karena transaksi sudah berstatus ' . ucfirst($statusSaatIni) . '.');
            redirect($urlDetail);
        }
        if ($skemaSaatIni !== 'dp_50') {
            $pdo->rollBack();
            flash_set('error', 'Pelunasan pada halaman transaksi hanya berlaku untuk skema pembayaran DP 50%.');
            redirect($urlDetail);
        }
        if ($statusSaatIni === 'disewa') {
            $pdo->rollBack();
            flash_set('error', 'Pelunasan denda saat masa sewa diverifikasi langsung melalui halaman Pengembalian Barang.');
            redirect('pengembalian/kembali.php?id=' . $idTransaksi);
        }
        if ($bayarSaatIni === 'lunas') {
            $pdo->rollBack();
            flash_set('info', 'Pembayaran untuk transaksi ini sudah berstatus Lunas.');
            redirect($urlDetail);
        }
        if ($statusSaatIni === 'menunggu_verifikasi') {
            $pdo->rollBack();
            flash_set('error', 'Bukti pembayaran diverifikasi lewat aksi Setujui; pelunasan dicatat setelah booking disetujui.');
            redirect($urlDetail);
        }

        // Wajib jaminan lengkap (min. 3 kartu termasuk 1 KTP) sebelum menandai lunas
        $stmtCekJaminan = $pdo->prepare("
            SELECT COUNT(*) AS total_jaminan,
                   SUM(CASE WHEN jenis_jaminan = 'KTP' AND TRIM(COALESCE(nomor_identitas, '')) <> '' THEN 1 ELSE 0 END) AS total_ktp
            FROM jaminan
            WHERE id_transaksi = :id
        ");
        $stmtCekJaminan->execute([':id' => $idTransaksi]);
        $infoJaminan = $stmtCekJaminan->fetch();
        $totalJaminan = (int) ($infoJaminan['total_jaminan'] ?? 0);
        $totalKtp     = (int) ($infoJaminan['total_ktp'] ?? 0);
        if ($totalJaminan < 3 || $totalKtp < 1) {
            $pdo->rollBack();
            flash_set('error', 'Catat dan simpan 3 kartu jaminan (wajib 1 KTP) terlebih dahulu sebelum menandai lunas.');
            redirect($urlDetail);
        }

        // status_pembayaran dikelola database: catat pelunasan sisa tagihan ke tabel pembayaran
        $stmtUpd = $pdo->prepare("CALL sp_catat_pembayaran(:id, :id_admin, 'pelunasan', 'tunai')");
        $stmtUpd->execute([
            ':id'       => $idTransaksi,
            ':id_admin' => $idAdmin,
        ]);
        $pdo->commit();

        flash_set('sukses', 'Status pembayaran DP 50% berhasil ditandai sebagai Lunas.');
        redirect($urlDetail);
    }

    // ── Validasi apakah aksi termasuk dalam mesin status ─────────────────────
    if (!isset($transisiDiizinkan[$aksi])) {
        $pdo->rollBack();
        flash_set('error', 'Aksi perubahan status tidak dikenali.');
        redirect($urlDetail);
    }

    $aturan     = $transisiDiizinkan[$aksi];
    $statusBaru = $aturan['ke'];

    // Validasi transisi dari status saat ini
    if (!in_array($statusSaatIni, $aturan['dari'], true)) {
        $pdo->rollBack();
        flash_set(
            'error',
            'Transisi status tidak diizinkan: tidak dapat mengubah dari "' . ucfirst($statusSaatIni) . '" menjadi "' . ucfirst($statusBaru) . '".'
        );
        redirect($urlDetail);
    }

    // ── Aksi 2: Setujui (menunggu_verifikasi -> menunggu_diambil) ────────────
    if ($aksi === 'setujui') {
        // sp_setujui_booking: status -> menunggu_diambil, memverifikasi pembayaran awal & menyinkronkan total_dibayar
        $stmtUpd = $pdo->prepare('CALL sp_setujui_booking(:id, :id_admin)');
        $stmtUpd->execute([
            ':id'       => $idTransaksi,
            ':id_admin' => $idAdmin,
        ]);

        $pdo->commit();

        // Ambil data transaksi terbaru, pembayaran awal, & detail barang untuk menyusun link WhatsApp
        try {
            $stmtFetch = $pdo->prepare('
                SELECT t.*,
                       p.nama_penyewa,
                       p.nomor_telepon,
                       pb.jenis_pembayaran,
                       pb.metode_pembayaran,
                       pb.nominal_pembayaran
                FROM transaksi t
                JOIN penyewa p ON p.id_penyewa = t.id_penyewa
                LEFT JOIN LATERAL (
                    SELECT jenis_pembayaran, metode_pembayaran, nominal_pembayaran
                    FROM pembayaran
                    WHERE id_transaksi = t.id_transaksi
                    ORDER BY id_pembayaran ASC
                    LIMIT 1
                ) pb ON TRUE
                WHERE t.id_transaksi = :id
                LIMIT 1
            ');
            $stmtFetch->execute([':id' => $idTransaksi]);
            $transaksiTerbaru = $stmtFetch->fetch();

            $stmtItems = $pdo->prepare('
                SELECT dt.harga_sewa_per_hari, dt.durasi_sewa_hari, dt.subtotal_sewa, b.kode_barang, b.nama_barang
                FROM detail_transaksi dt
                JOIN barang b ON b.id_barang = dt.id_barang
                WHERE dt.id_transaksi = :id
                ORDER BY dt.id_barang ASC
            ');
            $stmtItems->execute([':id' => $idTransaksi]);
            $itemsTerbaru = $stmtItems->fetchAll();

            if ($transaksiTerbaru && !empty($transaksiTerbaru['nomor_telepon'])) {
                $linkWa = buat_link_wa_invoice($transaksiTerbaru, $itemsTerbaru);
                if ($linkWa !== '') {
                    $_SESSION['kirim_wa_invoice'] = [
                        'link'          => $linkWa,
                        'nama_penyewa'  => $transaksiTerbaru['nama_penyewa'],
                        'nomor_telepon' => $transaksiTerbaru['nomor_telepon'],
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('[SnapRent] Gagal generate link WA invoice: ' . $e->getMessage());
        }

        flash_set('sukses', 'Pesanan berhasil disetujui. Unit barang siap diserahkan kepada penyewa.');
        redirect($urlDetail);
    }

    // ── Aksi 3: Mulai Sewa / Serahkan Barang (menunggu_diambil -> disewa) ────
    if ($aksi === 'disewa') {
        // sp_mulai_sewa: syarat Hari-H, lunas, dan 3 jaminan ditahan divalidasi trigger database
        $stmtUpd = $pdo->prepare('CALL sp_mulai_sewa(:id)');
        $stmtUpd->execute([':id' => $idTransaksi]);

        $pdo->commit();
        flash_set('sukses', 'Status transaksi diubah menjadi Disewa. Barang telah diserahkan kepada penyewa.');
        redirect($urlDetail);
    }

    // ── Aksi 4: Batalkan (menunggu_verifikasi | menunggu_diambil -> dibatalkan) ─
    if ($aksi === 'batalkan') {
        $alasanBatal = trim((string) ($_POST['alasan_pembatalan'] ?? ''));

        // sp_batalkan_booking: status_pembayaran menjadi 'ditolak' atau 'hangus' sesuai tahap
        $stmtUpd = $pdo->prepare('CALL sp_batalkan_booking(:id, :id_admin)');
        $stmtUpd->execute([
            ':id'       => $idTransaksi,
            ':id_admin' => $idAdmin,
        ]);

        // Simpan alasan pembatalan di kolom pembayaran.catatan_pembayaran (tanpa ubah skema DB)
        if ($alasanBatal !== '') {
            $stmtAlasan = $pdo->prepare("
                UPDATE pembayaran
                   SET catatan_pembayaran = CASE
                       WHEN COALESCE(catatan_pembayaran, '') = '' THEN :catatan
                       ELSE catatan_pembayaran || E'\n' || :catatan
                   END
                 WHERE id_transaksi = :id
            ");
            $stmtAlasan->execute([
                ':catatan' => '[Dibatalkan] ' . $alasanBatal,
                ':id'      => $idTransaksi,
            ]);
        }

        // Kembalikan status jaminan bila sudah sempat dicatat
        $stmtJmBack = $pdo->prepare("
            UPDATE jaminan
               SET status_jaminan             = 'dikembalikan',
                   tanggal_waktu_dikembalikan = CURRENT_TIMESTAMP
             WHERE id_transaksi = :id
               AND status_jaminan = 'ditahan'
        ");
        $stmtJmBack->execute([':id' => $idTransaksi]);

        $pdo->commit();

        // Susun link WhatsApp pemberitahuan pembatalan sesuai alasan yang diinput admin
        try {
            $stmtFetch = $pdo->prepare('
                SELECT t.*, p.nama_penyewa, p.nomor_telepon
                FROM transaksi t
                JOIN penyewa p ON p.id_penyewa = t.id_penyewa
                WHERE t.id_transaksi = :id
                LIMIT 1
            ');
            $stmtFetch->execute([':id' => $idTransaksi]);
            $transaksiTerbaru = $stmtFetch->fetch();

            $stmtItems = $pdo->prepare('
                SELECT b.kode_barang, b.nama_barang
                FROM detail_transaksi dt
                JOIN barang b ON b.id_barang = dt.id_barang
                WHERE dt.id_transaksi = :id
                ORDER BY dt.id_barang ASC
            ');
            $stmtItems->execute([':id' => $idTransaksi]);
            $itemsTerbaru = $stmtItems->fetchAll();

            $alasanWa = $alasanBatal !== ''
                ? $alasanBatal
                : ($statusSaatIni === 'menunggu_verifikasi'
                    ? 'Bukti pembayaran tidak valid / nominal tidak sesuai.'
                    : 'Dibatalkan karena customer sudah melewati batas waktu pengambilan.');

            if ($transaksiTerbaru && !empty($transaksiTerbaru['nomor_telepon'])) {
                $linkWaBatal = buat_link_wa_pembatalan($transaksiTerbaru, $itemsTerbaru, $alasanWa);
                if ($linkWaBatal !== '') {
                    $_SESSION['kirim_wa_batal'] = [
                        'link'          => $linkWaBatal,
                        'nama_penyewa'  => $transaksiTerbaru['nama_penyewa'],
                        'nomor_telepon' => $transaksiTerbaru['nomor_telepon'],
                        'alasan'        => $alasanWa,
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('[SnapRent] Gagal generate link WA pembatalan: ' . $e->getMessage());
        }

        flash_set('sukses', 'Transaksi berhasil dibatalkan.');
        redirect($urlDetail);
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $pesanMentah = $e->getMessage();
    error_log('[SnapRent] Error transaksi/proses_status.php: ' . $pesanMentah);

    // Tangkap exception ketersediaan unit/jadwal PostgreSQL
    if (stripos($pesanMentah, 'bentrok') !== false || stripos($pesanMentah, 'sudah dipesan') !== false
        || stripos($pesanMentah, 'tidak tersedia') !== false) {
        $labelBarang = 'terkait';
        if (preg_match('/Unit barang\s+(?:\S+\s+\()?(\d+)/i', $pesanMentah, $matches)) {
            $idBarangBentrok = (int) $matches[1];
            try {
                $stmtBrg = $pdo->prepare('SELECT kode_barang, nama_barang FROM barang WHERE id_barang = :id LIMIT 1');
                $stmtBrg->execute([':id' => $idBarangBentrok]);
                $brgInfo = $stmtBrg->fetch();
                if ($brgInfo) {
                    $labelBarang = '"' . $brgInfo['nama_barang'] . '" (' . $brgInfo['kode_barang'] . ')';
                } else {
                    $labelBarang = '#' . $idBarangBentrok;
                }
            } catch (PDOException) {
                $labelBarang = '#' . $idBarangBentrok;
            }
        }
        flash_set('error', 'Unit barang ' . $labelBarang . ' sudah dipesan pada rentang waktu tersebut.');
    } elseif ($e->getCode() === 'P0001' && preg_match('/ERROR:\s+(.+)$/s', $pesanMentah, $mPesan)) {
        // Pesan RAISE EXCEPTION dari aturan database (Hari-H, lunas, jaminan, dll.) sudah berbahasa Indonesia
        flash_set('error', trim(preg_replace('/\s*CONTEXT:.*$/s', '', $mPesan[1])));
    } else {
        flash_set('error', 'Gagal memperbarui status transaksi. Silakan coba lagi.');
    }

    redirect($urlDetail);
}

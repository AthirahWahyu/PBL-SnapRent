<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/ketersediaan.php';
require_once __DIR__ . '/../includes/upload.php';

if (!is_post()) {
    redirect('booking/checkout.php');
}

csrf_verifikasi();

// 1. Pastikan keranjang (atau mode direct) masih berisi barang
$modeCheckout = trim((string) ($_POST['mode_checkout'] ?? ''));
$isDirect     = ($modeCheckout === 'direct' && !empty($_SESSION['checkout_langsung']));

if ($isDirect) {
    $directData     = $_SESSION['checkout_langsung'];
    $idDirect       = (int) ($directData['id_barang'] ?? 0);
    $itemsKeranjang = $idDirect > 0 ? [$idDirect => ['hari' => (int) ($directData['hari'] ?? 1)]] : [];
    $tanggalMulai   = (string) ($directData['tanggal_mulai'] ?? '');
} else {
    $itemsKeranjang = $_SESSION['keranjang']['items'] ?? [];
    $tanggalMulai   = (string) ($_SESSION['keranjang']['tanggal_mulai'] ?? '');
}

if (empty($itemsKeranjang) || !is_array($itemsKeranjang)) {
    flash_set('error', 'Keranjang Anda kosong atau sesi telah berakhir. Silakan pilih peralatan kembali.');
    redirect('index.php');
}

// 2. Ambil & Validasi Input Form
$namaPenyewa      = trim((string) ($_POST['nama_penyewa'] ?? ''));
$rawTelepon       = trim((string) ($_POST['nomor_telepon'] ?? ($_POST['no_telepon'] ?? '')));
$nomorTelepon     = preg_replace('/[\s\-().]/', '', $rawTelepon);
$metodePembayaran = trim((string) ($_POST['metode_pembayaran'] ?? ''));
$jenisPembayaran  = trim((string) ($_POST['jenis_pembayaran'] ?? 'lunas_awal'));
$setujuSyarat     = !empty($_POST['setuju_syarat_ketentuan']) || !empty($_POST['setuju_syarat']);

// Simpan input lama agar tidak hilang bila ada validasi yang gagal
$_SESSION['_checkout_old'] = [
    'nama_penyewa'      => $namaPenyewa,
    'nomor_telepon'     => $nomorTelepon,
    'metode_pembayaran' => $metodePembayaran,
    'jenis_pembayaran'  => $jenisPembayaran,
];

$urlCheckout = $isDirect ? 'booking/checkout.php?mode=direct' : 'booking/checkout.php';

$panjangNama = mb_strlen($namaPenyewa, 'UTF-8');
if ($panjangNama < 3 || $panjangNama > 100) {
    flash_set('error', 'Nama lengkap wajib diisi antara 3 sampai 100 karakter.');
    redirect($urlCheckout);
}

if (!preg_match('/^\+?[0-9]{8,14}$/', $nomorTelepon)) {
    flash_set('error', 'Format Nomor WhatsApp/Telepon tidak valid. Gunakan 8 sampai 14 digit angka (contoh: 081234567890).');
    redirect($urlCheckout);
}

$metodeValid = ['transfer', 'qris'];
if (!in_array($metodePembayaran, $metodeValid, true)) {
    flash_set('error', 'Silakan pilih metode pembayaran yang valid (Transfer Bank atau QRIS). Pembayaran tunai tidak tersedia.');
    redirect($urlCheckout);
}

$jenisValid = ['lunas_awal', 'dp_50'];
if (!in_array($jenisPembayaran, $jenisValid, true)) {
    $jenisPembayaran = 'lunas_awal';
}

if (!$setujuSyarat) {
    flash_set('error', 'Anda wajib menyetujui Syarat & Ketentuan penyewaan terlebih dahulu.');
    redirect($urlCheckout);
}

// 3. Validasi & Simpan File Bukti Pembayaran
if (empty($_FILES['bukti_pembayaran']) || ($_FILES['bukti_pembayaran']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    flash_set('error', 'Wajib mengunggah file bukti pembayaran (struk/tangkapan layar transfer atau QRIS).');
    redirect($urlCheckout);
}

try {
    $pathBukti = simpan_bukti_pembayaran($_FILES['bukti_pembayaran']);
} catch (RuntimeException $re) {
    flash_set('error', $re->getMessage());
    redirect($urlCheckout);
}

// 4. Validasi Rentang Waktu & Durasi dari Keranjang
$tzJakarta = new DateTimeZone('Asia/Jakarta');
$sekarang  = new DateTimeImmutable('now', $tzJakarta);
$hariIni   = $sekarang->format('Y-m-d');

if ($tanggalMulai === '') {
    $tanggalMulai = $hariIni;
}
if ($tanggalMulai < $hariIni) {
    flash_set('error', 'Tanggal mulai sewa pada keranjang sudah lewat. Silakan perbarui tanggal sewa Anda.');
    redirect($urlCheckout);
}

$dtTanggal = DateTimeImmutable::createFromFormat('Y-m-d', $tanggalMulai, $tzJakarta) ?: $sekarang;
$dtMulai   = ($tanggalMulai === $hariIni) ? $sekarang : $dtTanggal->setTime(8, 0, 0);
$mulaiSql  = $dtMulai->format('Y-m-d H:i:s');

// Hitung durasi maksimal untuk tanggal_waktu_rencana_kembali pada transaksi induk
$maksDurasiHari = 1;
foreach ($itemsKeranjang as $it) {
    $d = max(1, (int) ($it['hari'] ?? 1));
    if ($d > $maksDurasiHari) {
        $maksDurasiHari = $d;
    }
}
$dtSelesai  = $dtMulai->modify('+' . $maksDurasiHari . ' days');
$selesaiSql = $dtSelesai->format('Y-m-d H:i:s');

// 5. Urutkan ID Barang untuk Mencegah Deadlock Saat Trigger Mengunci Baris Barang
$idsBarang = array_values(array_filter(array_map('intval', array_keys($itemsKeranjang)), fn($v) => $v > 0));
sort($idsBarang);

if (empty($idsBarang)) {
    unset($_SESSION['keranjang'], $_SESSION['checkout_langsung']);
    flash_set('error', 'Tidak ada peralatan valid di dalam keranjang.');
    redirect('index.php');
}

// Ambil kode & nama barang untuk keperluan pesan error manusiawi bila terjadi bentrok
$placeholders = implode(',', array_fill(0, count($idsBarang), '?'));
$stmtNama = $pdo->prepare("SELECT id_barang, kode_barang, nama_barang FROM barang WHERE id_barang IN ($placeholders)");
$stmtNama->execute($idsBarang);
$mapNamaBarang = [];
foreach ($stmtNama->fetchAll(PDO::FETCH_ASSOC) as $b) {
    $mapNamaBarang[(int) $b['id_barang']] = $b['nama_barang'] . ' (' . $b['kode_barang'] . ')';
}

// ── 6. Eksekusi Transaksi Database Atomik (Skema REVISI v2) ──────────────────
try {
    $pdo->beginTransaction();

    // A. Cari penyewa berdasarkan nomor_telepon; perbarui nama bila berbeda, atau INSERT baru
    $stmtPenyewa = $pdo->prepare('
        INSERT INTO penyewa (nama_penyewa, nomor_telepon)
        VALUES (:nama, :tel)
        ON CONFLICT (nomor_telepon) DO UPDATE
            SET nama_penyewa = EXCLUDED.nama_penyewa
        RETURNING id_penyewa
    ');
    $stmtPenyewa->execute([
        ':nama' => $namaPenyewa,
        ':tel'  => $nomorTelepon,
    ]);
    $idPenyewa = (int) $stmtPenyewa->fetchColumn();

    // B. Insert baris transaksi (nomor_transaksi diisi otomatis oleh trigger trg_transaksi_before_insert)
    $stmtTrx = $pdo->prepare("
        INSERT INTO transaksi (
            id_penyewa,
            tanggal_waktu_rencana_ambil,
            tanggal_waktu_rencana_kembali,
            setuju_syarat_ketentuan,
            status_pembayaran,
            status_transaksi
        ) VALUES (
            :id_penyewa,
            :rencana_ambil,
            :rencana_kembali,
            TRUE,
            'menunggu_verifikasi',
            'menunggu_verifikasi'
        )
        RETURNING id_transaksi
    ");
    $stmtTrx->execute([
        ':id_penyewa'      => $idPenyewa,
        ':rencana_ambil'   => $mulaiSql,
        ':rencana_kembali' => $selesaiSql,
    ]);
    $idTransaksi = (int) $stmtTrx->fetchColumn();

    // C. Insert detail_transaksi berurutan menurut id_barang (1 baris = 1 unit fisik unik)
    // Trigger trg_detail_before_write mengunci baris barang, memvalidasi fn_unit_tersedia(),
    // mengisi harga_sewa_per_hari & tanggal_waktu_rencana_kembali, menghitung subtotal_sewa,
    // dan trg_detail_after_write menyinkronkan total_tagihan pada tabel transaksi.
    $stmtDetail = $pdo->prepare("
        INSERT INTO detail_transaksi (
            id_transaksi,
            id_barang,
            durasi_sewa_hari,
            tanggal_waktu_rencana_kembali,
            status_pengembalian
        ) VALUES (
            :id_transaksi,
            :id_barang,
            :durasi_sewa_hari,
            :rencana_kembali,
            'disewa'
        )
    ");

    foreach ($idsBarang as $idBrg) {
        if (!isset($mapNamaBarang[$idBrg])) {
            throw new RuntimeException('Unit barang #' . $idBrg . ' tidak ditemukan di katalog.');
        }
        $durasiItem    = max(1, (int) ($itemsKeranjang[$idBrg]['hari'] ?? 1));
        $dtSelesaiItem = $dtMulai->modify('+' . $durasiItem . ' days');

        $stmtDetail->execute([
            ':id_transaksi'     => $idTransaksi,
            ':id_barang'        => $idBrg,
            ':durasi_sewa_hari' => $durasiItem,
            ':rencana_kembali'  => $dtSelesaiItem->format('Y-m-d H:i:s'),
        ]);
    }

    // D. Ambil total_tagihan aktual hasil kalkulasi trigger DB untuk dicatat di tabel pembayaran
    $stmtTotal = $pdo->prepare('SELECT total_tagihan FROM transaksi WHERE id_transaksi = :id');
    $stmtTotal->execute([':id' => $idTransaksi]);
    $totalTagihan = (float) $stmtTotal->fetchColumn();

    if ($totalTagihan <= 0) {
        throw new RuntimeException('Total tagihan transaksi tidak valid.');
    }

    $nominalBayarAwal = ($jenisPembayaran === 'dp_50')
        ? round($totalTagihan * 0.5, 2)
        : $totalTagihan;

    // E. Insert baris pembayaran awal ke tabel pembayaran (terpisah di REVISI v2)
    $stmtBayar = $pdo->prepare("
        INSERT INTO pembayaran (
            id_transaksi,
            jenis_pembayaran,
            metode_pembayaran,
            nominal_pembayaran,
            path_bukti_pembayaran,
            status_verifikasi
        ) VALUES (
            :id_transaksi,
            :jenis_pembayaran,
            :metode_pembayaran,
            :nominal_pembayaran,
            :path_bukti_pembayaran,
            'menunggu_verifikasi'
        )
    ");
    $stmtBayar->execute([
        ':id_transaksi'          => $idTransaksi,
        ':jenis_pembayaran'      => $jenisPembayaran,
        ':metode_pembayaran'     => $metodePembayaran,
        ':nominal_pembayaran'    => $nominalBayarAwal,
        ':path_bukti_pembayaran' => $pathBukti,
    ]);

    $pdo->commit();

    // F. Bersihkan keranjang & simpan id_transaksi terakhir di session (untuk booking/sukses.php)
    if ($isDirect) {
        unset($_SESSION['checkout_langsung'], $_SESSION['_checkout_old']);
    } else {
        unset($_SESSION['keranjang'], $_SESSION['rentang_sewa'], $_SESSION['_checkout_old']);
    }
    $_SESSION['id_transaksi_terakhir'] = $idTransaksi;

    flash_set('sukses', 'Pesanan Anda berhasil dibuat! Admin akan memverifikasi bukti pembayaran Anda.');
    redirect('booking/sukses.php');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Hapus file bukti pembayaran yang sudah terlanjur diunggah bila transaksi database gagal
    if (!empty($pathBukti)) {
        $rootProyek = dirname(__DIR__);
        $fileHapus  = $rootProyek . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $pathBukti);
        if (is_file($fileHapus)) {
            @unlink($fileHapus);
        }
    }

    $rawMsg = $e->getMessage();
    $pesanManusiawi = 'Gagal memproses pesanan karena kendala sistem. Silakan periksa kembali keranjang Anda dan coba lagi.';

    if (preg_match('/Unit barang\s+\S+\s+\((\d+)\)\s+sudah dipesan/i', $rawMsg, $m)) {
        $idBrgKonflik   = (int) $m[1];
        $namaBrgKonflik = $mapNamaBarang[$idBrgKonflik] ?? ('#' . $idBrgKonflik);
        $pesanManusiawi = 'Unit "' . $namaBrgKonflik . '" baru saja dipesan orang lain pada rentang waktu tersebut.';
    } elseif (preg_match('/Unit barang\s+\S+\s+\((\d+)\)\s+tidak dapat disewa/i', $rawMsg, $m)) {
        $idBrgNonaktif   = (int) $m[1];
        $namaBrgNonaktif = $mapNamaBarang[$idBrgNonaktif] ?? ('#' . $idBrgNonaktif);
        $pesanManusiawi  = 'Maaf, unit "' . $namaBrgNonaktif . '" sedang tidak aktif dan tidak dapat disewa.';
    }

    error_log('[SnapRent Checkout] Rollback: ' . $rawMsg);
    flash_set('error', $pesanManusiawi);
    redirect('index.php');
}
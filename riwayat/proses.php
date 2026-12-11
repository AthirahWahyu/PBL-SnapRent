<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/whatsapp.php';

// ── Helper Backend Modul Riwayat ──────────────────────────────────────────────

if (!function_exists('variasi_nomor_wa')) {
    /**
     * Normalisasi input nomor telepon/WhatsApp dan hasilkan variasi format yang mungkin tersimpan di DB
     * (mis. 0812..., 62812..., +62812...).
     *
     * @return array<int, string>
     */
    function variasi_nomor_wa(string $rawNomor): array
    {
        $bersih = preg_replace('/[\s\-().]/', '', trim($rawNomor)) ?? '';
        if ($bersih === '') {
            return [];
        }

        $kandidat   = [$bersih];
        $hanyaAngka = ltrim($bersih, '+');
        if ($hanyaAngka !== '') {
            $kandidat[] = $hanyaAngka;
        }

        $waIntl = format_nomor_whatsapp($bersih);
        if ($waIntl !== '') {
            $kandidat[] = $waIntl;
            $kandidat[] = '+' . $waIntl;
            if (str_starts_with($waIntl, '62')) {
                $kandidat[] = '0' . substr($waIntl, 2);
            }
        }

        return array_values(array_unique(array_filter($kandidat, static fn($v) => $v !== '')));
    }
}

if (!function_exists('samarkan_nama')) {
    /**
     * Samarkan nama penyewa agar privasi tetap terjaga (mis. "Budi Santoso" -> "Bu** Sa******").
     */
    function samarkan_nama(string $nama): string
    {
        $kata  = preg_split('/\s+/', trim($nama)) ?: [];
        $hasil = [];

        foreach ($kata as $bagian) {
            $panjang = mb_strlen($bagian, 'UTF-8');
            if ($panjang <= 1) {
                $hasil[] = '*';
            } elseif ($panjang === 2) {
                $hasil[] = mb_substr($bagian, 0, 1, 'UTF-8') . '*';
            } else {
                $prefix  = mb_substr($bagian, 0, 2, 'UTF-8');
                $hasil[] = $prefix . str_repeat('*', min(4, $panjang - 2));
            }
        }

        return implode(' ', $hasil) ?: 'Pelanggan';
    }
}

if (!function_exists('badge_status_transaksi')) {
    /**
     * Kembalikan label & kelas Tailwind badge untuk status transaksi.
     *
     * @return array{label: string, kelas: string}
     */
    function badge_status_transaksi(string $status): array
    {
        return match ($status) {
            'menunggu_verifikasi' => [
                'label' => 'Menunggu Verifikasi',
                'kelas' => 'bg-amber-100 text-amber-800 border-amber-200',
            ],
            'menunggu_diambil' => [
                'label' => 'Siap Diambil',
                'kelas' => 'bg-sky-100 text-sky-800 border-sky-200',
            ],
            'disewa' => [
                'label' => 'Sedang Disewa',
                'kelas' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
            ],
            'selesai' => [
                'label' => 'Selesai',
                'kelas' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            ],
            'dibatalkan' => [
                'label' => 'Dibatalkan',
                'kelas' => 'bg-rose-100 text-rose-800 border-rose-200',
            ],
            default => [
                'label' => ucwords(str_replace('_', ' ', $status)),
                'kelas' => 'bg-gray-100 text-gray-800 border-gray-200',
            ],
        };
    }
}

if (!function_exists('badge_status_pembayaran')) {
    /**
     * Kembalikan label & kelas Tailwind badge untuk status pembayaran.
     *
     * @return array{label: string, kelas: string}
     */
    function badge_status_pembayaran(string $status): array
    {
        return match ($status) {
            'menunggu_verifikasi' => [
                'label' => 'Verifikasi Bayar',
                'kelas' => 'bg-amber-50 text-amber-700 border-amber-200',
            ],
            'belum_lunas' => [
                'label' => 'Belum Lunas (DP)',
                'kelas' => 'bg-orange-50 text-orange-700 border-orange-200',
            ],
            'lunas' => [
                'label' => 'Lunas',
                'kelas' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            ],
            'ditolak' => [
                'label' => 'Pembayaran Ditolak',
                'kelas' => 'bg-rose-50 text-rose-700 border-rose-200',
            ],
            'hangus' => [
                'label' => 'Hangus',
                'kelas' => 'bg-gray-100 text-gray-600 border-gray-200',
            ],
            default => [
                'label' => ucwords(str_replace('_', ' ', $status)),
                'kelas' => 'bg-gray-50 text-gray-700 border-gray-200',
            ],
        };
    }
}

// ── Tangani Request Langsung ke proses.php (Reset & Pencarian POST) ───────────
$diaksesLangsung = (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__);

if (isset($_GET['reset']) && $_GET['reset'] === '1') {
    unset($_SESSION['_riwayat_wa']);
    redirect('riwayat/index.php');
}

if (is_post()) {
    csrf_verifikasi();

    // Rate limiting sederhana: maksimal 12 pencarian per 60 detik per sesi
    $sekarangTs = time();
    $jendela    = array_values(array_filter(
        $_SESSION['_riwayat_rate'] ?? [],
        static fn($ts) => is_int($ts) && ($sekarangTs - $ts) < 60
    ));
    if (count($jendela) >= 12) {
        flash_set('error', 'Terlalu banyak percobaan pencarian. Silakan tunggu sekitar 1 menit sebelum mencoba lagi.');
        redirect('riwayat/index.php');
    }
    $jendela[] = $sekarangTs;
    $_SESSION['_riwayat_rate'] = $jendela;

    $rawWa  = trim((string) ($_POST['no_wa'] ?? ''));
    $bersih = preg_replace('/[\s\-().]/', '', $rawWa) ?? '';

    if (!preg_match('/^\+?[0-9]{8,14}$/', $bersih)) {
        flash_set('error', 'Format Nomor WhatsApp tidak valid. Masukkan 8 sampai 14 digit angka (contoh: 081234567890).');
        redirect('riwayat/index.php');
    }

    $_SESSION['_riwayat_wa'] = $bersih;
    redirect('riwayat/index.php');
}

if ($diaksesLangsung) {
    redirect('riwayat/index.php');
}

// ── Siapkan Data untuk Frontend (riwayat/index.php) ───────────────────────────
$nomorAktif   = (string) ($_SESSION['_riwayat_wa'] ?? '');
$filterStatus = trim((string) ($_GET['status'] ?? 'semua'));
$opsiStatus   = [
    'semua'               => 'Semua',
    'menunggu_verifikasi' => 'Menunggu Verifikasi',
    'aktif'               => 'Aktif (Siap Diambil / Disewa)',
    'selesai'             => 'Selesai',
    'dibatalkan'          => 'Dibatalkan',
];
if (!array_key_exists($filterStatus, $opsiStatus)) {
    $filterStatus = 'semua';
}

$penyewa      = null;
$daftarTrx    = [];
$detailPerTrx = [];
$sudahMencari = ($nomorAktif !== '');

if ($sudahMencari) {
    $kandidatWa = variasi_nomor_wa($nomorAktif);
    if (!empty($kandidatWa)) {
        $phWa        = implode(',', array_fill(0, count($kandidatWa), '?'));
        $stmtPenyewa = $pdo->prepare("
            SELECT id_penyewa, nama_penyewa, nomor_telepon
              FROM penyewa
             WHERE nomor_telepon IN ($phWa)
             LIMIT 1
        ");
        $stmtPenyewa->execute($kandidatWa);
        $penyewa = $stmtPenyewa->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($penyewa) {
            $sqlWhereStatus = '';
            $paramsTrx      = [(int) $penyewa['id_penyewa']];

            if ($filterStatus === 'aktif') {
                $sqlWhereStatus = " AND t.status_transaksi IN ('menunggu_diambil', 'disewa')";
            } elseif ($filterStatus !== 'semua') {
                $sqlWhereStatus = ' AND t.status_transaksi = ?';
                $paramsTrx[]    = $filterStatus;
            }

            $stmtTrx = $pdo->prepare("
                SELECT t.id_transaksi,
                       t.nomor_transaksi,
                       t.tanggal_waktu_pemesanan,
                       t.tanggal_waktu_rencana_ambil,
                       t.tanggal_waktu_aktual_ambil,
                       t.tanggal_waktu_rencana_kembali,
                       t.tanggal_waktu_aktual_kembali,
                       t.status_pembayaran,
                       t.status_transaksi,
                       t.total_tagihan,
                       t.total_dibayar,
                       t.total_denda_keterlambatan,
                       t.total_biaya_kerusakan
                  FROM transaksi t
                 WHERE t.id_penyewa = ?
                 $sqlWhereStatus
                 ORDER BY t.tanggal_waktu_pemesanan DESC, t.id_transaksi DESC
            ");
            $stmtTrx->execute($paramsTrx);
            $daftarTrx = $stmtTrx->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($daftarTrx)) {
                $idsTrx     = array_map(static fn($r) => (int) $r['id_transaksi'], $daftarTrx);
                $phTrx      = implode(',', array_fill(0, count($idsTrx), '?'));
                $stmtDetail = $pdo->prepare("
                    SELECT dt.id_transaksi,
                           dt.durasi_sewa_hari,
                           dt.subtotal_sewa,
                           b.kode_barang,
                           b.nama_barang
                      FROM detail_transaksi dt
                      JOIN barang b ON b.id_barang = dt.id_barang
                     WHERE dt.id_transaksi IN ($phTrx)
                     ORDER BY b.nama_barang ASC, b.kode_barang ASC
                ");
                $stmtDetail->execute($idsTrx);
                foreach ($stmtDetail->fetchAll(PDO::FETCH_ASSOC) as $det) {
                    $detailPerTrx[(int) $det['id_transaksi']][] = $det;
                }
            }
        }
    }
}

$toko       = ambil_pengaturan_toko();
$waTokoIntl = format_nomor_whatsapp((string) ($toko['kontak'] ?? ''));

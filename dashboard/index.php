<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/whatsapp.php';
require_once __DIR__ . '/data_dashboard.php';

wajib_login();

// ── Ambil data 4 kartu statistik & counter tab ─────────────────────────────────
$total_disewa    = db_total_disewa($pdo);
$sedang_disewa   = db_sedang_disewa($pdo);
$pendapatan_hari = db_pendapatan_hari_ini($pdo);
$pelanggan_baru  = db_pelanggan_baru($pdo);
$counters_tab    = db_hitung_counter_tab_hari_ini($pdo);

// ── Filter Tab & Paginasi Rincian Hari Ini ──────────────────────────────────
$tab           = trim((string) ($_GET['tab'] ?? 'semua'));
if (!in_array($tab, ['semua', 'pesanan', 'kembali'], true)) {
    $tab = 'semua';
}

$halaman       = ambil_int('page', 'get') ?? 1;
$per_halaman   = 10;
$total_baris   = db_hitung_rincian_hari_ini($pdo, $tab);
$total_halaman = max(1, (int) ceil($total_baris / $per_halaman));
if ($halaman > $total_halaman) {
    $halaman = $total_halaman;
}
$offset           = ($halaman - 1) * $per_halaman;
$rincian_hari_ini = db_rincian_hari_ini($pdo, $per_halaman, $offset, $tab);

$judul_halaman = 'Dashboard';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<!-- Judul Halaman -->
<h1 class="text-[26px] font-extrabold text-[#111111] tracking-tight mb-6">Dashboard</h1>

<!-- ══════════════════════════════════════════════════════════════════════════
     BARIS 1: 4 KARTU STATISTIK HORIZONTAL (Sesuai Wireframe)
     ═══════════════════════════════════════════════════════════════════════ -->
<section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5 mb-7">

    <!-- 1. Total Disewa -->
    <div class="bg-white rounded-[24px] px-6 py-5 shadow-sm flex items-center justify-between">
        <div>
            <p class="text-xs font-medium text-gray-500 mb-2">Total Disewa</p>
            <div id="statTotalDisewa" class="text-3xl font-extrabold text-[#111111] leading-none">
                <?= e((string) $total_disewa) ?>
            </div>
        </div>
        <div class="w-12 h-12 rounded-full bg-[#3b82f6] text-white flex items-center justify-center flex-shrink-0 shadow-sm">
            <!-- Ikon Tumpukan Kotak / Paket -->
            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="currentColor">
                <path d="M9 3.75A1.25 1.25 0 0110.25 2.5h3.5A1.25 1.25 0 0115 3.75v4.5a1.25 1.25 0 01-1.25 1.25h-3.5A1.25 1.25 0 019 8.25v-4.5zm2.25-.25v2h1.5v-2h-1.5z"/>
                <path d="M3.5 13.75a1.25 1.25 0 011.25-1.25h4.5a1.25 1.25 0 011.25 1.25v5.5a1.25 1.25 0 01-1.25 1.25h-4.5a1.25 1.25 0 01-1.25-1.25v-5.5zm2.75-.25v2h1.5v-2h-1.5z"/>
                <path d="M13.5 13.75a1.25 1.25 0 011.25-1.25h4.5a1.25 1.25 0 011.25 1.25v5.5a1.25 1.25 0 01-1.25 1.25h-4.5a1.25 1.25 0 01-1.25-1.25v-5.5zm2.75-.25v2h1.5v-2h-1.5z"/>
            </svg>
        </div>
    </div>

    <!-- 2. Sedang Disewa -->
    <div class="bg-white rounded-[24px] px-6 py-5 shadow-sm flex items-center justify-between">
        <div>
            <p class="text-xs font-medium text-gray-500 mb-2">Sedang Disewa</p>
            <div id="statSedangDisewa" class="text-3xl font-extrabold text-[#111111] leading-none">
                <?= e((string) $sedang_disewa) ?>
            </div>
        </div>
        <div class="w-12 h-12 rounded-full bg-[#f59e0b] text-white flex items-center justify-center flex-shrink-0 shadow-sm">
            <!-- Ikon Kamera -->
            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="currentColor">
                <path d="M12 9a3.75 3.75 0 100 7.5A3.75 3.75 0 0012 9z"/>
                <path fill-rule="evenodd" d="M9.344 3.071a49.52 49.52 0 015.312 0c.967.052 1.83.585 2.332 1.39l.821 1.317c.24.383.645.643 1.11.71.386.054.77.113 1.152.177 1.432.239 2.429 1.493 2.429 2.909V18a3 3 0 01-3 3h-15a3 3 0 01-3-3V9.574c0-1.416.997-2.67 2.429-2.909.382-.064.766-.123 1.151-.178a1.56 1.56 0 001.11-.71l.822-1.315a2.942 2.942 0 012.332-1.39zM6.75 12.75a5.25 5.25 0 1110.5 0 5.25 5.25 0 01-10.5 0z" clip-rule="evenodd"/>
            </svg>
        </div>
    </div>

    <!-- 3. Pendapatan Hari Ini -->
    <div class="bg-white rounded-[24px] px-6 py-5 shadow-sm flex items-center justify-between">
        <div class="min-w-0 pr-2">
            <p class="text-xs font-medium text-gray-500 mb-2">Pendapatan Hari Ini</p>
            <div id="statPendapatanHari" class="text-2xl font-extrabold text-[#111111] leading-none truncate">
                <?= e(format_rupiah($pendapatan_hari)) ?>
            </div>
        </div>
        <div class="w-12 h-12 rounded-full bg-[#10b981] text-white flex items-center justify-center flex-shrink-0 shadow-sm">
            <!-- Ikon Dompet -->
            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="currentColor">
                <path d="M4.5 3.75a3 3 0 00-3 3v.75h21v-.75a3 3 0 00-3-3h-15z"/>
                <path fill-rule="evenodd" d="M22.5 9.75h-21v7.5a3 3 0 003 3h15a3 3 0 003-3v-7.5zm-6 3.75a1.5 1.5 0 110 3 1.5 1.5 0 010-3z" clip-rule="evenodd"/>
            </svg>
        </div>
    </div>

    <!-- 4. Pelanggan Baru -->
    <div class="bg-white rounded-[24px] px-6 py-5 shadow-sm flex items-center justify-between">
        <div>
            <p class="text-xs font-medium text-gray-500 mb-2">Pelanggan Baru</p>
            <div id="statPelangganBaru" class="text-3xl font-extrabold text-[#111111] leading-none">
                <?= e((string) $pelanggan_baru) ?>
            </div>
        </div>
        <div class="w-12 h-12 rounded-full bg-[#8b5cf6] text-white flex items-center justify-center flex-shrink-0 shadow-sm">
            <!-- Ikon Tambah Pengguna -->
            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="currentColor">
                <path d="M6.25 6.375a4.125 4.125 0 118.25 0 4.125 4.125 0 01-8.25 0zM3.25 19.125a7.125 7.125 0 0114.25 0v.003l-.001.119a.75.75 0 01-.363.63 13.067 13.067 0 01-6.761 1.873c-2.472 0-4.786-.684-6.76-1.873a.75.75 0 01-.364-.63l-.001-.122zM19.75 7.5a.75.75 0 00-1.5 0v2.25H16a.75.75 0 000 1.5h2.25v2.25a.75.75 0 001.5 0v-2.25H22a.75.75 0 000-1.5h-2.25V7.5z"/>
            </svg>
        </div>
    </div>

</section>

<!-- ══════════════════════════════════════════════════════════════════════════
     BARIS 2: RINCIAN HARI INI (Sesuai Wireframe)
     ═══════════════════════════════════════════════════════════════════════ -->
<section class="bg-white rounded-[24px] p-6 md:p-8 shadow-sm mb-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-5">
        <div>
            <h2 class="text-lg font-bold text-[#111111]">Aktivitas &amp; Rincian Hari Ini</h2>
            <p class="text-xs text-gray-500 mt-0.5">Pantau pesanan yang masuk serta jadwal unit yang wajib kembali hari ini.</p>
        </div>

        <!-- Filter Tab Pill Cepat -->
        <div class="flex items-center gap-1.5 bg-gray-100 p-1 rounded-full text-xs font-semibold self-start sm:self-auto select-none">
            <a href="<?= e(base_url('dashboard/index.php?tab=semua')) ?>"
               class="px-3.5 py-1.5 rounded-full transition-all flex items-center gap-1.5 <?= $tab === 'semua' ? 'bg-black text-white shadow-sm' : 'text-gray-600 hover:text-black' ?>">
                <span>Semua</span>
                <span id="badgeTabSemua" class="text-[10px] px-1.5 py-0.2 rounded-full <?= $tab === 'semua' ? 'bg-white/20 text-white' : 'bg-gray-200 text-gray-700' ?>">
                    <?= $counters_tab['semua'] ?>
                </span>
            </a>
            <a href="<?= e(base_url('dashboard/index.php?tab=pesanan')) ?>"
               class="px-3.5 py-1.5 rounded-full transition-all flex items-center gap-1.5 <?= $tab === 'pesanan' ? 'bg-emerald-600 text-white shadow-sm' : 'text-gray-600 hover:text-emerald-600' ?>">
                <span>📥 Pesanan Masuk</span>
                <span id="badgeTabPesanan" class="text-[10px] px-1.5 py-0.2 rounded-full <?= $tab === 'pesanan' ? 'bg-white/20 text-white' : ($counters_tab['pesanan'] > 0 ? 'bg-emerald-100 text-emerald-700 font-bold' : 'bg-gray-200 text-gray-700') ?>">
                    <?= $counters_tab['pesanan'] ?>
                </span>
            </a>
            <a href="<?= e(base_url('dashboard/index.php?tab=kembali')) ?>"
               class="px-3.5 py-1.5 rounded-full transition-all flex items-center gap-1.5 <?= $tab === 'kembali' ? 'bg-rose-600 text-white shadow-sm' : 'text-gray-600 hover:text-rose-600' ?>">
                <span>⏰ Pengembalian</span>
                <span id="badgeTabKembali" class="text-[10px] px-1.5 py-0.2 rounded-full <?= $tab === 'kembali' ? 'bg-white/20 text-white' : ($counters_tab['kembali'] > 0 ? 'bg-rose-100 text-rose-700 font-bold' : 'bg-gray-200 text-gray-700') ?>">
                    <?= $counters_tab['kembali'] ?>
                </span>
            </a>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
            <thead>
                <tr class="bg-black text-white text-[11px] font-bold">
                    <th class="py-3 px-3 rounded-l-xl w-10 text-center">NO</th>
                    <th class="py-3 px-3 w-24">Order ID</th>
                    <th class="py-3 px-3">Item Barang</th>
                    <th class="py-3 px-3">Pelanggan</th>
                    <th class="py-3 px-3 w-32">Jadwal Sewa</th>
                    <th class="py-3 px-3 w-28 text-center">Status</th>
                    <th class="py-3 px-3 rounded-r-xl text-right">Tindakan</th>
                </tr>
            </thead>
            <tbody id="tbodyRincianHariIni" class="text-xs text-gray-800">
                <?php if (empty($rincian_hari_ini)): ?>
                    <tr>
                        <td colspan="7" class="py-16 text-center">
                            <div class="flex flex-col items-center justify-center">
                                <!-- Ikon Tray / Inbox Kosong -->
                                <svg class="w-8 h-8 text-gray-400 mb-2.5" viewBox="0 0 24 24" fill="currentColor">
                                    <path fill-rule="evenodd" d="M5.478 5.559A1.5 1.5 0 016.912 4.5H9A.75.75 0 009 3H6.912a3 3 0 00-2.868 2.118l-2.411 7.838a3 3 0 00-.133.882V18a3 3 0 003 3h15a3 3 0 003-3v-4.162c0-.299-.045-.596-.133-.882l-2.412-7.838A3 3 0 0017.088 3H15a.75.75 0 000 1.5h2.088a1.5 1.5 0 011.434 1.059l2.213 7.191H17.89a3 3 0 00-2.684 1.658l-.256.513a1.5 1.5 0 01-1.342.829h-3.218a1.5 1.5 0 01-1.342-.83l-.256-.512a3 3 0 00-2.684-1.658H3.265l2.213-7.191z" clip-rule="evenodd"/>
                                </svg>
                                <p class="text-xs text-gray-400">
                                    <?= $tab === 'kembali' ? 'Tidak ada unit yang perlu dikembalikan hari ini.' : 'Belum ada data untuk kategori ini hari ini.' ?>
                                </p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rincian_hari_ini as $idx => $r):
                        $idTrans   = (int) $r['id_transaksi'];
                        $kodeTrans = sprintf('#SR-%04d', $idTrans);
                        $st        = (string) $r['status_transaksi'];
                        $level     = (string) ($r['level_reminder'] ?? '');
                        $mendekati = !empty($r['mendekati_batas']);
                        $isKembali = !empty($r['is_wajib_kembali']);

                        $kelasBaris = match (true) {
                            $level === 'merah' || $mendekati || $isKembali => 'bg-rose-100/70 border-l-4 border-l-rose-500 border-b border-rose-200 hover:bg-rose-100',
                            $st === 'menunggu_verifikasi'                 => 'bg-emerald-100/80 border-l-4 border-l-emerald-500 border-b border-emerald-200 hover:bg-emerald-100',
                            default                                       => 'border-b border-gray-100 hover:bg-gray-50/80',
                        };

                        $kelasBadge = match ($st) {
                            'menunggu_verifikasi' => 'badge-menunggu',
                            'menunggu_diambil'    => 'badge-disetujui',
                            'disewa'              => 'badge-disewa',
                            'selesai'             => 'badge-selesai',
                            'dibatalkan'          => 'badge-dibatalkan',
                            default               => 'badge-normal',
                        };

                        $linkWaReminder = boleh_kirim_reminder_wa($r)
                            ? buat_link_wa_reminder_kembali($r)
                            : '';
                    ?>
                        <tr class="<?= $kelasBaris ?> transition-colors">
                            <td class="py-3 px-3 text-center font-semibold text-gray-500">
                                <?= $offset + $idx + 1 ?>
                            </td>
                            <td class="py-3 px-3 font-mono font-bold text-[#111111] whitespace-nowrap">
                                <?= e($kodeTrans) ?>
                            </td>
                            <td class="py-3 px-3 max-w-[200px] truncate font-medium text-gray-900" title="<?= e($r['daftar_barang']) ?>">
                                <?= e($r['daftar_barang']) ?>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <div class="font-semibold text-gray-900 leading-tight"><?= e($r['nama_penyewa']) ?></div>
                                <div class="text-[11px] text-gray-400"><?= e($r['nomor_telepon']) ?></div>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap text-gray-700">
                                <div class="text-[11px]">Mulai: <span class="font-medium text-gray-900"><?= e(format_tanggal($r['tanggal_waktu_rencana_ambil'])) ?></span></div>
                                <div class="text-[11px]">Selesai: <span class="font-medium text-gray-900"><?= e(format_tanggal($r['tanggal_waktu_rencana_kembali'])) ?></span></div>
                                <?php if ($level === 'merah'): ?>
                                    <span class="inline-block mt-0.5 px-1.5 py-0.2 rounded text-[10px] font-bold bg-rose-100 text-rose-700">Terlambat!</span>
                                <?php elseif ($mendekati): ?>
                                    <span class="inline-block mt-0.5 px-1.5 py-0.2 rounded text-[10px] font-bold bg-amber-100 text-amber-700">Segera Kembali</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                <span class="badge <?= $kelasBadge ?> text-[10px] py-0.5 px-2">
                                    <?= e(ucfirst(str_replace('_', ' ', $st))) ?>
                                </span>
                            </td>
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <?php if (!empty($linkWaReminder)): ?>
                                        <a href="<?= e($linkWaReminder) ?>"
                                           target="_blank"
                                           rel="noopener noreferrer"
                                           class="inline-flex items-center gap-1 bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-semibold py-1 px-2.5 rounded-full transition-colors"
                                           title="Kirim Pesan Pengingat Pengembalian via WhatsApp">
                                            <svg class="w-3.5 h-3.5 fill-current" viewBox="0 0 24 24">
                                                <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766 0-3.18-2.587-5.771-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.007c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.86.174.086.275.072.376-.043.101-.116.433-.506.549-.68.116-.173.231-.145.39-.086s1.011.477 1.184.564.289.13.332.202c.043.073.043.419-.101.824z"/>
                                                <path fill-rule="evenodd" d="M12 2C6.477 2 2 6.484 2 12.017c0 1.93.547 3.731 1.494 5.263L2 22l4.871-1.45a9.98 9.98 0 005.129 1.467c5.523 0 10-4.484 10-10.017C22 6.484 17.523 2 12 2zm0 18.2c-1.637 0-3.155-.494-4.422-1.341l-.317-.213-2.89.859.773-2.825-.231-.334A8.17 8.17 0 013.8 12.017C3.8 7.486 7.478 3.8 12 3.8c4.521 0 8.2 3.686 8.2 8.217 0 4.53-3.679 8.183-8.2 8.183z" clip-rule="evenodd"/>
                                            </svg>
                                            <span>Ingatkan WA</span>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (db_boleh_tombol_kembali($r)): ?>
                                        <a href="<?= e(base_url('pengembalian/kembali.php?id=' . $idTrans . '&ref=dashboard')) ?>"
                                           class="btn-utama text-[11px] py-1 px-3">
                                            Kembali
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?= e(base_url('transaksi/detail.php?id=' . $idTrans . '&ref=dashboard')) ?>"
                                       class="btn-sekunder text-[11px] py-1 px-3">
                                        Detail
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Paginasi Bawah (Hanya tampil jika data lebih dari 1 halaman / > 10 baris) -->
    <?php if ($total_halaman > 1): ?>
        <?php
        $paramTab = ($tab !== 'semua') ? '&tab=' . urlencode($tab) : '';
        $awal  = max(1, $halaman - 2);
        $akhir = min($total_halaman, $halaman + 2);
        ?>
        <div class="flex flex-wrap items-center justify-between gap-3 mt-6 pt-4 border-t border-gray-100 text-xs">
            <div class="text-gray-500">
                Halaman <strong><?= e((string) $halaman) ?></strong> dari <strong><?= e((string) $total_halaman) ?></strong>
                (Total <?= e((string) $total_baris) ?> data)
            </div>

            <div class="flex flex-wrap items-center gap-1">
                <?php if ($halaman > 1): ?>
                    <a href="<?= e(base_url('dashboard/index.php?page=' . ($halaman - 1) . $paramTab)) ?>"
                       class="px-3 py-1.5 rounded-full border border-gray-300 text-gray-700 hover:bg-[#111111] hover:text-white hover:border-[#111111] transition-colors">
                        &larr; Sebelumnya
                    </a>
                <?php endif; ?>

                <?php for ($p = $awal; $p <= $akhir; $p++): ?>
                    <a href="<?= e(base_url('dashboard/index.php?page=' . $p . $paramTab)) ?>"
                       class="w-8 h-8 rounded-full flex items-center justify-center font-semibold transition-colors
                              <?= $p === $halaman ? 'bg-[#111111] text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' ?>">
                        <?= e((string) $p) ?>
                    </a>
                <?php endfor; ?>

                <?php if ($halaman < $total_halaman): ?>
                    <a href="<?= e(base_url('dashboard/index.php?page=' . ($halaman + 1) . $paramTab)) ?>"
                       class="px-3 py-1.5 rounded-full border border-gray-300 text-gray-700 hover:bg-[#111111] hover:text-white hover:border-[#111111] transition-colors">
                        Berikutnya &rarr;
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

</section>

<!-- ══════════════════════════════════════════════════════════════════════════
     AUTO-REFRESH FETCH 60 DETIK
     ═══════════════════════════════════════════════════════════════════════ -->
<script>
    window.URL_DATA_DASHBOARD = <?= json_encode(base_url('dashboard/data_dashboard.php')) ?>;
    window.TAB_AKTIF_DASHBOARD = <?= json_encode($tab) ?>;
</script>
<script src="<?= e(base_url('assets/js/dashboard.js')) ?>" defer></script>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

<?php
require_once __DIR__ . '/proses.php';

$judul_halaman = 'Riwayat Sewa';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="wadah-pelanggan max-w-4xl space-y-8">

    <!-- Header Halaman -->
    <div class="text-center max-w-2xl mx-auto space-y-3 pt-2">
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-100 text-slate-800 text-[11px] font-bold uppercase tracking-wider">
            Lacak &amp; Riwayat Pesanan
        </span>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#111111] tracking-tight m-0">
            Cek Riwayat Pemesanan
        </h1>
        <p class="text-xs sm:text-sm text-gray-600 m-0 leading-relaxed">
            Masukkan nomor WhatsApp yang Anda gunakan saat checkout untuk melihat status verifikasi dan riwayat penyewaan Anda.
        </p>
    </div>

    <!-- Form Pencarian Nomor WhatsApp -->
    <section class="bg-white border border-gray-200 rounded-2xl p-5 sm:p-6 shadow-sm">
        <form method="POST" action="<?= e(base_url('riwayat/proses.php')) ?>" class="space-y-4">
            <?= csrf_field() ?>
            <div class="flex flex-col sm:flex-row gap-3">
                <div class="flex-1">
                    <label for="inputNoWa" class="block text-xs font-semibold text-gray-700 mb-1.5">
                        Nomor WhatsApp
                    </label>
                    <input type="tel"
                           id="inputNoWa"
                           name="no_wa"
                           value="<?= e($nomorAktif) ?>"
                           placeholder="Contoh: 081234567890"
                           required
                           autocomplete="tel"
                           class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 focus:border-[#111111] focus:outline-none focus:ring-1 focus:ring-[#111111]">
                </div>
                <div class="flex items-end gap-2">
                    <button type="submit"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-[#111111] px-5 py-2.5 text-sm font-semibold text-white hover:bg-gray-800 transition-colors cursor-pointer">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <span>Cari Riwayat</span>
                    </button>
                    <?php if ($sudahMencari): ?>
                        <a href="<?= e(base_url('riwayat/proses.php?reset=1')) ?>"
                           class="inline-flex items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 transition-colors">
                            Reset
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <p class="text-[11px] text-gray-500 m-0">
                Mendukung format awalan <code class="font-mono">08...</code> maupun <code class="font-mono">628...</code>. Demi privasi, nama penyewa disamarkan dan dokumen jaminan tidak ditampilkan.
            </p>
        </form>
    </section>

    <?php if ($sudahMencari): ?>
        <?php if (!$penyewa): ?>
            <!-- Nomor Tidak Ditemukan -->
            <div class="bg-gray-50 border border-gray-200 rounded-2xl p-8 text-center space-y-2">
                <p class="text-base font-semibold text-gray-900 m-0">Riwayat pemesanan tidak ditemukan</p>
                <p class="text-xs sm:text-sm text-gray-600 m-0">
                    Belum ada transaksi yang tercatat dengan nomor WhatsApp <span class="font-mono font-semibold"><?= e($nomorAktif) ?></span>.
                </p>
            </div>
        <?php else: ?>
            <!-- Ringkasan Pemilik & Filter Status -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-gray-50 border border-gray-200 rounded-xl px-4 py-3">
                <div class="text-xs sm:text-sm text-gray-700">
                    Menampilkan riwayat untuk <span class="font-semibold text-gray-900"><?= e(samarkan_nama((string) $penyewa['nama_penyewa'])) ?></span>
                    (<span class="font-mono text-gray-600"><?= e((string) $penyewa['nomor_telepon']) ?></span>)
                </div>
                <div class="text-xs font-semibold text-gray-700">
                    Total ditemukan: <?= count($daftarTrx) ?> transaksi
                </div>
            </div>

            <!-- Tabs Filter Status -->
            <div class="flex flex-wrap gap-2" role="navigation" aria-label="Filter status transaksi">
                <?php foreach ($opsiStatus as $kode => $label):
                    $aktifTab = ($filterStatus === $kode);
                ?>
                    <a href="<?= e(base_url('riwayat/index.php?status=' . urlencode($kode))) ?>"
                       class="px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors <?= $aktifTab
                           ? 'bg-[#111111] text-white border-[#111111]'
                           : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50' ?>">
                        <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if (empty($daftarTrx)): ?>
                <div class="bg-white border border-gray-200 rounded-2xl p-8 text-center space-y-2">
                    <p class="text-sm font-semibold text-gray-900 m-0">Tidak ada transaksi pada filter ini</p>
                    <p class="text-xs text-gray-600 m-0">Coba pilih filter "Semua" untuk melihat seluruh riwayat pesanan Anda.</p>
                </div>
            <?php else: ?>
                <!-- Daftar Kartu Transaksi -->
                <div class="space-y-4">
                    <?php foreach ($daftarTrx as $trx):
                        $idTrx       = (int) $trx['id_transaksi'];
                        $items       = $detailPerTrx[$idTrx] ?? [];
                        $badgeTrx    = badge_status_transaksi((string) $trx['status_transaksi']);
                        $badgeBayar  = badge_status_pembayaran((string) $trx['status_pembayaran']);
                        $totalTagih  = (float) $trx['total_tagihan'];
                        $sudahBayar  = (float) $trx['total_dibayar'];
                        $sisaTagih   = max(0.0, $totalTagih - $sudahBayar);
                        $denda       = (float) $trx['total_denda_keterlambatan'];
                        $kerusakan   = (float) $trx['total_biaya_kerusakan'];
                        $pesanWa     = rawurlencode("Halo admin SnapRent, saya ingin menanyakan status pesanan *{$trx['nomor_transaksi']}*.");
                    ?>
                        <article class="bg-white border border-gray-200 rounded-2xl p-5 shadow-sm space-y-4">
                            <!-- Baris Atas: Nomor Order & Badge Status -->
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-gray-100">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-mono text-sm sm:text-base font-bold text-[#111111]">
                                        #<?= e((string) $trx['nomor_transaksi']) ?>
                                    </span>
                                    <span class="text-[11px] text-gray-500">
                                        Dipesan <?= e(format_tanggal((string) $trx['tanggal_waktu_pemesanan'])) ?>
                                    </span>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border <?= e($badgeBayar['kelas']) ?>">
                                        <?= e($badgeBayar['label']) ?>
                                    </span>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border <?= e($badgeTrx['kelas']) ?>">
                                        <?= e($badgeTrx['label']) ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Jadwal Sewa & Daftar Alat -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs sm:text-sm">
                                <div class="space-y-1.5">
                                    <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Jadwal Sewa</div>
                                    <div class="text-gray-800">
                                        <span class="text-gray-500">Rencana Ambil:</span>
                                        <span class="font-medium"><?= e(format_tanggal((string) $trx['tanggal_waktu_rencana_ambil'])) ?></span>
                                    </div>
                                    <?php if (!empty($trx['tanggal_waktu_aktual_ambil'])): ?>
                                        <div class="text-gray-800">
                                            <span class="text-gray-500">Aktual Ambil:</span>
                                            <span class="font-medium"><?= e(format_tanggal((string) $trx['tanggal_waktu_aktual_ambil'])) ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="text-gray-800">
                                        <span class="text-gray-500">Rencana Kembali:</span>
                                        <span class="font-medium"><?= e(format_tanggal((string) $trx['tanggal_waktu_rencana_kembali'])) ?></span>
                                    </div>
                                    <?php if (!empty($trx['tanggal_waktu_aktual_kembali'])): ?>
                                        <div class="text-gray-800">
                                            <span class="text-gray-500">Dikembalikan:</span>
                                            <span class="font-medium text-emerald-700"><?= e(format_tanggal((string) $trx['tanggal_waktu_aktual_kembali'])) ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="space-y-1.5">
                                    <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Peralatan Disewa</div>
                                    <?php if (empty($items)): ?>
                                        <p class="text-gray-500 text-xs m-0">-</p>
                                    <?php else: ?>
                                        <ul class="space-y-1 m-0 pl-0 list-none">
                                            <?php foreach ($items as $itm): ?>
                                                <li class="flex items-center justify-between gap-2 text-xs sm:text-sm text-gray-800">
                                                    <span>
                                                        <?= e((string) $itm['nama_barang']) ?>
                                                        <span class="font-mono text-[11px] text-gray-500">[<?= e((string) $itm['kode_barang']) ?>]</span>
                                                        <span class="text-[11px] text-gray-500">(<?= (int) ($itm['durasi_sewa_hari'] ?? 1) ?>h)</span>
                                                    </span>
                                                    <span class="font-medium text-gray-600 whitespace-nowrap"><?= e(format_rupiah($itm['subtotal_sewa'])) ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Ringkasan Pembayaran & Aksi -->
                            <div class="pt-3 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs">
                                    <div>
                                        <span class="text-gray-500">Total Tagihan:</span>
                                        <span class="font-bold text-[#111111]"><?= e(format_rupiah($totalTagih)) ?></span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500">Sudah Dibayar:</span>
                                        <span class="font-semibold text-emerald-700"><?= e(format_rupiah($sudahBayar)) ?></span>
                                    </div>
                                    <?php if ($sisaTagih > 0 && $trx['status_transaksi'] !== 'dibatalkan'): ?>
                                        <div>
                                            <span class="text-gray-500">Sisa Tagihan:</span>
                                            <span class="font-bold text-orange-600"><?= e(format_rupiah($sisaTagih)) ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($denda > 0): ?>
                                        <div>
                                            <span class="text-gray-500">Denda:</span>
                                            <span class="font-semibold text-rose-600"><?= e(format_rupiah($denda)) ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($kerusakan > 0): ?>
                                        <div>
                                            <span class="text-gray-500">Biaya Kerusakan:</span>
                                            <span class="font-semibold text-rose-600"><?= e(format_rupiah($kerusakan)) ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <?php if ($waTokoIntl !== ''): ?>
                                    <a href="https://wa.me/<?= e($waTokoIntl) ?>?text=<?= $pesanWa ?>"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-800 hover:bg-gray-50 transition-colors self-start sm:self-auto">
                                        <span>Tanya Admin (WA)</span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

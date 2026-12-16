<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/koneksi.php';

// 1. Pastikan hanya dapat diakses bila id_transaksi_terakhir ada di session
$idTransaksi = isset($_SESSION['id_transaksi_terakhir']) ? (int) $_SESSION['id_transaksi_terakhir'] : 0;
if ($idTransaksi <= 0) {
    flash_set('error', 'Tidak ada riwayat pesanan yang baru selesai diproses. Silakan pilih peralatan terlebih dahulu.');
    redirect('index.php');
}

// 2. Ambil data transaksi, penyewa, & pembayaran awal langsung dari database
$stmtTrx = $pdo->prepare('
    SELECT
        t.id_transaksi,
        t.nomor_transaksi,
        t.tanggal_waktu_rencana_ambil,
        t.tanggal_waktu_rencana_kembali,
        t.total_tagihan,
        t.total_dibayar,
        t.status_pembayaran,
        t.status_transaksi,
        t.tanggal_waktu_pemesanan,
        fn_hitung_durasi_hari(t.tanggal_waktu_rencana_ambil, t.tanggal_waktu_rencana_kembali) AS durasi_hari,
        p.nama_penyewa,
        p.nomor_telepon,
        pb.jenis_pembayaran,
        pb.metode_pembayaran,
        pb.nominal_pembayaran,
        pb.path_bukti_pembayaran
    FROM transaksi t
    JOIN penyewa p ON p.id_penyewa = t.id_penyewa
    LEFT JOIN LATERAL (
        SELECT jenis_pembayaran, metode_pembayaran, nominal_pembayaran, path_bukti_pembayaran
        FROM pembayaran
        WHERE id_transaksi = t.id_transaksi
        ORDER BY id_pembayaran ASC
        LIMIT 1
    ) pb ON TRUE
    WHERE t.id_transaksi = :id
    LIMIT 1
');
$stmtTrx->execute([':id' => $idTransaksi]);
$trx = $stmtTrx->fetch(PDO::FETCH_ASSOC);

if (!$trx) {
    unset($_SESSION['id_transaksi_terakhir']);
    flash_set('error', 'Data pesanan tidak ditemukan.');
    redirect('index.php');
}

// 3. Ambil rincian unit barang dari detail_transaksi (harga_sewa_per_hari & subtotal_sewa hasil hitungan trigger DB)
$stmtDetail = $pdo->prepare('
    SELECT
        dt.id_barang,
        dt.harga_sewa_per_hari,
        dt.durasi_sewa_hari,
        dt.subtotal_sewa,
        b.kode_barang,
        b.nama_barang,
        b.path_foto_barang,
        k.nama_kategori
    FROM detail_transaksi dt
    JOIN barang b ON b.id_barang = dt.id_barang
    JOIN kategori k ON k.id_kategori = b.id_kategori
    WHERE dt.id_transaksi = :id
    ORDER BY dt.id_barang ASC
');
$stmtDetail->execute([':id' => $idTransaksi]);
$daftarItem = $stmtDetail->fetchAll(PDO::FETCH_ASSOC);

// Format kode pesanan & tanggal
$kodePesananSnp = sprintf('SNP-%06d', (int) $trx['id_transaksi']);
$nomorTrxResmi  = (string) ($trx['nomor_transaksi'] ?? '');
$durasiHari     = max(1, (int) ($trx['durasi_hari'] ?? 1));
$totalTagihan   = (float) ($trx['total_tagihan'] ?? 0);
$nominalAwal    = (float) ($trx['nominal_pembayaran'] ?? $totalTagihan);
$sisaPelunasan  = max(0.0, $totalTagihan - $nominalAwal);

$tzJakarta = new DateTimeZone('Asia/Jakarta');
$dtMulai   = new DateTimeImmutable((string) $trx['tanggal_waktu_rencana_ambil'], $tzJakarta);
$dtKembali = new DateTimeImmutable((string) $trx['tanggal_waktu_rencana_kembali'], $tzJakarta);
$dtDibuat  = new DateTimeImmutable((string) $trx['tanggal_waktu_pemesanan'], $tzJakarta);

$namaBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];
$labelTglAmbil   = (int) $dtMulai->format('d') . ' ' . ($namaBulan[(int) $dtMulai->format('n')] ?? '') . ' ' . $dtMulai->format('Y');
$labelTglKembali = (int) $dtKembali->format('d') . ' ' . ($namaBulan[(int) $dtKembali->format('n')] ?? '') . ' ' . $dtKembali->format('Y');
$labelWaktuBuat  = (int) $dtDibuat->format('d') . ' ' . ($namaBulan[(int) $dtDibuat->format('n')] ?? '') . ' ' . $dtDibuat->format('Y') . ', ' . $dtDibuat->format('H:i') . ' WIB';

$mapLabelMetode = [
    'transfer' => 'Transfer Bank (BRI)',
    'qris'     => 'QRIS (Transfer QR)',
    'tunai'    => 'Tunai (Cash)',
];
$metodeBayar = (string) ($trx['metode_pembayaran'] ?? 'transfer');
$labelMetode = $mapLabelMetode[$metodeBayar] ?? ucfirst($metodeBayar);

$isDp50     = (($trx['jenis_pembayaran'] ?? '') === 'dp_50');
$labelSkema = $isDp50
    ? 'DP 50% (Pelunasan Saat Ambil Alat)'
    : 'Bayar Lunas (100%)';

$totalUnit = count($daftarItem);

$judul_halaman = 'Pesanan Berhasil #' . $kodePesananSnp;
require_once __DIR__ . '/../includes/header.php';
?>

<section class="py-8 md:py-12 nota-cetak-section">
    <div class="wadah-pelanggan max-w-3xl mx-auto nota-cetak-wadah">

        <!-- Kartu Utama Bukti Pemesanan -->
        <div id="kartuBuktiPesanan" class="checkout-section-card nota-cetak-kartu overflow-hidden">

            <!-- Banner Atas Sukses -->
            <div class="bg-emerald-50/70 border-b border-emerald-200/80 px-6 py-7 text-center nota-cetak-banner">
                <div class="w-16 h-16 rounded-full bg-emerald-600 text-white flex items-center justify-center mx-auto mb-4 shadow-md nota-cetak-ikon">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/>
                    </svg>
                </div>
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold uppercase tracking-wider mb-2">
                    Menunggu Verifikasi Admin
                </span>
                <h1 class="text-xl md:text-2xl font-bold text-slate-900 tracking-tight nota-cetak-judul">
                    Pesanan Penyewaan Berhasil Dibuat!
                </h1>
                <p class="text-xs md:text-sm text-slate-600 mt-1.5 max-w-lg mx-auto nota-cetak-subjudul">
                    Terima kasih, <strong><?= e($trx['nama_penyewa']) ?></strong>. Simpan atau cetak bukti pesanan ini dan tunjukkan kepada Admin saat pengambilan unit di toko.
                </p>

                <!-- Kotak Kode Pesanan -->
                <div class="mt-5 inline-flex flex-col sm:flex-row items-center gap-3 sm:gap-5 px-5 py-3.5 rounded-2xl bg-white border-2 border-dashed border-emerald-300 shadow-sm nota-cetak-kode">
                    <div class="text-center sm:text-left">
                        <span class="block text-[10px] font-bold uppercase tracking-widest text-slate-400">Kode Pesanan</span>
                        <span class="text-xl md:text-2xl font-extrabold text-slate-900 tracking-wider font-mono">
                            <?= e($kodePesananSnp) ?>
                        </span>
                    </div>
                    <?php if ($nomorTrxResmi !== ''): ?>
                        <div class="hidden sm:block w-px h-8 bg-slate-200"></div>
                        <div class="text-center sm:text-left">
                            <span class="block text-[10px] font-bold uppercase tracking-widest text-slate-400">No. Resi Sistem</span>
                            <span class="text-sm font-bold text-slate-700 font-mono">#<?= e($nomorTrxResmi) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Isi Detail Pesanan -->
            <div class="p-6 md:p-8 space-y-6 nota-cetak-body">

                <!-- 1. Informasi Penyewa & Jadwal -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200/80 text-xs nota-cetak-info">
                    <div class="space-y-2.5">
                        <div>
                            <span class="text-[11px] text-slate-400 block">Nama Penyewa</span>
                            <span class="font-bold text-slate-800 text-sm"><?= e($trx['nama_penyewa']) ?></span>
                        </div>
                        <div>
                            <span class="text-[11px] text-slate-400 block">Nomor WhatsApp / Telepon</span>
                            <span class="font-semibold text-slate-700 font-mono"><?= e($trx['nomor_telepon']) ?></span>
                        </div>
                        <div>
                            <span class="text-[11px] text-slate-400 block">Waktu Pemesanan</span>
                            <span class="font-medium text-slate-600"><?= e($labelWaktuBuat) ?></span>
                        </div>
                    </div>

                    <div class="space-y-2.5">
                        <div>
                            <span class="text-[11px] text-slate-400 block">Tanggal Ambil (Hari-H) & Durasi</span>
                            <span class="font-bold text-slate-800">
                                <?= e($labelTglAmbil) ?>
                                <span class="inline-block ml-1 px-2 py-0.5 rounded bg-slate-200/80 text-slate-800 text-[11px]">
                                    <?= (int) $durasiHari ?> Hari
                                </span>
                            </span>
                            <span class="block text-[11px] text-slate-500 mt-0.5">
                                Estimasi kembali: <?= e($labelTglKembali) ?> (jam mulai dihitung saat serah terima alat)
                            </span>
                        </div>
                        <div>
                            <span class="text-[11px] text-slate-400 block">Metode & Skema Pembayaran</span>
                            <span class="font-semibold text-slate-800"><?= e($labelMetode) ?></span>
                            <span class="block text-[11px] text-slate-500"><?= e($labelSkema) ?></span>
                            <?php if (!empty($trx['path_bukti_pembayaran'])): ?>
                                <button type="button" onclick="bukaModalBukti('<?= e(base_url($trx['path_bukti_pembayaran'])) ?>')" class="inline-flex items-center gap-1 text-[11px] font-semibold text-blue-600 hover:underline mt-1.5 no-print bg-transparent border-0 p-0 cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    Lihat Bukti Pembayaran yang Diunggah
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- 2. Rincian Peralatan yang Disewa (Dari Database) -->
                <div class="nota-cetak-peralatan">
                    <div class="flex items-center justify-between mb-3 nota-cetak-peralatan-head">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">
                            Rincian Peralatan Disewa
                        </h2>
                        <span class="text-xs font-semibold text-slate-500">
                            <?= (int) $totalUnit ?> Unit Fisik
                        </span>
                    </div>

                    <div class="border border-slate-200 rounded-xl divide-y divide-slate-100 overflow-hidden">
                        <?php foreach ($daftarItem as $item): ?>
                            <div class="p-3.5 flex items-center justify-between gap-3 bg-white nota-cetak-item">
                                <div class="min-w-0 flex-1">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">
                                        <?= e($item['nama_kategori']) ?> &bull; <span class="font-mono"><?= e($item['kode_barang']) ?></span>
                                    </span>
                                    <h3 class="text-xs sm:text-sm font-bold text-slate-800 truncate">
                                        <?= e($item['nama_barang']) ?>
                                    </h3>
                                    <p class="text-[11px] text-slate-500 mt-0.5">
                                        <?= e(format_rupiah((float) $item['harga_sewa_per_hari'])) ?> / hari
                                        &times; <?= (int) ($item['durasi_sewa_hari'] ?? $durasiHari) ?> hari
                                    </p>
                                </div>
                                <div class="text-right shrink-0">
                                    <span class="text-xs sm:text-sm font-bold text-slate-900">
                                        <?= e(format_rupiah((float) $item['subtotal_sewa'])) ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 3. Ringkasan Total Biaya (Langsung dari Tabel transaksi) -->
                <div class="p-4 rounded-xl bg-slate-900 text-white space-y-2 nota-cetak-total">
                    <div class="flex items-center justify-between text-xs text-slate-300">
                        <span>Total Tagihan Sewa (<?= (int) $durasiHari ?> Hari)</span>
                        <span class="font-bold text-base text-white"><?= e(format_rupiah($totalTagihan)) ?></span>
                    </div>

                    <?php if ($isDp50): ?>
                        <div class="pt-2 border-t border-slate-700/80 flex items-center justify-between text-xs">
                            <span class="text-amber-300 font-semibold">Nominal Bayar Awal (DP 50%)</span>
                            <span class="font-bold text-amber-300 text-sm"><?= e(format_rupiah($nominalAwal)) ?></span>
                        </div>
                        <div class="flex items-center justify-between text-[11px] text-slate-400">
                            <span>Sisa Pelunasan Saat Ambil Unit</span>
                            <span><?= e(format_rupiah($sisaPelunasan)) ?></span>
                        </div>
                    <?php else: ?>
                        <div class="pt-2 border-t border-slate-700/80 flex items-center justify-between text-xs">
                            <span class="text-emerald-300 font-semibold">Nominal yang Harus Dibayar (Lunas)</span>
                            <span class="font-bold text-emerald-300 text-sm"><?= e(format_rupiah($nominalAwal)) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- 4. Langkah Selanjutnya & Instruksi Jaminan Fisik -->
                <div class="p-4 sm:p-5 rounded-xl bg-amber-50/90 border border-amber-200/90 space-y-3 nota-cetak-instruksi">
                    <div class="flex items-center gap-2 text-amber-950 font-bold text-xs sm:text-sm">
                        <span>Langkah Selanjutnya (Penting)</span>
                    </div>
                    <ol class="text-xs text-amber-900/90 space-y-2 list-decimal list-inside leading-relaxed nota-cetak-list">
                        <li>
                            <strong>Datang ke Toko SnapRent</strong> pada tanggal ambil (<strong><?= e($labelTglAmbil) ?></strong>) dan tunjukkan Kode Pesanan <strong><?= e($kodePesananSnp) ?></strong> kepada Admin.
                        </li>
                        <li>
                            <strong>Bawa Jaminan Identitas Fisik Asli:</strong> Wajib menyerahkan minimal <strong>1 KTP Asli</strong> ditambah <strong>2 Kartu Identitas Pendukung Asli</strong> (SIM / Kartu Pelajar / KTM / Kartu Keluarga / NPWP / STNK) saat serah terima alat.
                        </li>
                        <li>
                            <strong>Verifikasi Pembayaran & Pembaruan Status via WhatsApp:</strong>
                            File bukti transfer/QRIS sebesar <strong><?= e(format_rupiah($nominalAwal)) ?></strong> telah tersimpan di sistem. Admin SnapRent akan memverifikasi mutasi pembayaran dan mengirimkan pembaruan status transaksi secara langsung ke nomor WhatsApp Anda (<strong><?= e($trx['nomor_telepon']) ?></strong>).
                        </li>
                        <li>
                            <strong>Perhitungan Jam Sewa:</strong> Waktu mulai sewa (24 jam per hari) baru akan berjalan ketika Admin menekan tombol <em>Mulai Sewa</em> saat peralatan diserahkan kepada Anda.
                        </li>
                    </ol>
                </div>

                <!-- 5. Tombol Aksi (Unduh PDF & Kembali ke Katalog) -->
                <div class="pt-2 flex flex-col sm:flex-row items-center justify-between gap-3 no-print sembunyikan-saat-cetak">
                    <button type="button"
                            id="btnUnduhPdfBukti"
                            class="btn-sekunder w-full sm:w-auto justify-center py-2.5 px-5 text-xs">
                        <i class="fa-solid fa-file-pdf"></i> Unduh Bukti Pesanan (PDF)
                    </button>

                    <a href="<?= e(base_url('index.php')) ?>"
                       class="btn-utama w-full sm:w-auto justify-center py-2.5 px-6 text-xs">
                        <i class="fa-solid fa-camera"></i> Kembali ke Katalog
                    </a>
                </div>

            </div>
        </div>

    </div>
</section>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const btnUnduh = document.getElementById('btnUnduhPdfBukti');
    const kartuBukti = document.getElementById('kartuBuktiPesanan');
    if (!btnUnduh || !kartuBukti) return;

    const namaFilePdf = <?= json_encode('Bukti-Pesanan-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $kodePesananSnp) . '.pdf') ?>;
    const labelAwal = btnUnduh.innerHTML;

    btnUnduh.addEventListener('click', async function () {
        if (typeof html2pdf === 'undefined') {
            window.print();
            return;
        }

        const elemenTersembunyi = kartuBukti.querySelectorAll('.sembunyikan-saat-cetak');
        btnUnduh.disabled = true;
        btnUnduh.textContent = 'Menyiapkan PDF...';
        elemenTersembunyi.forEach((el) => {
            el.style.display = 'none';
        });

        try {
            const worker = html2pdf()
                .set({
                    margin: [8, 8, 8, 8],
                    filename: namaFilePdf,
                    image: { type: 'jpeg', quality: 0.98 },
                    html2canvas: { scale: 2, useCORS: true, logging: false, scrollX: 0, scrollY: 0 },
                    jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
                })
                .from(kartuBukti);

            const canvas = await worker.toCanvas().get('canvas');
            const pdf = await worker.toPdf().get('pdf');

            if (canvas && pdf) {
                const totalPages = pdf.internal.getNumberOfPages();
                for (let i = totalPages; i >= 2; i--) {
                    pdf.deletePage(i);
                }
                pdf.addPage();
                pdf.deletePage(1);

                const pageW = pdf.internal.pageSize.getWidth();
                const pageH = pdf.internal.pageSize.getHeight();
                const margin = 8;
                const maxW = pageW - margin * 2;
                const maxH = pageH - margin * 2;

                const ratio = Math.min(maxW / canvas.width, maxH / canvas.height);
                const renderW = canvas.width * ratio;
                const renderH = canvas.height * ratio;
                const posX = (pageW - renderW) / 2;
                const posY = margin;

                const imgData = canvas.toDataURL('image/jpeg', 0.98);
                pdf.addImage(imgData, 'JPEG', posX, posY, renderW, renderH);
                pdf.save(namaFilePdf);
            } else {
                await worker.save();
            }
        } catch (err) {
            window.print();
        } finally {
            elemenTersembunyi.forEach((el) => {
                el.style.display = '';
            });
            btnUnduh.disabled = false;
            btnUnduh.innerHTML = labelAwal;
        }
    });
});
</script>

<!-- Modal Pratinjau Bukti Pembayaran -->
<div id="modalBuktiBayar" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/70 p-4 no-print" onclick="if(event.target===this) tutupModalBukti()">
    <div class="relative max-w-lg w-full bg-white rounded-2xl p-4 shadow-2xl">
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-sm font-bold text-gray-900">Bukti Pembayaran</h3>
            <button type="button" onclick="tutupModalBukti()" class="w-8 h-8 rounded-full bg-gray-100 hover:bg-gray-200 flex items-center justify-center text-gray-600 cursor-pointer border-0">&times;</button>
        </div>
        <div class="bg-gray-50 rounded-xl overflow-hidden flex items-center justify-center max-h-[75vh]">
            <img id="imgModalBuktiBayar" src="" alt="Bukti Pembayaran" class="max-w-full max-h-[75vh] object-contain">
        </div>
    </div>
</div>
<script>
function bukaModalBukti(url) {
    const modal = document.getElementById('modalBuktiBayar');
    document.getElementById('imgModalBuktiBayar').src = url;
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}
function tutupModalBukti() {
    const modal = document.getElementById('modalBuktiBayar');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.getElementById('imgModalBuktiBayar').src = '';
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

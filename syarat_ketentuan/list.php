<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/syarat_ketentuan.php';

wajib_login();

$cari         = trim((string) ($_GET['q'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));
if (!in_array($filterStatus, ['', 'aktif', 'nonaktif'], true)) {
    $filterStatus = '';
}

$tabelTersedia = syarat_ketentuan_tabel_tersedia($pdo);
$daftarSyarat  = [];
$ringkasan     = ['total' => 0, 'aktif' => 0, 'nonaktif' => 0];

if ($tabelTersedia) {
    try {
        $ringkasan    = ringkasan_syarat_ketentuan($pdo);
        $daftarSyarat = ambil_semua_syarat_ketentuan($pdo, $filterStatus, $cari);
    } catch (PDOException $e) {
        error_log('[SnapRent] Error syarat_ketentuan/list.php: ' . $e->getMessage());
        flash_set('error', 'Gagal memuat daftar syarat & ketentuan dari database.');
    }
}

$judul_halaman = 'Syarat & Ketentuan';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<!-- ══════════════════════════════════════════════════════════════════════════
     HEADER HALAMAN + TOMBOL TAMBAH
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-[#111111] tracking-tight">Syarat &amp; Ketentuan</h1>
        <p class="text-xs text-gray-500 mt-1">
            Kelola poin syarat &amp; ketentuan penyewaan yang ditampilkan pada halaman Checkout dan Pusat Bantuan pelanggan.
        </p>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
        <a href="<?= e(base_url('bantuan.php#syarat-ketentuan')) ?>"
           target="_blank"
           rel="noopener noreferrer"
           class="btn-sekunder">
            <span>Lihat Tampilan Pelanggan</span>
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
            </svg>
        </a>
        <?php if ($tabelTersedia): ?>
            <a href="<?= e(base_url('syarat_ketentuan/tambah.php')) ?>" class="btn-utama">
                <span>+ Tambah Poin</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if (!$tabelTersedia): ?>
    <div class="card-admin border-l-4 border-amber-500 mb-6">
        <div class="text-sm font-bold text-amber-900 mb-1">Tabel <code>syarat_ketentuan</code> Belum Tersedia</div>
        <p class="text-xs text-amber-800 leading-relaxed m-0">
            Jalankan skrip migrasi <code>sql/migration/syaratKetentuan.sql</code> pada database PostgreSQL <code>snaprent_v2</code> terlebih dahulu agar fitur pengelolaan syarat &amp; ketentuan dapat digunakan.
        </p>
    </div>
<?php else: ?>

    <!-- ══════════════════════════════════════════════════════════════════════════
         RINGKASAN STATUS POIN SYARAT & KETENTUAN
         ═══════════════════════════════════════════════════════════════════════ -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="card-admin py-4 px-5 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-400">Total Poin</div>
                <div class="text-2xl font-bold text-[#111111] mt-0.5"><?= (int) $ringkasan['total'] ?></div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-gray-100 text-[#111111] flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
            </div>
        </div>

        <div class="card-admin py-4 px-5 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-emerald-700">Aktif (Tampil ke Pelanggan)</div>
                <div class="text-2xl font-bold text-emerald-700 mt-0.5"><?= (int) $ringkasan['aktif'] ?></div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
        </div>

        <div class="card-admin py-4 px-5 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-400">Nonaktif (Disembunyikan)</div>
                <div class="text-2xl font-bold text-gray-600 mt-0.5"><?= (int) $ringkasan['nonaktif'] ?></div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-gray-100 text-gray-500 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88"/>
                </svg>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════
         FILTER & PENCARIAN
         ═══════════════════════════════════════════════════════════════════════ -->
    <div class="card-admin mb-6">
        <form action="<?= e(base_url('syarat_ketentuan/list.php')) ?>" method="GET" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
            <div class="sm:col-span-6">
                <label for="q" class="form-label">Cari Judul atau Isi Syarat</label>
                <input type="text"
                       id="q"
                       name="q"
                       value="<?= e($cari) ?>"
                       placeholder="Contoh: Jaminan, Denda, Pembayaran..."
                       class="form-input">
            </div>

            <div class="sm:col-span-3">
                <label for="status" class="form-label">Status Tampil</label>
                <select id="status" name="status" class="form-input">
                    <option value="">Semua Status</option>
                    <option value="aktif" <?= $filterStatus === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="nonaktif" <?= $filterStatus === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>

            <div class="sm:col-span-3 flex items-center gap-2">
                <button type="submit" class="btn-utama flex-1 justify-center py-2.5">
                    Filter
                </button>
                <?php if ($cari !== '' || $filterStatus !== ''): ?>
                    <a href="<?= e(base_url('syarat_ketentuan/list.php')) ?>"
                       class="btn-sekunder py-2 px-3"
                       title="Reset Filter">
                        Reset
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════
         TABEL DAFTAR SYARAT & KETENTUAN
         ═══════════════════════════════════════════════════════════════════════ -->
    <div class="card-admin">
        <div class="tabel-wrapper">
            <table class="tabel-admin">
                <thead>
                    <tr>
                        <th class="w-16 text-center">Urutan</th>
                        <th>Judul &amp; Isi Syarat</th>
                        <th class="w-36">Diperbarui</th>
                        <th class="w-28">Status</th>
                        <th class="w-56 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($daftarSyarat)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-gray-400 py-10">
                                <?php if ($cari !== '' || $filterStatus !== ''): ?>
                                    Tidak ada poin syarat &amp; ketentuan yang sesuai dengan filter pencarian.
                                <?php else: ?>
                                    Belum ada poin syarat &amp; ketentuan. Klik tombol <strong>+ Tambah Poin</strong> untuk menambahkan.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($daftarSyarat as $row):
                            $idSyarat  = (int) $row['id_syarat'];
                            $urutan    = (int) $row['urutan'];
                            $isAktif   = filter_var($row['status_aktif'], FILTER_VALIDATE_BOOLEAN);
                            $badgeCls  = $isAktif ? 'badge-aktif' : 'badge-nonaktif';
                            $labelSts  = $isAktif ? 'Aktif' : 'Nonaktif';
                        ?>
                            <tr class="<?= $isAktif ? '' : 'opacity-75' ?>">
                                <td class="text-center">
                                    <span class="inline-flex items-center justify-center w-8 h-8 rounded-full bg-gray-100 text-[#111111] font-bold text-xs">
                                        <?= $urutan ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="font-bold text-[#111111] text-sm">
                                        <?= e($row['judul_syarat']) ?>
                                    </div>
                                    <div class="text-xs text-gray-600 mt-1 leading-relaxed"><?= nl2br(e($row['isi_syarat'])) ?></div>
                                </td>
                                <td class="text-xs text-gray-500 whitespace-nowrap">
                                    <?= e(format_tanggal($row['tanggal_waktu_diperbarui'] ?? $row['tanggal_waktu_dibuat'] ?? null)) ?>
                                </td>
                                <td>
                                    <span class="badge <?= $badgeCls ?>"><?= e($labelSts) ?></span>
                                </td>
                                <td>
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <!-- Toggle Aktif / Nonaktif -->
                                        <form action="<?= e(base_url('syarat_ketentuan/proses_status.php')) ?>"
                                              method="POST"
                                              class="inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id_syarat" value="<?= $idSyarat ?>">
                                            <input type="hidden" name="status_aktif" value="<?= $isAktif ? '0' : '1' ?>">
                                            <button type="submit"
                                                    class="btn-sekunder py-1 px-2.5 text-[11px]"
                                                    title="<?= $isAktif ? 'Nonaktifkan poin ini' : 'Aktifkan poin ini' ?>">
                                                <?= $isAktif ? 'Nonaktifkan' : 'Aktifkan' ?>
                                            </button>
                                        </form>

                                        <!-- Edit -->
                                        <a href="<?= e(base_url('syarat_ketentuan/edit.php?id=' . $idSyarat)) ?>"
                                           class="btn-sekunder py-1 px-2.5 text-[11px]">
                                            Edit
                                        </a>

                                        <!-- Hapus -->
                                        <form action="<?= e(base_url('syarat_ketentuan/hapus.php')) ?>"
                                              method="POST"
                                              class="inline"
                                              data-judul="<?= e((string) $row['judul_syarat']) ?>"
                                              onsubmit="return confirm('Hapus poin syarat ' + JSON.stringify(this.dataset.judul) + ' secara permanen?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id_syarat" value="<?= $idSyarat ?>">
                                            <button type="submit" class="btn-bahaya py-1 px-2.5 text-[11px]">
                                                Hapus
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

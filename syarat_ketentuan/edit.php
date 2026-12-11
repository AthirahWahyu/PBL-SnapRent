<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/syarat_ketentuan.php';

wajib_login();

$idSyarat = ambil_int('id', 'get');
if ($idSyarat === null) {
    flash_set('error', 'ID syarat & ketentuan tidak valid.');
    redirect('syarat_ketentuan/list.php');
}

try {
    $syarat = ambil_syarat_ketentuan_by_id($pdo, $idSyarat);
} catch (PDOException $e) {
    error_log('[SnapRent] Error syarat_ketentuan/edit.php: ' . $e->getMessage());
    flash_set('error', 'Gagal memuat data syarat & ketentuan.');
    redirect('syarat_ketentuan/list.php');
}

if (!$syarat) {
    flash_set('error', 'Data syarat & ketentuan tidak ditemukan.');
    redirect('syarat_ketentuan/list.php');
}

$oldSession = $_SESSION['_old_syarat_edit'] ?? [];
unset($_SESSION['_old_syarat_edit']);
$old = ((int) ($oldSession['id_syarat'] ?? 0) === $idSyarat) ? $oldSession : [];

$valJudul  = $old['judul_syarat'] ?? (string) $syarat['judul_syarat'];
$valIsi    = $old['isi_syarat'] ?? (string) $syarat['isi_syarat'];
$valUrutan = isset($old['urutan']) ? (string) $old['urutan'] : (string) ((int) $syarat['urutan']);
$valStatus = isset($old['status_aktif'])
    ? (string) $old['status_aktif']
    : (filter_var($syarat['status_aktif'], FILTER_VALIDATE_BOOLEAN) ? '1' : '0');

$judul_halaman = 'Edit Syarat & Ketentuan';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<!-- ══════════════════════════════════════════════════════════════════════════
     HEADER HALAMAN
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-[#111111] tracking-tight">Edit Syarat &amp; Ketentuan</h1>
        <p class="text-xs text-gray-500 mt-1">
            Perbarui isi, urutan, atau status tampil poin aturan penyewaan #<?= $idSyarat ?>.
        </p>
    </div>

    <a href="<?= e(base_url('syarat_ketentuan/list.php')) ?>" class="btn-sekunder">
        &larr; Kembali ke Daftar
    </a>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     FORM EDIT SYARAT & KETENTUAN
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="card-admin max-w-3xl">
    <form action="<?= e(base_url('syarat_ketentuan/proses_edit.php')) ?>" method="POST" class="space-y-5">
        <?= csrf_field() ?>
        <input type="hidden" name="id_syarat" value="<?= $idSyarat ?>">

        <!-- Metadata Waktu -->
        <div class="flex flex-wrap items-center gap-4 text-[11px] text-gray-500 bg-gray-50 border border-gray-200/70 rounded-xl px-4 py-2.5">
            <span>Dibuat: <strong class="text-gray-700"><?= e(format_tanggal($syarat['tanggal_waktu_dibuat'] ?? null)) ?></strong></span>
            <span aria-hidden="true">&bull;</span>
            <span>Terakhir diperbarui: <strong class="text-gray-700"><?= e(format_tanggal($syarat['tanggal_waktu_diperbarui'] ?? null)) ?></strong></span>
        </div>

        <!-- Judul Syarat -->
        <div>
            <label for="judul_syarat" class="form-label">
                Judul Syarat <span class="text-red-500">*</span>
            </label>
            <input type="text"
                   id="judul_syarat"
                   name="judul_syarat"
                   maxlength="100"
                   value="<?= e($valJudul) ?>"
                   class="form-input"
                   required>
            <p class="text-[11px] text-gray-400 mt-1">Maksimal 100 karakter.</p>
        </div>

        <!-- Isi Syarat -->
        <div>
            <label for="isi_syarat" class="form-label">
                Isi / Uraian Ketentuan <span class="text-red-500">*</span>
            </label>
            <textarea id="isi_syarat"
                      name="isi_syarat"
                      rows="5"
                      class="form-input leading-relaxed"
                      required><?= e($valIsi) ?></textarea>
            <p class="text-[11px] text-gray-400 mt-1">
                Baris baru (Enter) akan dipertahankan saat ditampilkan di halaman Checkout dan Pusat Bantuan.
            </p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            <!-- Urutan Tampil -->
            <div>
                <label for="urutan" class="form-label">
                    Nomor Urutan <span class="text-red-500">*</span>
                </label>
                <input type="number"
                       id="urutan"
                       name="urutan"
                       min="1"
                       max="9999"
                       step="1"
                       value="<?= e($valUrutan) ?>"
                       class="form-input"
                       required>
                <p class="text-[11px] text-gray-400 mt-1">Angka lebih kecil tampil lebih atas (1–9999).</p>
            </div>

            <!-- Status Aktif -->
            <div>
                <label for="status_aktif" class="form-label">
                    Status Tampil <span class="text-red-500">*</span>
                </label>
                <select id="status_aktif" name="status_aktif" class="form-input" required>
                    <option value="1" <?= $valStatus === '1' ? 'selected' : '' ?>>Aktif (Tampilkan ke Pelanggan)</option>
                    <option value="0" <?= $valStatus === '0' ? 'selected' : '' ?>>Nonaktif (Disembunyikan)</option>
                </select>
            </div>
        </div>

        <div class="pt-3 border-t border-gray-100 flex flex-wrap items-center gap-3">
            <button type="submit" class="btn-utama py-2.5 px-6 text-xs font-bold">
                Simpan Perubahan
            </button>
            <a href="<?= e(base_url('syarat_ketentuan/list.php')) ?>" class="btn-sekunder py-2.5 px-5 text-xs">
                Batal
            </a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/syarat_ketentuan.php';

wajib_login();

if (!syarat_ketentuan_tabel_tersedia($pdo)) {
    flash_set('error', 'Tabel syarat_ketentuan belum tersedia. Jalankan migrasi sql/migration/syaratKetentuan.sql terlebih dahulu.');
    redirect('syarat_ketentuan/list.php');
}

$old = $_SESSION['_old_syarat'] ?? [];
unset($_SESSION['_old_syarat']);

$urutanDefault = isset($old['urutan']) && is_numeric($old['urutan'])
    ? max(1, (int) $old['urutan'])
    : urutan_syarat_berikutnya($pdo);

$statusTerpilih = isset($old['status_aktif'])
    ? (string) $old['status_aktif']
    : '1';

$judul_halaman = 'Tambah Syarat & Ketentuan';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<!-- ══════════════════════════════════════════════════════════════════════════
     HEADER HALAMAN
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-[#111111] tracking-tight">Tambah Syarat &amp; Ketentuan</h1>
        <p class="text-xs text-gray-500 mt-1">
            Tambahkan poin aturan penyewaan baru untuk ditampilkan kepada pelanggan SnapRent.
        </p>
    </div>

    <a href="<?= e(base_url('syarat_ketentuan/list.php')) ?>" class="btn-sekunder">
        &larr; Kembali ke Daftar
    </a>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     FORM TAMBAH SYARAT & KETENTUAN
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="card-admin max-w-3xl">
    <form action="<?= e(base_url('syarat_ketentuan/proses_tambah.php')) ?>" method="POST" class="space-y-5">
        <?= csrf_field() ?>

        <!-- Judul Syarat -->
        <div>
            <label for="judul_syarat" class="form-label">
                Judul Syarat <span class="text-red-500">*</span>
            </label>
            <input type="text"
                   id="judul_syarat"
                   name="judul_syarat"
                   maxlength="100"
                   value="<?= e($old['judul_syarat'] ?? '') ?>"
                   placeholder="Contoh: Larangan Pemindahtanganan Alat"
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
                      placeholder="Tuliskan penjelasan lengkap syarat & ketentuan yang wajib disetujui penyewa..."
                      class="form-input leading-relaxed"
                      required><?= e($old['isi_syarat'] ?? '') ?></textarea>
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
                       value="<?= e((string) $urutanDefault) ?>"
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
                    <option value="1" <?= $statusTerpilih === '1' ? 'selected' : '' ?>>Aktif (Tampilkan ke Pelanggan)</option>
                    <option value="0" <?= $statusTerpilih === '0' ? 'selected' : '' ?>>Nonaktif (Simpan sebagai Draf)</option>
                </select>
            </div>
        </div>

        <div class="pt-3 border-t border-gray-100 flex flex-wrap items-center gap-3">
            <button type="submit" class="btn-utama py-2.5 px-6 text-xs font-bold">
                Simpan Syarat &amp; Ketentuan
            </button>
            <a href="<?= e(base_url('syarat_ketentuan/list.php')) ?>" class="btn-sekunder py-2.5 px-5 text-xs">
                Batal
            </a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

<?php
/**
 * includes/syarat_ketentuan.php
 * Fungsi akses data untuk tabel `syarat_ketentuan` (PostgreSQL).
 * Digunakan bersama oleh sisi Pelanggan (checkout, pusat bantuan) dan sisi Admin (CRUD).
 * File ini TIDAK boleh menampilkan output apa pun bila dibuka langsung.
 */

if (defined('_SYARAT_KETENTUAN_LOADED')) return;
define('_SYARAT_KETENTUAN_LOADED', true);

/**
 * Daftar fallback default bila tabel `syarat_ketentuan` belum dimigrasi.
 * Isinya diselaraskan dengan seed awal di sql/migration/syaratKetentuan.sql.
 *
 * @return array<int, array<string, mixed>>
 */
function syarat_ketentuan_fallback_default(): array
{
    return [
        [
            'id_syarat'                => 1,
            'judul_syarat'             => 'Syarat Jaminan Identitas',
            'isi_syarat'               => 'Penyewa wajib menyerahkan 1 KTP asli dan 2 kartu identitas pendukung (SIM/KTM/STNK/Paspor/Kartu Pelajar) saat pengambilan alat.',
            'urutan'                   => 1,
            'status_aktif'             => true,
            'tanggal_waktu_dibuat'     => null,
            'tanggal_waktu_diperbarui' => null,
        ],
        [
            'id_syarat'                => 2,
            'judul_syarat'             => 'Pembayaran & Pelunasan',
            'isi_syarat'               => 'Booking dapat dilakukan dengan DP minimal 50% atau lunas di awal. Seluruh tagihan sewa wajib lunas sebelum alat dibawa keluar toko.',
            'urutan'                   => 2,
            'status_aktif'             => true,
            'tanggal_waktu_dibuat'     => null,
            'tanggal_waktu_diperbarui' => null,
        ],
        [
            'id_syarat'                => 3,
            'judul_syarat'             => 'Batas Pengambilan Hari-H',
            'isi_syarat'               => 'Pengambilan alat wajib dilakukan pada tanggal mulai sewa (Hari-H). Jika melewati Hari-H tanpa konfirmasi, booking dibatalkan dan pembayaran hangus.',
            'urutan'                   => 3,
            'status_aktif'             => true,
            'tanggal_waktu_dibuat'     => null,
            'tanggal_waktu_diperbarui' => null,
        ],
        [
            'id_syarat'                => 4,
            'judul_syarat'             => 'Denda Keterlambatan',
            'isi_syarat'               => 'Toleransi keterlambatan 1 jam. Terlambat >1-3 jam dikenakan denda Rp 50.000. Terlambat >3 jam dikenakan denda Rp 50.000 ditambah biaya sewa 1 hari penuh.',
            'urutan'                   => 4,
            'status_aktif'             => true,
            'tanggal_waktu_dibuat'     => null,
            'tanggal_waktu_diperbarui' => null,
        ],
        [
            'id_syarat'                => 5,
            'judul_syarat'             => 'Tanggung Jawab Kerusakan & Kehilangan',
            'isi_syarat'               => 'Penyewa bertanggung jawab penuh atas segala kerusakan atau kehilangan alat selama masa sewa dan wajib menanggung biaya perbaikan atau penggantian.',
            'urutan'                   => 5,
            'status_aktif'             => true,
            'tanggal_waktu_dibuat'     => null,
            'tanggal_waktu_diperbarui' => null,
        ],
    ];
}

/**
 * Mengecek apakah tabel `syarat_ketentuan` sudah tersedia di database PostgreSQL.
 */
function syarat_ketentuan_tabel_tersedia(PDO $pdo): bool
{
    try {
        $reg = $pdo->query("SELECT to_regclass('public.syarat_ketentuan')")->fetchColumn();
        return $reg !== false && $reg !== null;
    } catch (PDOException) {
        return false;
    }
}

/**
 * Ambil seluruh syarat & ketentuan yang berstatus aktif untuk sisi pelanggan,
 * diurutkan menurut kolom `urutan` ASC lalu `id_syarat` ASC.
 *
 * Jika tabel belum ada (SQLSTATE 42P01), mengembalikan data fallback default
 * agar halaman pelanggan tetap berjalan tanpa error.
 *
 * @return array<int, array<string, mixed>>
 */
function ambil_syarat_ketentuan_aktif(PDO $pdo): array
{
    try {
        $stmt = $pdo->query('
            SELECT id_syarat,
                   judul_syarat,
                   isi_syarat,
                   urutan,
                   status_aktif,
                   tanggal_waktu_dibuat,
                   tanggal_waktu_diperbarui
              FROM syarat_ketentuan
             WHERE status_aktif = TRUE
             ORDER BY urutan ASC, id_syarat ASC
        ');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('[SnapRent SyaratKetentuan] Gagal membaca syarat aktif: ' . $e->getMessage());
        return syarat_ketentuan_fallback_default();
    }
}

/**
 * Ambil daftar seluruh syarat & ketentuan untuk halaman manajemen admin,
 * mendukung filter status ('aktif' | 'nonaktif') dan kata kunci pencarian.
 *
 * @return array<int, array<string, mixed>>
 */
function ambil_semua_syarat_ketentuan(PDO $pdo, string $filterStatus = '', string $cari = ''): array
{
    $where  = [];
    $params = [];

    if ($filterStatus === 'aktif') {
        $where[] = 'status_aktif = TRUE';
    } elseif ($filterStatus === 'nonaktif') {
        $where[] = 'status_aktif = FALSE';
    }

    $cari = trim($cari);
    if ($cari !== '') {
        $cariEscaped            = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cari);
        $polaCari               = '%' . $cariEscaped . '%';
        $where[]                = "(judul_syarat ILIKE :cari_judul ESCAPE '!' OR isi_syarat ILIKE :cari_isi ESCAPE '!')";
        $params[':cari_judul']  = $polaCari;
        $params[':cari_isi']    = $polaCari;
    }

    $sql = '
        SELECT id_syarat,
               judul_syarat,
               isi_syarat,
               urutan,
               status_aktif,
               tanggal_waktu_dibuat,
               tanggal_waktu_diperbarui
          FROM syarat_ketentuan
    ';
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY urutan ASC, id_syarat ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Ambil satu baris syarat & ketentuan berdasarkan ID.
 *
 * @return array<string, mixed>|null
 */
function ambil_syarat_ketentuan_by_id(PDO $pdo, int $idSyarat): ?array
{
    $stmt = $pdo->prepare('
        SELECT id_syarat,
               judul_syarat,
               isi_syarat,
               urutan,
               status_aktif,
               tanggal_waktu_dibuat,
               tanggal_waktu_diperbarui
          FROM syarat_ketentuan
         WHERE id_syarat = :id
         LIMIT 1
    ');
    $stmt->execute([':id' => $idSyarat]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Hitung nomor urutan rekomendasi berikutnya untuk penambahan syarat baru.
 */
function urutan_syarat_berikutnya(PDO $pdo): int
{
    try {
        $next = (int) $pdo->query('SELECT COALESCE(MAX(urutan), 0) + 1 FROM syarat_ketentuan')->fetchColumn();
        return max(1, $next);
    } catch (PDOException) {
        return 1;
    }
}

/**
 * Ambil ringkasan jumlah total, aktif, dan nonaktif syarat & ketentuan.
 *
 * @return array{total: int, aktif: int, nonaktif: int}
 */
function ringkasan_syarat_ketentuan(PDO $pdo): array
{
    $stmt = $pdo->query('
        SELECT COUNT(*) AS total,
               COUNT(*) FILTER (WHERE status_aktif = TRUE)  AS aktif,
               COUNT(*) FILTER (WHERE status_aktif = FALSE) AS nonaktif
          FROM syarat_ketentuan
    ');
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    return [
        'total'    => (int) ($row['total'] ?? 0),
        'aktif'    => (int) ($row['aktif'] ?? 0),
        'nonaktif' => (int) ($row['nonaktif'] ?? 0),
    ];
}

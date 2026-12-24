<?php
declare(strict_types=1);

/**
 * Modul Integrasi WhatsApp untuk SnapRent
 * Menangani pemformatan nomor telepon, perakitan template pesan invoice,
 * dan pembuatan URL wa.me.
 */

if (!function_exists('format_nomor_whatsapp')) {
    /**
     * Menormalkan nomor telepon ke format internasional untuk WhatsApp (tanpa tanda +, spasi, atau strip).
     * Format lokal Indonesia (08xx) akan diubah menjadi 628xx.
     */
    function format_nomor_whatsapp(string $nomor): string
    {
        // Hapus semua karakter selain angka
        $nomorBersih = preg_replace('/[^0-9]/', '', $nomor) ?? '';

        if ($nomorBersih === '') {
            return '';
        }

        // Jika diawali 08, ubah 0 menjadi 62
        if (str_starts_with($nomorBersih, '0')) {
            $nomorBersih = '62' . substr($nomorBersih, 1);
        } elseif (str_starts_with($nomorBersih, '8')) {
            $nomorBersih = '62' . $nomorBersih;
        }

        return $nomorBersih;
    }
}

if (!function_exists('susun_pesan_invoice_whatsapp')) {
    /**
     * Menyusun teks pesan WhatsApp berisi invoice booking yang disetujui.
     *
     * @param array<string, mixed> $transaksi Data baris tabel transaksi + penyewa
     * @param array<int, array<string, mixed>> $daftarBarang Daftar barang dari detail_transaksi
     * @param string $namaToko Nama usaha / rental
     */
    function susun_pesan_invoice_whatsapp(array $transaksi, array $daftarBarang, string $namaToko = 'SnapRent'): string
    {
        $idTrans        = (int) ($transaksi['id_transaksi'] ?? 0);
        $kodeOrder      = sprintf('#SR-%04d', $idTrans);
        $namaPenyewa    = (string) ($transaksi['nama_penyewa'] ?? 'Pelanggan');
        $rawAmbil       = $transaksi['tanggal_waktu_rencana_ambil'] ?? null;
        $rawKembali     = $transaksi['tanggal_waktu_rencana_kembali'] ?? null;
        $tglMulai       = !empty($rawAmbil) ? date('d M Y H:i', strtotime((string) $rawAmbil)) : '-';
        $tglKembali     = !empty($rawKembali) ? date('d M Y H:i', strtotime((string) $rawKembali)) : '-';
        $totalTagihan   = (float) ($transaksi['total_tagihan'] ?? 0);
        $jenisBayarAwal = strtolower((string) ($transaksi['jenis_pembayaran'] ?? 'lunas_awal'));
        $isDp50         = ($jenisBayarAwal === 'dp_50');
        $statusBayar    = (string) ($transaksi['status_pembayaran'] ?? 'menunggu_verifikasi');
        $rawMetodeBayar = strtolower((string) ($transaksi['metode_pembayaran'] ?? 'transfer'));
        $labelMetode    = match ($rawMetodeBayar) {
            'qris'     => 'QRIS (Instan)',
            'transfer' => 'Transfer Bank (BRI)',
            'tunai'    => 'Tunai (Cash)',
            default    => strtoupper($rawMetodeBayar),
        };
        $nominalAwal    = (float) ($transaksi['nominal_pembayaran'] ?? 0);
        $totalDibayar   = (float) ($transaksi['total_dibayar'] ?? 0);

        // Jika pembayaran lunas atau memilih skema DP 50%
        $infoPembayaran = '';
        $sisaKurang     = 0.0;
        if ($statusBayar === 'lunas' || ($statusBayar !== 'belum_lunas' && !$isDp50)) {
            $infoPembayaran .= "Metode Bayar  : *{$labelMetode}*\n";
            $infoPembayaran .= "Skema Bayar   : *Lunas (100%)*\n";
            $infoPembayaran .= "Sudah Dibayar : *Rp " . number_format($totalDibayar > 0 ? $totalDibayar : $totalTagihan, 0, ',', '.') . "*\n";
            $infoPembayaran .= "Status        : *LUNAS* ✅\n";
            $infoPembayaran .= "Sisa Tagihan  : *Rp 0*";
        } else {
            // Skema DP 50% atau belum lunas
            $dpDibayar  = $totalDibayar > 0 ? $totalDibayar : ($nominalAwal > 0 ? $nominalAwal : round($totalTagihan * 0.5));
            $sisaKurang = max(0.0, $totalTagihan - $dpDibayar);

            $infoPembayaran .= "Metode Bayar  : *{$labelMetode}*\n";
            $infoPembayaran .= "Skema Bayar   : *DP 50%*\n";
            $infoPembayaran .= "DP Dibayarkan : *Rp " . number_format($dpDibayar, 0, ',', '.') . "* (Terverifikasi)\n";
            $infoPembayaran .= "Status        : *Belum Lunas* (DP Diterima)\n";
            $infoPembayaran .= "Sisa Kurang   : *Rp " . number_format($sisaKurang, 0, ',', '.') . "* (Wajib dilunasi saat ambil unit di toko)";
        }

        // Susun rincian item barang (1 baris = 1 unit fisik unik)
        $teksBarang = '';
        foreach ($daftarBarang as $b) {
            $kodeB    = trim((string) ($b['kode_barang'] ?? ''));
            $namaB    = (string) ($b['nama_barang'] ?? 'Item');
            $durasiB  = max(1, (int) ($b['durasi_sewa_hari'] ?? 1));
            $subtotal = (float) ($b['subtotal_sewa'] ?? 0);
            $labelUnit = $kodeB !== '' ? "{$namaB} [{$kodeB}]" : $namaB;
            $teksBarang .= "• {$labelUnit} ({$durasiB} hari — Rp " . number_format($subtotal, 0, ',', '.') . ")\n";
        }
        $teksBarang = rtrim($teksBarang);

        $pesan = "Halo Sdr/i *{$namaPenyewa}*,\n\n";
        $pesan .= "Kabar baik! Pesanan booking Anda di *{$namaToko}* telah *DISETUJUI*.\n";
        $pesan .= "Berikut rincian invoice pemesanan Anda:\n\n";
        $pesan .= "🧾 *INVOICE PEMESANAN*\n";
        $pesan .= "----------------------------------------\n";
        $pesan .= "No. Pesanan   : *{$kodeOrder}*\n";
        $pesan .= "Mulai Sewa    : {$tglMulai}\n";
        $pesan .= "Selesai Sewa  : {$tglKembali}\n";
        $pesan .= "Status Order  : *Menunggu Diambil*\n";
        $pesan .= "----------------------------------------\n\n";
        $pesan .= "📦 *Rincian Barang:*\n";
        $pesan .= "{$teksBarang}\n\n";
        $pesan .= "💰 *Rincian Pembayaran:*\n";
        $pesan .= "Total Tagihan : *Rp " . number_format($totalTagihan, 0, ',', '.') . "*\n";
        $pesan .= "{$infoPembayaran}\n";
        $pesan .= "----------------------------------------\n\n";
        $pesan .= "📌 *Informasi Pengambilan Unit:*\n";
        $pesan .= "1. Harap membawa 3 dokumen identitas fisik asli (1 KTP wajib + 2 pendukung seperti SIM / KTM / STNK / Paspor) untuk jaminan penahanan.\n";
        if ($statusBayar !== 'lunas' && $sisaKurang > 0) {
            $pesan .= "2. Pelunasan sisa tagihan sebesar *Rp " . number_format($sisaKurang, 0, ',', '.') . "* dilakukan di kasir toko saat serah terima barang.\n";
        }
        $pesan .= "3. Silakan tunjukkan pesan WhatsApp ini kepada staf toko kami saat pengambilan unit.\n\n";
        $pesan .= "Terima kasih telah mempercayakan kebutuhan Anda pada *{$namaToko}*! 🙏";

        return $pesan;
    }
}

if (!function_exists('buat_link_wa_invoice')) {
    /**
     * Menghasilkan URL wa.me lengkap dengan nomor tujuan dan pesan teks invoice.
     *
     * @param array<string, mixed> $transaksi
     * @param array<int, array<string, mixed>> $daftarBarang
     */
    function buat_link_wa_invoice(array $transaksi, array $daftarBarang, string $namaToko = 'SnapRent'): string
    {
        $nomorWa = format_nomor_whatsapp((string) ($transaksi['nomor_telepon'] ?? ''));
        if ($nomorWa === '') {
            return '';
        }

        $pesan = susun_pesan_invoice_whatsapp($transaksi, $daftarBarang, $namaToko);
        return 'https://wa.me/' . $nomorWa . '?text=' . rawurlencode($pesan);
    }
}

if (!function_exists('susun_pesan_reminder_kembali_whatsapp')) {
    /**
     * Menyusun teks pesan WhatsApp pengingat batas pengembalian barang.
     *
     * @param array<string, mixed> $transaksi
     * @param string $namaToko
     */
    function susun_pesan_reminder_kembali_whatsapp(array $transaksi, string $namaToko = 'SnapRent'): string
    {
        $idTrans       = (int) ($transaksi['id_transaksi'] ?? 0);
        $kodeOrder     = sprintf('#SR-%04d', $idTrans);
        $namaPenyewa   = (string) ($transaksi['nama_penyewa'] ?? 'Pelanggan');
        $daftarBarang  = (string) ($transaksi['daftar_barang'] ?? 'Peralatan Sewa');
        $rawKembali    = $transaksi['tanggal_waktu_rencana_kembali'] ?? null;
        $tglKembali    = !empty($rawKembali) ? date('d M Y H:i', strtotime((string) $rawKembali)) : '-';
        $jamTelat      = (float) ($transaksi['jam_terlambat'] ?? 0);
        $levelReminder = (string) ($transaksi['level_reminder'] ?? '');

        $pesan = "Halo Sdr/i *{$namaPenyewa}*,\n\n";

        if ($levelReminder === 'merah' || $jamTelat > 0) {
            // Kondisi sudah terlambat
            $pesan .= "⚠️ *PEMBERITAHUAN KETERLAMBATAN PENGEMBALIAN*\n";
            $pesan .= "Kami dari *{$namaToko}* menginformasikan bahwa sewa peralatan Anda untuk pesanan *{$kodeOrder}* telah *MELEWATI BATAS WAKTU* pengembalian:\n";
            $pesan .= "📅 *Batas Kembali:* {$tglKembali} WIB\n\n";
            $pesan .= "📦 *Unit Barang:* {$daftarBarang}\n\n";
            $pesan .= "Harap segera mengembalikan unit ke toko kami agar tidak menimbulkan akumulasi denda keterlambatan.\n\n";
        } else {
            // Kondisi pengingat hari ini / mendekati batas
            $pesan .= "⏰ *PENGINGAT JADWAL PENGEMBALIAN UNIT*\n";
            $pesan .= "Kami dari *{$namaToko}* ingin mengingatkan bahwa sewa peralatan kamera untuk pesanan *{$kodeOrder}* dijadwalkan kembali pada:\n";
            $pesan .= "📅 *Hari ini, {$tglKembali} WIB*\n\n";
            $pesan .= "📦 *Unit Barang:* {$daftarBarang}\n\n";
            $pesan .= "Mohon pastikan unit dikembalikan tepat waktu beserta kelengkapannya dan dokumen jaminan dapat diambil kembali di toko kami.\n\n";
        }

        $pesan .= "Jika membutuhkan bantuan atau perpanjangan sewa, silakan langsung balas pesan ini ya. Terima kasih! 🙏";
        return $pesan;
    }
}

if (!function_exists('boleh_kirim_reminder_wa')) {
    /**
     * Memeriksa apakah tombol/tautan pengingat pengembalian WA boleh ditampilkan.
     * Hanya aktif untuk transaksi berstatus 'disewa' (barang belum kembali),
     * memiliki nomor telepon, dan sudah memasuki H-6 jam sebelum batas kembali (atau terlambat).
     *
     * @param array<string, mixed> $transaksi
     */
    function boleh_kirim_reminder_wa(array $transaksi, int $jamSebelum = 6): bool
    {
        if (empty($transaksi['nomor_telepon'])) {
            return false;
        }

        if (($transaksi['status_transaksi'] ?? '') !== 'disewa') {
            return false;
        }

        if (!empty($transaksi['tanggal_waktu_aktual_kembali'])) {
            return false;
        }

        if (array_key_exists('perlu_reminder_wa', $transaksi)) {
            return (bool) $transaksi['perlu_reminder_wa'];
        }

        if (empty($transaksi['tanggal_waktu_rencana_kembali'])) {
            return false;
        }

        try {
            $tz         = new DateTimeZone('Asia/Jakarta');
            $sekarang   = new DateTimeImmutable('now', $tz);
            $batas      = new DateTimeImmutable((string) $transaksi['tanggal_waktu_rencana_kembali'], $tz);
            $mulaiBoleh = $batas->modify('-' . max(0, $jamSebelum) . ' hours');

            return $sekarang >= $mulaiBoleh;
        } catch (Throwable) {
            return false;
        }
    }
}

if (!function_exists('buat_link_wa_reminder_kembali')) {
    /**
     * Menghasilkan URL wa.me untuk pengingat pengembalian barang.
     *
     * @param array<string, mixed> $transaksi
     * @param string $namaToko
     */
    function buat_link_wa_reminder_kembali(array $transaksi, string $namaToko = 'SnapRent'): string
    {
        $nomorWa = format_nomor_whatsapp((string) ($transaksi['nomor_telepon'] ?? ''));
        if ($nomorWa === '') {
            return '';
        }

        $pesan = susun_pesan_reminder_kembali_whatsapp($transaksi, $namaToko);
        return 'https://wa.me/' . $nomorWa . '?text=' . rawurlencode($pesan);
    }
}

if (!function_exists('susun_pesan_pembatalan_whatsapp')) {
    /**
     * Menyusun teks pesan WhatsApp pemberitahuan pembatalan pesanan beserta alasannya.
     *
     * @param array<string, mixed> $transaksi Data baris tabel transaksi + penyewa
     * @param array<int, array<string, mixed>> $daftarBarang Daftar barang dari detail_transaksi
     * @param string $alasanBatal Alasan pembatalan yang diinput admin
     * @param string $namaToko Nama usaha / rental
     */
    function susun_pesan_pembatalan_whatsapp(array $transaksi, array $daftarBarang, string $alasanBatal, string $namaToko = 'SnapRent'): string
    {
        $idTrans     = (int) ($transaksi['id_transaksi'] ?? 0);
        $kodeOrder   = sprintf('#SR-%04d', $idTrans);
        $namaPenyewa = (string) ($transaksi['nama_penyewa'] ?? 'Pelanggan');
        $rawAmbil    = $transaksi['tanggal_waktu_rencana_ambil'] ?? null;
        $rawKembali  = $transaksi['tanggal_waktu_rencana_kembali'] ?? null;
        $tglMulai    = !empty($rawAmbil) ? date('d M Y H:i', strtotime((string) $rawAmbil)) : '-';
        $tglKembali  = !empty($rawKembali) ? date('d M Y H:i', strtotime((string) $rawKembali)) : '-';

        $teksBarang = '';
        foreach ($daftarBarang as $b) {
            $kodeB     = trim((string) ($b['kode_barang'] ?? ''));
            $namaB     = (string) ($b['nama_barang'] ?? 'Item');
            $labelUnit = $kodeB !== '' ? "{$namaB} [{$kodeB}]" : $namaB;
            $teksBarang .= "• {$labelUnit}\n";
        }
        $teksBarang = rtrim($teksBarang);

        $alasanBersih = trim($alasanBatal) !== '' ? trim($alasanBatal) : 'Pesanan tidak memenuhi ketentuan yang berlaku.';

        $pesan = "Halo Sdr/i *{$namaPenyewa}*,\n\n";
        $pesan .= "Mohon maaf, pesanan Anda di *{$namaToko}* telah *DIBATALKAN*.\n\n";
        $pesan .= "🧾 *RINCIAN PEMBATALAN PESANAN*\n";
        $pesan .= "----------------------------------------\n";
        $pesan .= "No. Pesanan   : *{$kodeOrder}*\n";
        $pesan .= "Jadwal Ambil  : {$tglMulai}\n";
        $pesan .= "Jadwal Kembali: {$tglKembali}\n";
        $pesan .= "Status Order  : *Dibatalkan* ❌\n";
        $pesan .= "Alasan        : *{$alasanBersih}*\n";
        $pesan .= "----------------------------------------\n";
        if ($teksBarang !== '') {
            $pesan .= "\n📦 *Rincian Barang:*\n{$teksBarang}\n";
        }
        $pesan .= "\nJika ada pertanyaan atau ingin melakukan pemesanan ulang, silakan hubungi kami kembali. Terima kasih.\n\n";
        $pesan .= "Salam hangat,\n*{$namaToko}*";

        return $pesan;
    }
}

if (!function_exists('buat_link_wa_pembatalan')) {
    /**
     * Menghasilkan URL wa.me untuk pemberitahuan pembatalan pesanan.
     *
     * @param array<string, mixed> $transaksi
     * @param array<int, array<string, mixed>> $daftarBarang
     * @param string $alasanBatal
     * @param string $namaToko
     */
    function buat_link_wa_pembatalan(array $transaksi, array $daftarBarang, string $alasanBatal, string $namaToko = 'SnapRent'): string
    {
        $nomorWa = format_nomor_whatsapp((string) ($transaksi['nomor_telepon'] ?? ''));
        if ($nomorWa === '') {
            return '';
        }

        $pesan = susun_pesan_pembatalan_whatsapp($transaksi, $daftarBarang, $alasanBatal, $namaToko);
        return 'https://wa.me/' . $nomorWa . '?text=' . rawurlencode($pesan);
    }
}

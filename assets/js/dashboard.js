(function () {
    'use strict';

    /**
     * Escape karakter HTML untuk mencegah kerentanan XSS.
     */
    function escHtml(teks) {
        const div = document.createElement('div');
        div.textContent = teks == null ? '' : String(teks);
        return div.innerHTML;
    }

    /**
     * Helper untuk mengubah teks elemen DOM berdasarkan ID.
     */
    function setEl(id, val) {
        const el = document.getElementById(id);
        if (el && val !== undefined) {
            el.textContent = String(val);
        }
    }

    /**
     * Render ulang isi tabel Rincian Hari Ini dari data API.
     */
    function renderTabelHariIni(listHariIni, tbody) {
        if (!tbody) return;

        if (listHariIni.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="8" class="py-16 text-center">
                        <div class="flex flex-col items-center justify-center">
                            <svg class="w-8 h-8 text-gray-400 mb-2.5" viewBox="0 0 24 24" fill="currentColor">
                                <path fill-rule="evenodd" d="M5.478 5.559A1.5 1.5 0 016.912 4.5H9A.75.75 0 009 3H6.912a3 3 0 00-2.868 2.118l-2.411 7.838a3 3 0 00-.133.882V18a3 3 0 003 3h15a3 3 0 003-3v-4.162c0-.299-.045-.596-.133-.882l-2.412-7.838A3 3 0 0017.088 3H15a.75.75 0 000 1.5h2.088a1.5 1.5 0 011.434 1.059l2.213 7.191H17.89a3 3 0 00-2.684 1.658l-.256.513a1.5 1.5 0 01-1.342.829h-3.218a1.5 1.5 0 01-1.342-.83l-.256-.512a3 3 0 00-2.684-1.658H3.265l2.213-7.191z" clip-rule="evenodd"/>
                            </svg>
                            <p class="text-xs text-gray-400">Belum ada transaksi sewa untuk hari ini.</p>
                        </div>
                    </td>
                </tr>`;
            return;
        }

        const badgeMap = {
            menunggu_verifikasi: 'badge-menunggu',
            menunggu_diambil: 'badge-disetujui',
            disewa: 'badge-disewa',
            selesai: 'badge-selesai',
            dibatalkan: 'badge-dibatalkan'
        };

        tbody.innerHTML = listHariIni.map((r, idx) => {
            const st = String(r.status_transaksi || '');
            const isHarusKembali = r.level_reminder === 'merah' || Boolean(r.mendekati_batas) || Boolean(r.is_wajib_kembali);
            const kelasBaris = isHarusKembali
                ? 'bg-rose-100/70 border-l-4 border-l-rose-500 border-b border-rose-200 hover:bg-rose-100'
                : (st === 'menunggu_verifikasi'
                    ? 'bg-emerald-100/80 border-l-4 border-l-emerald-500 border-b border-emerald-200 hover:bg-emerald-100'
                    : 'border-b border-gray-100 hover:bg-gray-50/80');
            
            const kelasBadge = badgeMap[st] || 'badge-normal';
            const labelSt = st.replace(/_/g, ' ').charAt(0).toUpperCase() + st.replace(/_/g, ' ').slice(1);
            const btnWaReminder = r.url_wa_reminder
                ? `<a href="${escHtml(r.url_wa_reminder)}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-semibold py-1 px-2.5 rounded-full transition-colors" title="Kirim Pengingat WhatsApp"><svg class="w-3.5 h-3.5 fill-current" viewBox="0 0 24 24"><path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766 0-3.18-2.587-5.771-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.007c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.86.174.086.275.072.376-.043.101-.116.433-.506.549-.68.116-.173.231-.145.39-.086s1.011.477 1.184.564.289.13.332.202c.043.073.043.419-.101.824z"/><path fill-rule="evenodd" d="M12 2C6.477 2 2 6.484 2 12.017c0 1.93.547 3.731 1.494 5.263L2 22l4.871-1.45a9.98 9.98 0 005.129 1.467c5.523 0 10-4.484 10-10.017C22 6.484 17.523 2 12 2zm0 18.2c-1.637 0-3.155-.494-4.422-1.341l-.317-.213-2.89.859.773-2.825-.231-.334A8.17 8.17 0 013.8 12.017C3.8 7.486 7.478 3.8 12 3.8c4.521 0 8.2 3.686 8.2 8.217 0 4.53-3.679 8.183-8.2 8.183z" clip-rule="evenodd"/></svg><span>Ingatkan WA</span></a>`
                : '';
            const btnKembali = r.url_kembali
                ? `<a href="${escHtml(r.url_kembali)}" class="btn-utama text-[11px] py-1 px-3">Kembali</a>`
                : '';

            const badgeWaktu = r.level_reminder === 'merah'
                ? '<span class="inline-block mt-0.5 px-1.5 py-0.2 rounded text-[10px] font-bold bg-rose-100 text-rose-700">Terlambat!</span>'
                : (r.mendekati_batas ? '<span class="inline-block mt-0.5 px-1.5 py-0.2 rounded text-[10px] font-bold bg-amber-100 text-amber-700">Segera Kembali</span>' : '');

            return `
                <tr class="${kelasBaris} transition-colors">
                    <td class="py-3 px-3 text-center font-semibold text-gray-500">${idx + 1}</td>
                    <td class="py-3 px-3 font-mono font-bold text-[#111111] whitespace-nowrap">${escHtml(r.kode_transaksi)}</td>
                    <td class="py-3 px-3 max-w-[200px] truncate font-medium text-gray-900">${escHtml(r.daftar_barang)}</td>
                    <td class="py-3 px-3 whitespace-nowrap">
                        <div class="font-semibold text-gray-900 leading-tight">${escHtml(r.nama_penyewa)}</div>
                        <div class="text-[11px] text-gray-400">${escHtml(r.nomor_telepon)}</div>
                    </td>
                    <td class="py-3 px-3 whitespace-nowrap text-gray-700">
                        <div class="text-[11px]">Mulai: <span class="font-medium text-gray-900">${escHtml(r.tanggal_waktu_rencana_ambil)}</span></div>
                        <div class="text-[11px]">Selesai: <span class="font-medium text-gray-900">${escHtml(r.tanggal_waktu_rencana_kembali)}</span></div>
                        ${badgeWaktu}
                    </td>
                    <td class="py-3 px-3 text-center whitespace-nowrap">
                        <span class="badge ${kelasBadge} text-[10px] py-0.5 px-2">${escHtml(labelSt)}</span>
                    </td>
                    <td class="py-3 px-3 text-right whitespace-nowrap">
                        <div class="inline-flex items-center justify-end gap-1.5">
                            ${btnWaReminder}
                            ${btnKembali}
                            <a href="${escHtml(r.url_detail)}" class="btn-sekunder text-[11px] py-1 px-3">Detail</a>
                        </div>
                    </td>
                </tr>`;
        }).join('');
    }

    /**
     * Panggil API data_dashboard.php dan sinkronkan data ke tampilan.
     */
    async function muatUlangDashboard() {
        if (typeof window.URL_DATA_DASHBOARD === 'undefined' || !window.URL_DATA_DASHBOARD) {
            return;
        }

        try {
            const tabParam = (typeof window.TAB_AKTIF_DASHBOARD !== 'undefined' && window.TAB_AKTIF_DASHBOARD)
                ? `?tab=${encodeURIComponent(window.TAB_AKTIF_DASHBOARD)}`
                : '';
            const res = await fetch(window.URL_DATA_DASHBOARD + tabParam, {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });

            if (!res.ok) return;

            const payload = await res.json();
            if (!payload || payload.status !== 'ok' || !payload.data) return;

            const d = payload.data;
            const k = d.kartu || {};
            const counters = d.counters_tab || {};

            // 1. Perbarui 4 Kartu Ringkasan
            setEl('statTotalDisewa', k.total_disewa);
            setEl('statSedangDisewa', k.sedang_disewa);
            setEl('statPendapatanHari', k.pendapatan_hari_penuh);
            setEl('statPelangganBaru', k.pelanggan_baru);

            // Perbarui counter tab
            if (counters.semua !== undefined) setEl('badgeTabSemua', counters.semua);
            if (counters.pesanan !== undefined) setEl('badgeTabPesanan', counters.pesanan);
            if (counters.kembali !== undefined) setEl('badgeTabKembali', counters.kembali);

            // 2. Perbarui Tabel Rincian Hari Ini
            const listHariIni = Array.isArray(d.rincian_hari_ini) ? d.rincian_hari_ini : [];
            const tbody = document.getElementById('tbodyRincianHariIni');
            renderTabelHariIni(listHariIni, tbody);

        } catch (err) {
            console.error('Gagal memperbarui dashboard:', err);
        }
    }

    // Jalankan timer refresh setiap 60 detik (60.000 ms)
    setInterval(muatUlangDashboard, 60000);
})();

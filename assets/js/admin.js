(function () {
    'use strict';

    const SCROLL_STORAGE_KEY = 'snaprent_admin_scroll';

    function getElements() {
        return {
            sidebar: document.getElementById('sidebar'),
            overlay: document.getElementById('overlay'),
            btnBuka: document.getElementById('btnBukaSidebar'),
            mainKonten: document.getElementById('mainKontenAdmin') || document.querySelector('main')
        };
    }

    /**
     * Tutup kotak flash pop-up dengan efek transisi halus.
     */
    function tutupKotakFlash(flashBox) {
        if (!flashBox || flashBox.dataset.closing === '1') return;
        flashBox.dataset.closing = '1';
        flashBox.classList.add('flash-popup--keluar');
        setTimeout(function () {
            flashBox.remove();
            const wadah = document.getElementById('wadahPopupFlash');
            if (wadah && wadah.children.length === 0) {
                wadah.remove();
            }
        }, 250);
    }

    /**
     * Buka sidebar responsif pada layar mobile.
     */
    window.bukaSidebar = function () {
        const { sidebar, overlay } = getElements();
        if (sidebar) sidebar.classList.remove('-translate-x-full');
        if (overlay) overlay.classList.remove('hidden');
        document.body.style.overflow = 'hidden'; // Kunci scroll di belakang overlay
    };

    /**
     * Tutup sidebar responsif dan sembunyikan overlay.
     */
    window.tutupSidebar = function () {
        const { sidebar, overlay } = getElements();
        if (sidebar) sidebar.classList.add('-translate-x-full');
        if (overlay) overlay.classList.add('hidden');
        document.body.style.overflow = '';
    };

    document.addEventListener('DOMContentLoaded', function () {
        const { btnBuka, overlay, mainKonten } = getElements();

        // Pasang event listener tombol buka & overlay
        if (btnBuka) {
            btnBuka.addEventListener('click', window.bukaSidebar);
        }
        if (overlay) {
            overlay.addEventListener('click', window.tutupSidebar);
        }

        // 1. Pulihkan posisi scroll halaman admin setelah submit form / tindakan admin
        if (mainKonten) {
            let sudahPulihScroll = false;
            try {
                const rawSaved = sessionStorage.getItem(SCROLL_STORAGE_KEY);
                if (rawSaved) {
                    sessionStorage.removeItem(SCROLL_STORAGE_KEY);
                    const dataSaved = JSON.parse(rawSaved);
                    // Cocokkan halaman atau waktu simpan maksimal 15 detik terakhir
                    if (dataSaved && typeof dataSaved.top === 'number' && (Date.now() - (dataSaved.ts || 0) < 15000)) {
                        mainKonten.scrollTop = dataSaved.top;
                        sudahPulihScroll = true;
                    }
                }
            } catch (err) {
                // Abaikan bila sessionStorage tidak tersedia
            }

            // Fallback ke hash anchor (#panelTindakanAdmin / #panelJaminanFisik) bila ada
            if (!sudahPulihScroll && window.location.hash) {
                const targetEl = document.querySelector(window.location.hash);
                if (targetEl) {
                    targetEl.scrollIntoView({ block: 'center', behavior: 'instant' });
                }
            }

            // Simpan posisi scroll tepat saat form di dalam mainKonten disubmit
            document.addEventListener('submit', function (e) {
                const form = e.target;
                if (!form || !mainKonten.contains(form)) return;
                try {
                    sessionStorage.setItem(SCROLL_STORAGE_KEY, JSON.stringify({
                        path: window.location.pathname + window.location.search,
                        top: mainKonten.scrollTop,
                        ts: Date.now()
                    }));
                } catch (err) {
                    // Abaikan bila sessionStorage tidak tersedia
                }
            });
        }

        // 2. Delegasi event untuk tombol close flash message & auto-dismiss pop-up
        document.addEventListener('click', function (e) {
            const btnTutup = e.target.closest('[data-dismiss="flash"]');
            if (btnTutup) {
                const flashBox = btnTutup.closest('.flash-message');
                if (flashBox) {
                    tutupKotakFlash(flashBox);
                }
            }
        });

        const semuaFlashPopup = document.querySelectorAll('.flash-popup');
        semuaFlashPopup.forEach(function (box, idx) {
            setTimeout(function () {
                tutupKotakFlash(box);
            }, 4500 + (idx * 400));
        });
    });

    // Otomatis tutup sidebar mobile saat lebar layar berubah ke mode desktop (>= 1024px)
    window.addEventListener('resize', function () {
        if (window.innerWidth >= 1024) {
            window.tutupSidebar();
        }
    });
})();
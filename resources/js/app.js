import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

// Aktifkan stylesheet Google Fonts non-blocking tanpa inline onload (aman untuk CSP)
document.querySelectorAll('link[data-async-font]').forEach((link) => {
    link.setAttribute('media', 'all');
});

// Cegah scroll mouse mengubah angka input harga/stok secara tidak sengaja (mis. 13000 -> 12998)
document.addEventListener('wheel', () => {
    if (document.activeElement instanceof HTMLInputElement && document.activeElement.type === 'number') {
        document.activeElement.blur();
    }
}, { passive: true });

// Indikator progres navigasi instan & respons klik sidebar untuk seluruh halaman ERP
(() => {
    const bar = document.getElementById('ff-nav-progress');
    if (!bar) {
        return;
    }

    let trickleTimer = null;

    const resetBar = () => {
        if (trickleTimer) {
            clearInterval(trickleTimer);
            trickleTimer = null;
        }
        bar.style.opacity = '0';
        bar.style.width = '0%';
    };

    const startBar = () => {
        resetBar();
        let progress = 25;
        bar.style.opacity = '1';
        bar.style.width = `${progress}%`;

        trickleTimer = setInterval(() => {
            progress = Math.min(progress + (90 - progress) * 0.18, 90);
            bar.style.width = `${progress}%`;
        }, 160);
    };

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const link = event.target?.closest?.('a[href]');
        if (!link) {
            return;
        }

        const href = link.getAttribute('href') || '';
        if (
            href === '' ||
            href.startsWith('#') ||
            href.startsWith('javascript:') ||
            href.startsWith('mailto:') ||
            href.startsWith('tel:') ||
            link.hasAttribute('download') ||
            (link.getAttribute('target') && link.getAttribute('target') !== '_self')
        ) {
            return;
        }

        try {
            const url = new URL(link.href, window.location.href);
            if (url.origin !== window.location.origin) {
                return;
            }
            if (url.pathname === window.location.pathname && url.search === window.location.search) {
                return;
            }
            if (url.pathname.includes('/export')) {
                return;
            }
        } catch {
            return;
        }

        if (link.closest('aside[aria-label="Navigasi utama"]')) {
            link.classList.add('opacity-75');
        }

        startBar();
    });

    window.addEventListener('pageshow', resetBar);
})();

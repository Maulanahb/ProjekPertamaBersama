import { createInertiaApp, type ResolvedComponent } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import {
    initNavigationTracking,
    subscribeNavigationState,
} from '@/lib/navigation';

const appName = 'PT MAS Supply';

// Aktifkan stylesheet Google Fonts non-blocking tanpa inline onload
document.querySelectorAll('link[data-async-font]').forEach((link) => {
    link.setAttribute('media', 'all');
});

// Cegah scroll mouse mengubah angka input number secara tidak sengaja (sama seperti app.js)
document.addEventListener(
    'wheel',
    () => {
        if (
            document.activeElement instanceof HTMLInputElement &&
            document.activeElement.type === 'number'
        ) {
            document.activeElement.blur();
        }
    },
    { passive: true },
);

/**
 * Pasang indikator progres navigasi yang tahan race-condition deferred props
 * dan langsung terlihat saat server merespons lambat.
 */
function mountNavigationProgressBar(): void {
    if (document.getElementById('ptmas-nav-progress')) {
        return;
    }

    const container = document.createElement('div');
    container.id = 'ptmas-nav-progress';
    container.setAttribute('role', 'progressbar');
    container.setAttribute('aria-label', 'Memuat halaman');
    container.setAttribute('aria-hidden', 'true');
    container.style.cssText =
        'position:fixed;top:0;left:0;right:0;z-index:9999;pointer-events:none;opacity:0;transition:opacity 120ms ease;';

    const bar = document.createElement('div');
    bar.style.cssText =
        'height:3px;width:0%;background:linear-gradient(90deg,#1D4ED8,#2563EB,#06B6D4);box-shadow:0 0 8px rgba(37,99,235,0.55);transition:width 220ms ease-out;';

    const pill = document.createElement('div');
    pill.style.cssText =
        'position:fixed;top:12px;right:16px;display:inline-flex;align-items:center;gap:8px;padding:6px 12px;border-radius:9999px;background:#0F172A;color:#FFFFFF;font:600 12px/1 Inter,system-ui,sans-serif;box-shadow:0 6px 20px rgba(15,23,42,0.22);border:1px solid rgba(148,163,184,0.25);';
    pill.innerHTML =
        '<span style="display:inline-block;width:12px;height:12px;border-radius:9999px;border:2px solid rgba(255,255,255,0.3);border-top-color:#38BDF8;animation:spin 650ms linear infinite;"></span><span>Memuat halaman...</span>';

    container.appendChild(bar);
    container.appendChild(pill);
    document.body.appendChild(container);

    let trickleTimer: number | null = null;
    let hideTimer: number | null = null;
    let width = 0;

    const clearTimers = () => {
        if (trickleTimer !== null) {
            window.clearInterval(trickleTimer);
            trickleTimer = null;
        }
        if (hideTimer !== null) {
            window.clearTimeout(hideTimer);
            hideTimer = null;
        }
    };

    subscribeNavigationState((state) => {
        if (state.isNavigating) {
            clearTimers();
            width = Math.max(width, 28);
            container.style.opacity = '1';
            container.setAttribute('aria-hidden', 'false');
            bar.style.width = `${width}%`;

            trickleTimer = window.setInterval(() => {
                width = Math.min(92, width + (92 - width) * 0.14);
                bar.style.width = `${width.toFixed(1)}%`;
            }, 220);
        } else if (width > 0) {
            clearTimers();
            width = 100;
            bar.style.width = '100%';
            hideTimer = window.setTimeout(() => {
                container.style.opacity = '0';
                container.setAttribute('aria-hidden', 'true');
                width = 0;
                bar.style.width = '0%';
            }, 160);
        }
    });
}

initNavigationTracking();
mountNavigationProgressBar();

const pages = import.meta.glob<{ default: ResolvedComponent }>(
    './Pages/**/*.tsx',
);

const CHUNK_RELOAD_KEY = 'ptmas:chunk-reload-ts';

createInertiaApp({
    title: (title) =>
        !title || title === appName
            ? appName
            : title.includes(appName)
              ? title
              : `${title} — ${appName}`,
    resolve: async (name) => {
        const loader = pages[`./Pages/${name}.tsx`];
        if (!loader) {
            throw new Error(
                `Halaman Inertia tidak ditemukan: ./Pages/${name}.tsx`,
            );
        }

        try {
            const mod = await loader();
            return mod.default;
        } catch (error) {
            // Pemulihan otomatis bila tab lama memakai hash bundle sebelum rebuild terbaru
            try {
                const lastReload = Number(
                    window.sessionStorage.getItem(CHUNK_RELOAD_KEY) ?? '0',
                );
                if (Date.now() - lastReload > 15_000) {
                    window.sessionStorage.setItem(
                        CHUNK_RELOAD_KEY,
                        String(Date.now()),
                    );
                    window.location.reload();
                }
            } catch {
                // Abaikan jika sessionStorage tidak tersedia
            }
            throw error;
        }
    },
    setup({ el, App, props }) {
        if (!el) {
            return;
        }

        createRoot(el).render(<App {...props} />);
    },
    progress: false,
});

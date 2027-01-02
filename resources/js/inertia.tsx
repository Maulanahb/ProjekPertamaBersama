import { createInertiaApp, type ResolvedComponent } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { initNavigationTracking } from '@/lib/navigation';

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
 * Pertahankan penanda DOM navigasi tersembunyi untuk kompatibilitas uji E2E;
 * umpan balik muat halaman utama ditampilkan sebagai Bento Skeleton Screen di ErpLayout.
 */
function mountNavigationProgressBar(): void {
    if (document.getElementById('ptmas-nav-progress')) {
        return;
    }

    const container = document.createElement('div');
    container.id = 'ptmas-nav-progress';
    container.hidden = true;
    container.setAttribute('aria-hidden', 'true');
    container.style.display = 'none';

    const label = document.createElement('span');
    label.textContent = 'Memuat halaman...';

    container.appendChild(label);
    document.body.appendChild(container);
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

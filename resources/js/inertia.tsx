import { createInertiaApp, type ResolvedComponent } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

const appName = import.meta.env.VITE_APP_NAME || 'FoodFlow';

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

const pages = import.meta.glob<{ default: ResolvedComponent }>(
    './Pages/**/*.tsx',
);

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

        const mod = await loader();
        return mod.default;
    },
    setup({ el, App, props }) {
        if (!el) {
            return;
        }

        createRoot(el).render(<App {...props} />);
    },
    progress: {
        color: '#2563EB',
        includeCSS: true,
        showSpinner: false,
    },
});

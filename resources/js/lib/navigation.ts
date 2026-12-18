import { router } from '@inertiajs/react';

const FULL_RELOAD_PATH_PREFIXES = [
    '/export/',
    '/auth/google',
    '/logout',
    '/reports/inventory',
    '/reports/stock-cards',
    '/reports/material-receipts',
    '/reports/purchase-orders',
    '/reports/suppliers',
];

/**
 * Tentukan apakah route / URL tujuan aman memakai Inertia SPA navigation (<Link>)
 * atau wajib memakai full browser navigation (<a href>).
 */
export function shouldUseInertiaNavigation(
    migratedRoutes: readonly string[],
    routeName?: string | null,
    href?: string | null,
): boolean {
    if (href) {
        if (
            href.startsWith('#') ||
            href.startsWith('mailto:') ||
            href.startsWith('tel:') ||
            href.startsWith('javascript:')
        ) {
            return false;
        }

        try {
            const url = new URL(href, window.location.origin);
            if (url.origin !== window.location.origin) {
                return false;
            }
            if (
                FULL_RELOAD_PATH_PREFIXES.some((prefix) =>
                    url.pathname.startsWith(prefix),
                ) ||
                url.pathname.includes('/export')
            ) {
                return false;
            }
        } catch {
            return false;
        }
    }

    if (routeName) {
        return migratedRoutes.includes(routeName);
    }

    return false;
}

/**
 * Baca CSRF token dari meta tag root template inertia.blade.php.
 */
export function getCsrfToken(): string {
    const meta = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    );

    return meta?.content ?? '';
}

/**
 * Lakukan logout native POST ke Laravel dengan pembersihan encrypted history Inertia.
 * Sengaja TIDAK memanggil localStorage.clear() agar tanda tangan foodflow_sig_* aman.
 */
export function performSafeLogout(logoutUrl: string): void {
    try {
        router.clearHistory();
        router.flushAll();
    } catch {
        // Tetap lanjutkan logout native meski router belum memiliki history
    }

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = logoutUrl;
    form.style.display = 'none';

    const tokenInput = document.createElement('input');
    tokenInput.type = 'hidden';
    tokenInput.name = '_token';
    tokenInput.value = getCsrfToken();

    form.appendChild(tokenInput);
    document.body.appendChild(form);
    form.submit();
}

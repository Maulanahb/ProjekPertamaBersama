import { router } from '@inertiajs/react';
import { clearAllFormDrafts } from '@/lib/useFormDraft';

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

export interface NavigationProgressState {
    isNavigating: boolean;
    activeCount: number;
    pendingUrl: string | null;
}

type NavigationListener = (state: NavigationProgressState) => void;

const activeVisits = new Map<string, { url: string; method: string }>();
const listeners = new Set<NavigationListener>();
let trackingInitialized = false;
let fallbackVisitSeq = 0;
let cachedState: NavigationProgressState = {
    isNavigating: false,
    activeCount: 0,
    pendingUrl: null,
};

function notifyListeners(): void {
    let latestGetUrl: string | null = null;
    for (const entry of activeVisits.values()) {
        if (entry.method === 'get') {
            latestGetUrl = entry.url;
        }
    }

    cachedState = {
        isNavigating: activeVisits.size > 0,
        activeCount: activeVisits.size,
        pendingUrl: latestGetUrl,
    };

    listeners.forEach((listener) => listener(cachedState));
}

export function normalizeComparableUrl(href: string | URL | null | undefined): string {
    if (!href || typeof window === 'undefined') {
        return '';
    }

    try {
        const parsed =
            href instanceof URL
                ? href
                : new URL(href, window.location.origin);
        return `${parsed.pathname}${parsed.search}`;
    } catch {
        return String(href);
    }
}

function getVisitKey(visit: { id?: string; url?: URL | string }): string {
    if (typeof visit.id === 'string' && visit.id !== '') {
        return visit.id;
    }

    fallbackVisitSeq += 1;
    return `visit-${fallbackVisitSeq}-${normalizeComparableUrl(visit.url)}`;
}

/**
 * Inisialisasi pelacakan navigasi berbasis ID visit agar tidak terganggu
 * oleh race condition Inertia::defer / hover prefetch pada @inertiajs/core v3.
 */
export function initNavigationTracking(): void {
    if (trackingInitialized || typeof window === 'undefined') {
        return;
    }
    trackingInitialized = true;

    const visitKeyMap = new WeakMap<object, string>();

    router.on('start', (event) => {
        const visit = event.detail.visit as unknown as {
            id?: string;
            url?: URL | string;
            method?: string;
            prefetch?: boolean;
            showProgress?: boolean;
        };

        if (visit.prefetch || visit.showProgress === false) {
            return;
        }

        const key = getVisitKey(visit);
        visitKeyMap.set(visit, key);
        activeVisits.set(key, {
            url: normalizeComparableUrl(visit.url),
            method: String(visit.method ?? 'get').toLowerCase(),
        });
        notifyListeners();
    });

    router.on('finish', (event) => {
        const visit = event.detail.visit as unknown as {
            id?: string;
            url?: URL | string;
        };

        const key =
            visitKeyMap.get(visit) ??
            (typeof visit.id === 'string' ? visit.id : undefined);

        if (key && activeVisits.delete(key)) {
            notifyListeners();
        }
    });

    const clearActiveVisits = () => {
        if (activeVisits.size > 0) {
            activeVisits.clear();
            notifyListeners();
        }
    };

    router.on('navigate', clearActiveVisits);
    router.on('cancel', clearActiveVisits);
    router.on('error', clearActiveVisits);
    // Inertia v3 mengganti event invalid/exception menjadi httpException/networkError
    router.on('httpException', clearActiveVisits);
    router.on('networkError', clearActiveVisits);
    window.addEventListener('pageshow', clearActiveVisits);
}

export function getNavigationState(): NavigationProgressState {
    return cachedState;
}

export function subscribeNavigationState(
    listener: NavigationListener,
): () => void {
    listeners.add(listener);
    return () => {
        listeners.delete(listener);
    };
}

/**
 * Cegah klik berulang pada tautan GET yang sedang berjalan membatalkan
 * request aktif pada server PHP single-threaded.
 */
export function isSameInFlightGet(href: string): boolean {
    if (!cachedState.isNavigating || !cachedState.pendingUrl) {
        return false;
    }

    return normalizeComparableUrl(href) === cachedState.pendingUrl;
}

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

export interface SafeLogoutCallbacks {
    onError?: (message: string) => void;
    onFinish?: () => void;
}

/**
 * Lakukan logout via Inertia POST (memakai cookie XSRF-TOKEN terbaru) dengan
 * pemulihan penuh terhadap HTTP 419, error jaringan, pembatalan, dan non-redirect.
 */
export function performSafeLogout(
    logoutUrl: string,
    callbacks?: SafeLogoutCallbacks,
): void {
    clearAllFormDrafts();

    try {
        router.clearHistory();
    } catch {
        // Tetap lanjutkan logout meski router belum memiliki history
    }

    let handled = false;
    const finishOnce = () => {
        if (!handled) {
            handled = true;
            callbacks?.onFinish?.();
        }
    };

    const failWith = (message: string) => {
        if (!handled) {
            handled = true;
            callbacks?.onError?.(message);
            callbacks?.onFinish?.();
        }
    };

    try {
        router.post(
            logoutUrl,
            {},
            {
                replace: true,
                onHttpException: (response) => {
                    const status = response?.status ?? 0;
                    if (status === 419 || status === 401) {
                        handled = true;
                        window.location.assign(route('login'));
                        return false;
                    }

                    failWith(
                        `Gagal keluar dari sistem (status ${status || 'server'}). Coba lagi atau muat ulang halaman.`,
                    );
                    return false;
                },
                onNetworkError: () => {
                    failWith(
                        'Koneksi ke server terputus saat keluar. Periksa koneksi Anda lalu coba lagi.',
                    );
                    return false;
                },
                onCancel: () => {
                    finishOnce();
                },
                onError: () => {
                    failWith(
                        'Permintaan keluar tidak dapat diproses. Muat ulang halaman lalu coba lagi.',
                    );
                },
                onFinish: (visit) => {
                    if (visit.cancelled || visit.interrupted) {
                        finishOnce();
                        return;
                    }

                    // Jika respon selesai tanpa memicu navigasi keluar halaman, buka kunci UI
                    window.setTimeout(() => {
                        finishOnce();
                    }, 1200);
                },
            },
        );
        return;
    } catch {
        // Fallback ke submit form native bila Inertia router tidak tersedia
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

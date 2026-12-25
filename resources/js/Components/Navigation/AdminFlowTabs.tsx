import { usePage } from '@inertiajs/react';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useId,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import type { AdminFlowCounts, UserRole } from '@/types/inertia';

export type FlowTabKey = 'po_masuk' | 'belanja' | 'timbang' | 'nota' | 'invoice';

export type OperationalFlowTabKey =
    | FlowTabKey
    | 'pembelian_vendor'
    | 'penerimaan'
    | 'kartu_stok';

export interface FlowTabItem {
    key: FlowTabKey;
    step: number;
    label: string;
    href: string;
    routeName: string;
    scopeTitle: string;
}

export interface OperationalFlowTabItem {
    key: OperationalFlowTabKey;
    step: number;
    label: string;
    href: string;
    routeName: string;
    scopeTitle: string;
    count: number | null;
}

interface OperationalFlowContextValue {
    hasExplicitStrip: boolean;
    registerExplicitStrip: () => () => void;
}

const OperationalFlowContext = createContext<OperationalFlowContextValue | null>(null);

export function OperationalFlowProvider({ children }: { children: ReactNode }) {
    const [explicitCount, setExplicitCount] = useState(0);

    const registerExplicitStrip = useCallback(() => {
        setExplicitCount((prev) => prev + 1);
        return () => {
            setExplicitCount((prev) => Math.max(0, prev - 1));
        };
    }, []);

    const value = useMemo<OperationalFlowContextValue>(
        () => ({
            hasExplicitStrip: explicitCount > 0,
            registerExplicitStrip,
        }),
        [explicitCount, registerExplicitStrip],
    );

    return (
        <OperationalFlowContext.Provider value={value}>
            {children}
        </OperationalFlowContext.Provider>
    );
}

/**
 * 5 kartu prioritas utama khusus Beranda Admin (PtMasAdmin.tsx).
 * Dipertahankan terpisah agar Beranda Admin tetap 5 kartu tanpa banner ganda.
 */
export function buildFlowTabs(
    dateShort: string,
    billingPeriod: string | undefined,
    periodFull: string,
): FlowTabItem[] {
    const invoiceHref = billingPeriod
        ? `/monthly-invoices?billing_period=${encodeURIComponent(billingPeriod)}`
        : '/monthly-invoices';

    return [
        {
            key: 'po_masuk',
            step: 1,
            label: 'PO Masuk',
            href: '/order-intakes',
            routeName: 'order-intakes.index',
            scopeTitle: 'Semua PO yang perlu ditinjau',
        },
        {
            key: 'belanja',
            step: 2,
            label: 'Daftar Belanja',
            href: '/shopping-list',
            routeName: 'shopping-list.index',
            scopeTitle: `PO terjadwal kirim hari ini (${dateShort})`,
        },
        {
            key: 'timbang',
            step: 3,
            label: 'Antrean Timbang',
            href: '/supply-orders?tab=timbang',
            routeName: 'supply-orders.index',
            scopeTitle: 'Semua pesanan menunggu timbang dan kirim',
        },
        {
            key: 'nota',
            step: 4,
            label: 'Nota Harian',
            href: '/supply-orders?tab=nota',
            routeName: 'supply-orders.index',
            scopeTitle: `Nota terkirim realisasi hari ini (${dateShort})`,
        },
        {
            key: 'invoice',
            step: 5,
            label: 'Invoice',
            href: invoiceHref,
            routeName: 'monthly-invoices.index',
            scopeTitle: `Nota siap ditagih RS aktif periode ${periodFull}`,
        },
    ];
}

export function buildOperationalFlowTabs(
    role: UserRole | undefined,
    permissions: Record<string, boolean>,
    dateShort: string,
    billingPeriod: string | undefined,
    periodFull: string,
    adminCounts: AdminFlowCounts | null | undefined,
    navBadges: Record<string, number>,
): OperationalFlowTabItem[] {
    if (role === 'admin') {
        const invoiceHref = billingPeriod
            ? `/monthly-invoices?billing_period=${encodeURIComponent(billingPeriod)}`
            : '/monthly-invoices';
        const counts = adminCounts ?? {
            po_masuk: 0,
            belanja: 0,
            pembelian_vendor: 0,
            penerimaan: 0,
            timbang: 0,
            nota: 0,
            invoice: 0,
        };

        const raw: Array<Omit<OperationalFlowTabItem, 'step'>> = [
            {
                key: 'po_masuk',
                label: 'PO Masuk',
                href: '/order-intakes',
                routeName: 'order-intakes.index',
                scopeTitle: 'Semua PO yang perlu ditinjau',
                count: counts.po_masuk,
            },
            {
                key: 'belanja',
                label: 'Daftar Belanja',
                href: '/shopping-list',
                routeName: 'shopping-list.index',
                scopeTitle: `PO terjadwal kirim hari ini (${dateShort})`,
                count: counts.belanja,
            },
            {
                key: 'pembelian_vendor',
                label: 'Pembelian Vendor',
                href: '/purchase-orders',
                routeName: 'purchase-orders.index',
                scopeTitle: 'PO vendor aktif menunggu diproses atau diterima',
                count: counts.pembelian_vendor ?? 0,
            },
            {
                key: 'penerimaan',
                label: 'Pembelian & Penerimaan',
                href: '/material-receipts',
                routeName: 'material-receipts.index',
                scopeTitle: 'Pembelian & penerimaan menunggu konfirmasi fisik',
                count: counts.penerimaan ?? 0,
            },
            {
                key: 'kartu_stok',
                label: 'Kartu Stok',
                href: '/stock-cards',
                routeName: 'stock-cards.index',
                scopeTitle: 'Mutasi keluar-masuk & penyesuaian stok bahan baku',
                count: null,
            },
            {
                key: 'timbang',
                label: 'Antrean Timbang',
                href: '/supply-orders?tab=timbang',
                routeName: 'supply-orders.index',
                scopeTitle: 'Semua pesanan menunggu timbang dan kirim',
                count: counts.timbang,
            },
            {
                key: 'nota',
                label: 'Nota Harian',
                href: '/supply-orders?tab=nota',
                routeName: 'supply-orders.index',
                scopeTitle: `Nota terkirim realisasi hari ini (${dateShort})`,
                count: counts.nota,
            },
            {
                key: 'invoice',
                label: 'Invoice',
                href: invoiceHref,
                routeName: 'monthly-invoices.index',
                scopeTitle: `Nota siap ditagih RS aktif periode ${periodFull}`,
                count: counts.invoice,
            },
        ];

        return raw.map((item, idx) => ({ ...item, step: idx + 1 }));
    }

    if (role === 'gudang') {
        const raw: Array<Omit<OperationalFlowTabItem, 'step'>> = [];

        if (permissions['ptmas.orders.view']) {
            raw.push({
                key: 'belanja',
                label: 'Daftar Belanja',
                href: '/shopping-list',
                routeName: 'shopping-list.index',
                scopeTitle: `PO terjadwal kirim hari ini (${dateShort})`,
                count: navBadges['shopping-list.index'] ?? 0,
            });
        }
        if (permissions['material-receipts.view']) {
            raw.push({
                key: 'penerimaan',
                label: 'Pembelian & Penerimaan',
                href: '/material-receipts',
                routeName: 'material-receipts.index',
                scopeTitle: 'Penerimaan bahan menunggu konfirmasi fisik gudang',
                count: navBadges['material-receipts.index'] ?? 0,
            });
        }
        if (permissions['stock-cards.view']) {
            raw.push({
                key: 'kartu_stok',
                label: 'Kartu Stok',
                href: '/stock-cards',
                routeName: 'stock-cards.index',
                scopeTitle: 'Mutasi keluar-masuk & opname stok bahan baku',
                count: null,
            });
        }
        if (permissions['ptmas.orders.fulfill']) {
            raw.push({
                key: 'timbang',
                label: 'Antrean Timbang',
                href: '/supply-orders?tab=timbang',
                routeName: 'supply-orders.index',
                scopeTitle: 'Pesanan RS menunggu timbang dan pengiriman',
                count: navBadges['supply-orders.index'] ?? 0,
            });
        }

        return raw.map((item, idx) => ({ ...item, step: idx + 1 }));
    }

    return [];
}

function getPathname(url: string): string {
    return (url.split('?')[0] ?? '').replace(/\/+$/, '') || '/';
}

function resolveActiveTab(
    url: string,
    role: UserRole | undefined,
    orderStatus?: string,
): OperationalFlowTabKey | null {
    const path = getPathname(url);
    const queryString = url.includes('?') ? url.split('?')[1] : '';
    const params = new URLSearchParams(queryString);

    if (role === 'admin' && path.startsWith('/order-intakes')) return 'po_masuk';
    if (path.startsWith('/shopping-list')) return 'belanja';
    if (role === 'admin' && path.startsWith('/purchase-orders')) return 'pembelian_vendor';
    if (path.startsWith('/material-receipts')) return 'penerimaan';
    if (path.startsWith('/stock-cards') || path.startsWith('/stock-adjustments')) return 'kartu_stok';
    if (role === 'admin' && path.startsWith('/monthly-invoices')) return 'invoice';

    if (path.startsWith('/supply-orders')) {
        if (role === 'gudang') {
            return 'timbang';
        }

        const isDetailPage = /^\/supply-orders\/\d+/.test(path);
        const tabParam = params.get('tab');
        const statusParam = params.get('status');

        if (isDetailPage) {
            // Pada halaman detail, status aktual pesanan selalu menang atas query ?tab=timbang lama pasca-finalisasi.
            if (orderStatus === 'delivered') return 'nota';
            if (orderStatus === 'confirmed' || orderStatus === 'preparing') return 'timbang';
            if (tabParam === 'nota') return 'nota';
            if (tabParam === 'timbang') return 'timbang';
            return null;
        }

        // Pada daftar pesanan, filter status menang atas tab (sinkron dengan SupplyOrderController::index).
        if (statusParam === 'delivered') return 'nota';
        if (statusParam === 'confirmed' || statusParam === 'preparing') return 'timbang';
        if (statusParam === 'pending' || statusParam === 'cancelled') return null;
        if (tabParam === 'nota') return 'nota';
        if (tabParam === 'timbang') return 'timbang';
    }

    return null;
}

export function isAdminFlowRoute(url: string): boolean {
    const path = getPathname(url);
    return (
        path.startsWith('/order-intakes') ||
        path.startsWith('/shopping-list') ||
        path.startsWith('/purchase-orders') ||
        path.startsWith('/material-receipts') ||
        path.startsWith('/stock-cards') ||
        path.startsWith('/stock-adjustments') ||
        path.startsWith('/supply-orders') ||
        path.startsWith('/monthly-invoices')
    );
}

export function isGudangFlowRoute(url: string): boolean {
    const path = getPathname(url);
    return (
        path.startsWith('/shopping-list') ||
        path.startsWith('/material-receipts') ||
        path.startsWith('/stock-cards') ||
        path.startsWith('/stock-adjustments') ||
        path.startsWith('/supply-orders')
    );
}

function isAutoPlacedAllowed(
    slot: 'after-header' | 'main-top',
    url: string,
    role: UserRole | undefined,
): boolean {
    const path = getPathname(url);

    if (slot === 'after-header') {
        if (role === 'admin') {
            return (
                path === '/purchase-orders' ||
                path.startsWith('/material-receipts') ||
                path.startsWith('/stock-cards') ||
                path.startsWith('/stock-adjustments')
            );
        }
        if (role === 'gudang') {
            return (
                path.startsWith('/material-receipts') ||
                path.startsWith('/stock-cards') ||
                path.startsWith('/stock-adjustments')
            );
        }

        return false;
    }

    // Subhalaman PO Vendor (create/show) tidak memakai PageHeader, sehingga strip dipasang di puncak <main>.
    return role === 'admin' && path.startsWith('/purchase-orders/');
}

export interface AdminFlowTabsProps {
    autoPlaced?: 'after-header' | 'main-top';
}

export default function AdminFlowTabs({ autoPlaced }: AdminFlowTabsProps = {}) {
    const { url, props } = usePage();
    const { auth, app, adminFlowCounts, navBadges } = props;
    const flowContext = useContext(OperationalFlowContext);
    const scrollerRef = useRef<HTMLOListElement | null>(null);
    const scopeIdPrefix = useId();
    const role = auth.user?.role;

    const ensureLinkFullyVisible = useCallback((link: HTMLElement) => {
        const scroller = scrollerRef.current;
        if (!scroller) {
            return;
        }
        const padding = 8;
        const scrollerRect = scroller.getBoundingClientRect();
        const linkRect = link.getBoundingClientRect();
        if (linkRect.left < scrollerRect.left + padding) {
            scroller.scrollLeft -= scrollerRect.left + padding - linkRect.left;
        } else if (linkRect.right > scrollerRect.right - padding) {
            scroller.scrollLeft += linkRect.right - (scrollerRect.right - padding);
        }
    }, []);

    const isRoleOperationalRoute =
        (role === 'admin' && isAdminFlowRoute(url)) ||
        (role === 'gudang' && isGudangFlowRoute(url));

    useLayoutEffect(() => {
        if (autoPlaced || !isRoleOperationalRoute || !flowContext) {
            return;
        }
        return flowContext.registerExplicitStrip();
    }, [autoPlaced, isRoleOperationalRoute, flowContext]);

    const suppressedByExplicit = Boolean(autoPlaced && flowContext?.hasExplicitStrip);
    const autoSlotPermitted = autoPlaced ? isAutoPlacedAllowed(autoPlaced, url, role) : true;
    const isVisible = isRoleOperationalRoute && autoSlotPermitted && !suppressedByExplicit;

    const orderStatus = (props as { order?: { status?: string } }).order?.status;
    const activeKey = isVisible ? resolveActiveTab(url, role, orderStatus) : null;

    useEffect(() => {
        const scroller = scrollerRef.current;
        if (!scroller || !activeKey) {
            return;
        }

        const alignActiveStep = () => {
            const activeLink = scroller.querySelector<HTMLElement>('a[aria-current="page"]');
            if (!activeLink) {
                return;
            }
            ensureLinkFullyVisible(activeLink);
        };

        alignActiveStep();

        if (typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(alignActiveStep);
        observer.observe(scroller);
        return () => observer.disconnect();
    }, [activeKey, ensureLinkFullyVisible]);

    if (!isVisible) {
        return null;
    }

    const dateShort = app.operationalDateShort;
    const periodFull = app.operationalPeriodFull ?? app.operationalPeriodLabel ?? 'bulan berjalan';
    const flowTabs = buildOperationalFlowTabs(
        role,
        auth.permissions,
        dateShort,
        app.operationalPeriod,
        periodFull,
        role === 'admin' ? adminFlowCounts : null,
        navBadges ?? {},
    );

    if (flowTabs.length === 0) {
        return null;
    }

    const navLabel =
        role === 'admin' ? 'Alur kerja utama Admin' : 'Alur kerja operasional Gudang';

    return (
        <nav
            aria-label={navLabel}
            data-operational-flow={role}
            className={`${autoPlaced === 'main-top' ? 'mb-5' : '-mt-2 mb-5'} border-b border-line/80 pb-3 print:hidden`}
        >
            <ol
                ref={scrollerRef}
                onFocus={(event) => {
                    const link =
                        event.target instanceof HTMLElement
                            ? event.target.closest('a')
                            : null;
                    if (link && event.currentTarget.contains(link)) {
                        ensureLinkFullyVisible(link);
                    }
                }}
                className="flex flex-nowrap items-center gap-1 overflow-x-auto scroll-px-2 px-0.5 py-1 [-ms-overflow-style:none] [scrollbar-width:none] sm:gap-1.5 [&::-webkit-scrollbar]:hidden"
            >
                {flowTabs.map((tab, index) => {
                    const active = activeKey === tab.key;
                    const scopeId = `${scopeIdPrefix}-${tab.key}-scope`;

                    return (
                        <li
                            key={tab.key}
                            className="relative flex shrink-0 items-center gap-1 sm:gap-1.5"
                        >
                            <AppLink
                                href={tab.href}
                                routeName={tab.routeName}
                                title={tab.scopeTitle}
                                aria-describedby={scopeId}
                                aria-current={active ? 'page' : undefined}
                                className={`inline-flex min-h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-2 py-1 text-[11px] font-semibold transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-1 sm:px-2.5 sm:text-xs ${
                                    active
                                        ? 'border-primary bg-primary text-white shadow-sm'
                                        : 'border-transparent text-muted hover:border-outline hover:bg-white hover:text-ink'
                                }`}
                            >
                                <span
                                    className={`inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold tabular-nums ${
                                        active
                                            ? 'bg-primary-dark text-white'
                                            : 'border border-line bg-white text-muted'
                                    }`}
                                >
                                    {tab.step}
                                </span>{' '}
                                <span>{tab.label}</span>
                                {tab.count !== null && (
                                    <>
                                        {' '}
                                        <span
                                            data-flow-count={tab.key}
                                            className={`inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1.5 text-[11px] font-bold tabular-nums ${
                                                active
                                                    ? 'bg-white text-primary'
                                                    : tab.count > 0
                                                      ? 'bg-primary-soft text-primary-dark'
                                                      : 'bg-surface-dim/80 text-muted'
                                            }`}
                                        >
                                            {tab.count}
                                        </span>
                                    </>
                                )}
                            </AppLink>
                            <span id={scopeId} className="sr-only">
                                {tab.scopeTitle}
                            </span>
                            {index < flowTabs.length - 1 && (
                                <span
                                    aria-hidden="true"
                                    className="h-px w-2 shrink-0 bg-slate-300 sm:w-3.5"
                                />
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

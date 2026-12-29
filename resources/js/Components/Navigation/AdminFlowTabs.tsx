import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useId, useRef } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import type { AdminFlowCounts } from '@/types/inertia';

export type FlowTabKey = 'po_masuk' | 'belanja' | 'timbang' | 'nota' | 'invoice';

export interface FlowTabItem {
    key: FlowTabKey;
    step: number;
    label: string;
    href: string;
    routeName: string;
    scopeTitle: string;
}

export function buildFlowTabs(
    dateShort: string,
    billingPeriod: string | undefined,
    periodFull: string,
    customerId?: string | number | null,
    includeWarehouse = true,
): FlowTabItem[] {
    const cid = customerId ? String(customerId).trim() : '';

    const poHref = cid ? `/order-intakes?customer_id=${encodeURIComponent(cid)}` : '/order-intakes';
    const shoppingHref = cid ? `/shopping-list?customer_id=${encodeURIComponent(cid)}` : '/shopping-list';

    const notaParams = new URLSearchParams({ tab: 'nota' });
    if (cid) {
        notaParams.set('customer_id', cid);
    }

    const invoiceParams = new URLSearchParams();
    if (billingPeriod) {
        invoiceParams.set('billing_period', billingPeriod);
    }
    if (cid) {
        invoiceParams.set('customer_id', cid);
    }
    const invoiceHref = invoiceParams.toString()
        ? `/monthly-invoices?${invoiceParams.toString()}`
        : '/monthly-invoices';

    const items: Array<Omit<FlowTabItem, 'step'>> = [
        {
            key: 'po_masuk',
            label: 'Pesanan RS',
            href: poHref,
            routeName: 'order-intakes.index',
            scopeTitle: 'Semua PO yang perlu ditinjau',
        },
        ...(includeWarehouse
            ? [
                  {
                      key: 'belanja' as const,
                      label: 'Belanja & Packing',
                      href: shoppingHref,
                      routeName: 'shopping-list.index',
                      scopeTitle: `Belanja & packing terjadwal hari ini (${dateShort})`,
                  },
              ]
            : []),
        {
            key: 'nota',
            label: 'Nota Harian',
            href: `/supply-orders?${notaParams.toString()}`,
            routeName: 'supply-orders.index',
            scopeTitle: `Nota terkirim realisasi hari ini (${dateShort})`,
        },
        {
            key: 'invoice',
            label: 'Invoice Bulanan',
            href: invoiceHref,
            routeName: 'monthly-invoices.index',
            scopeTitle: `Nota siap ditagih RS aktif periode ${periodFull}`,
        },
    ];

    return items.map((item, idx) => ({ ...item, step: idx + 1 }));
}

function getPathname(url: string): string {
    return (url.split('?')[0] ?? '').replace(/\/+$/, '') || '/';
}

function resolveActiveTab(url: string, orderStatus?: string): FlowTabKey | null {
    const path = getPathname(url);
    const queryString = url.includes('?') ? url.split('?')[1] : '';
    const params = new URLSearchParams(queryString);

    if (path.startsWith('/order-intakes')) return 'po_masuk';
    if (path.startsWith('/shopping-list')) return 'belanja';
    if (path.startsWith('/monthly-invoices')) return 'invoice';
    if (path.startsWith('/supply-orders')) {
        const isDetailPage = /^\/supply-orders\/\d+/.test(path);
        const tabParam = params.get('tab');
        const statusParam = params.get('status');

        if (isDetailPage) {
            if (orderStatus === 'delivered') return 'nota';
            if (orderStatus === 'confirmed' || orderStatus === 'preparing') return 'belanja';
            if (tabParam === 'nota') return 'nota';
            if (tabParam === 'timbang') return 'belanja';
            return null;
        }

        if (statusParam === 'delivered') return 'nota';
        if (statusParam === 'confirmed' || statusParam === 'preparing') return 'belanja';
        if (statusParam === 'pending' || statusParam === 'cancelled') return null;
        if (tabParam === 'nota') return 'nota';
        if (tabParam === 'timbang') return 'belanja';
    }

    return null;
}

function resolveContextCustomerId(url: string, props: Record<string, unknown>): string | null {
    const queryString = url.includes('?') ? url.split('?')[1] : '';
    const params = new URLSearchParams(queryString);
    const fromQuery = params.get('customer_id')?.trim();
    if (fromQuery && /^\d+$/.test(fromQuery)) {
        return fromQuery;
    }

    const intake = props.intake as { customer_id?: number } | undefined;
    if (intake?.customer_id) {
        return String(intake.customer_id);
    }

    const order = props.order as { customer_id?: number } | undefined;
    if (order?.customer_id) {
        return String(order.customer_id);
    }

    const filters = props.filters as { customer_id?: string | number | null } | undefined;
    if (filters?.customer_id) {
        const raw = String(filters.customer_id).trim();
        if (/^\d+$/.test(raw)) {
            return raw;
        }
    }

    const selectedCustomerId = props.selectedCustomerId;
    if (selectedCustomerId && /^\d+$/.test(String(selectedCustomerId))) {
        return String(selectedCustomerId);
    }

    return null;
}

export function isAdminFlowRoute(url: string): boolean {
    const path = getPathname(url);
    return (
        path.startsWith('/order-intakes') ||
        path.startsWith('/shopping-list') ||
        path.startsWith('/supply-orders') ||
        path.startsWith('/monthly-invoices')
    );
}

export interface AdminFlowTabsProps {
    autoPlaced?: 'after-header' | 'main-top';
}

export default function AdminFlowTabs({ autoPlaced }: AdminFlowTabsProps = {}) {
    const { url, props } = usePage();
    const { auth, app, adminFlowCounts } = props;
    const scrollerRef = useRef<HTMLOListElement | null>(null);
    const scopeIdPrefix = useId();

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

    const isAdminRole =
        auth.user?.role === 'super_admin' || auth.user?.role === 'admin';
    const isVisible = !autoPlaced && isAdminRole && isAdminFlowRoute(url);
    const orderStatus = (props as { order?: { status?: string } }).order?.status;
    const activeKey = isVisible ? resolveActiveTab(url, orderStatus) : null;

    useEffect(() => {
        const scroller = scrollerRef.current;
        if (!scroller || !activeKey) {
            return;
        }

        let cancelled = false;
        const alignActiveStep = () => {
            if (cancelled) {
                return;
            }
            const activeLink = scroller.querySelector<HTMLElement>('a[aria-current="page"]');
            if (!activeLink) {
                return;
            }
            ensureLinkFullyVisible(activeLink);
        };

        alignActiveStep();
        window.addEventListener('resize', alignActiveStep);
        document.fonts?.ready.then(alignActiveStep).catch(() => {});

        if (typeof ResizeObserver === 'undefined') {
            return () => {
                cancelled = true;
                window.removeEventListener('resize', alignActiveStep);
            };
        }

        const observer = new ResizeObserver(alignActiveStep);
        observer.observe(scroller);
        return () => {
            cancelled = true;
            window.removeEventListener('resize', alignActiveStep);
            observer.disconnect();
        };
    }, [activeKey, ensureLinkFullyVisible]);

    if (!isVisible) {
        return null;
    }

    const counts: AdminFlowCounts = adminFlowCounts ?? {
        po_masuk: 0,
        belanja: 0,
        timbang: 0,
        nota: 0,
        invoice: 0,
    };

    const dateShort = app.operationalDateShort;
    const periodFull = app.operationalPeriodFull ?? app.operationalPeriodLabel ?? 'bulan berjalan';
    const contextCustomerId = resolveContextCustomerId(url, props as Record<string, unknown>);
    const canAccessWarehouse = Boolean(auth.permissions?.['warehouse.access']);
    const flowTabs = buildFlowTabs(dateShort, app.operationalPeriod, periodFull, contextCustomerId, canAccessWarehouse);

    return (
        <nav
            aria-label="Alur kerja utama Admin"
            className="-mt-2 mb-5 border-b border-line/80 pb-3 print:hidden"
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
                className="relative flex flex-nowrap items-center gap-1.5 overflow-x-auto scroll-px-2 px-1.5 py-1 [-ms-overflow-style:none] [scrollbar-width:none] sm:gap-2 [&::-webkit-scrollbar]:hidden"
            >
                {flowTabs.map((tab, index) => {
                    const active = activeKey === tab.key;
                    const count = counts[tab.key];
                    const scopeId = `${scopeIdPrefix}-${tab.key}-scope`;

                    return (
                        <li
                            key={tab.key}
                            className="relative flex shrink-0 items-center gap-1.5 sm:gap-2"
                        >
                            <AppLink
                                href={tab.href}
                                routeName={tab.routeName}
                                title={tab.scopeTitle}
                                aria-describedby={scopeId}
                                aria-current={active ? 'page' : undefined}
                                className={`inline-flex min-h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-semibold transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-1 sm:px-3 ${
                                    active
                                        ? 'border-primary bg-primary text-white shadow-sm'
                                        : 'border-outline bg-white text-muted hover:border-primary hover:bg-primary-soft/40 hover:text-ink'
                                }`}
                            >
                                <span
                                    className={`inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold tabular-nums ${
                                        active
                                            ? 'bg-primary-dark text-white'
                                            : 'bg-surface-low text-muted'
                                    }`}
                                >
                                    {tab.step}
                                </span>{' '}
                                <span>{tab.label}</span>{' '}
                                <span
                                    data-flow-count={tab.key}
                                    className={`inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1.5 text-[11px] font-bold tabular-nums ${
                                        active
                                            ? 'bg-white text-primary'
                                            : count > 0
                                              ? 'bg-primary-soft text-primary-dark'
                                              : 'bg-surface-dim/80 text-muted'
                                    }`}
                                >
                                    {count}
                                </span>
                            </AppLink>
                            <span id={scopeId} className="sr-only">
                                {tab.scopeTitle}
                            </span>
                            {index < flowTabs.length - 1 && (
                                <span
                                    aria-hidden="true"
                                    className="h-px w-3 shrink-0 bg-slate-300 sm:w-5"
                                />
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import type { AdminFlowCounts } from '@/types/inertia';

export type FlowTabKey = keyof AdminFlowCounts;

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

    return [
        {
            key: 'po_masuk',
            step: 1,
            label: 'Pesanan RS',
            href: poHref,
            routeName: 'order-intakes.index',
            scopeTitle: 'Semua PO yang perlu ditinjau',
        },
        {
            key: 'belanja',
            step: 2,
            label: 'Belanja & Packing',
            href: shoppingHref,
            routeName: 'shopping-list.index',
            scopeTitle: `Belanja & packing terjadwal hari ini (${dateShort})`,
        },
        {
            key: 'nota',
            step: 3,
            label: 'Nota Harian',
            href: `/supply-orders?${notaParams.toString()}`,
            routeName: 'supply-orders.index',
            scopeTitle: `Nota terkirim realisasi hari ini (${dateShort})`,
        },
        {
            key: 'invoice',
            step: 4,
            label: 'Invoice Bulanan',
            href: invoiceHref,
            routeName: 'monthly-invoices.index',
            scopeTitle: `Nota siap ditagih RS aktif periode ${periodFull}`,
        },
    ];
}

function resolveActiveTab(url: string, orderStatus?: string): FlowTabKey | null {
    const path = url.split('?')[0] ?? '';
    const queryString = url.includes('?') ? url.split('?')[1] : '';
    const params = new URLSearchParams(queryString);

    if (path.startsWith('/order-intakes')) return 'po_masuk';
    if (path.startsWith('/shopping-list')) return 'belanja';
    if (path.startsWith('/monthly-invoices')) return 'invoice';
    if (path.startsWith('/supply-orders')) {
        const tabParam = params.get('tab');
        if (tabParam === 'nota') return 'nota';
        if (tabParam === 'timbang') return 'belanja';
        if (orderStatus === 'delivered') return 'nota';
        if (orderStatus === 'confirmed' || orderStatus === 'preparing') return 'belanja';
        const statusParam = params.get('status');
        if (statusParam === 'delivered') return 'nota';
        if (statusParam === 'confirmed' || statusParam === 'preparing') return 'belanja';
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
    const path = url.split('?')[0] ?? '';
    return (
        path.startsWith('/order-intakes') ||
        path.startsWith('/shopping-list') ||
        path.startsWith('/supply-orders') ||
        path.startsWith('/monthly-invoices')
    );
}

export default function AdminFlowTabs() {
    const { url, props } = usePage();
    const { auth, app, adminFlowCounts } = props;
    const scrollerRef = useRef<HTMLOListElement | null>(null);
    const isVisible = auth.user?.role === 'admin' && isAdminFlowRoute(url);
    const orderStatus = (props as { order?: { status?: string } }).order?.status;
    const activeKey = isVisible ? resolveActiveTab(url, orderStatus) : null;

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
            const scrollerRect = scroller.getBoundingClientRect();
            const activeRect = activeLink.getBoundingClientRect();
            if (activeRect.left < scrollerRect.left) {
                scroller.scrollLeft -= scrollerRect.left - activeRect.left + 8;
            } else if (activeRect.right > scrollerRect.right) {
                scroller.scrollLeft += activeRect.right - scrollerRect.right + 8;
            }
        };

        alignActiveStep();

        if (typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(alignActiveStep);
        observer.observe(scroller);
        return () => observer.disconnect();
    }, [activeKey]);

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
    const flowTabs = buildFlowTabs(dateShort, app.operationalPeriod, periodFull, contextCustomerId);

    return (
        <nav
            aria-label="Alur kerja utama Admin"
            className="-mt-2 mb-5 border-b border-line/80 pb-3 print:hidden"
        >
            <ol
                ref={scrollerRef}
                className="flex flex-nowrap items-center gap-1.5 overflow-x-auto scroll-px-2 px-0.5 py-1 [-ms-overflow-style:none] [scrollbar-width:none] sm:gap-2 [&::-webkit-scrollbar]:hidden"
            >
                {flowTabs.map((tab, index) => {
                    const active = activeKey === tab.key;
                    const count = counts[tab.key];

                    return (
                        <li
                            key={tab.key}
                            className="flex shrink-0 items-center gap-1.5 sm:gap-2"
                        >
                            <AppLink
                                href={tab.href}
                                routeName={tab.routeName}
                                title={tab.scopeTitle}
                                aria-label={`${tab.label}: ${count} (${tab.scopeTitle})`}
                                aria-current={active ? 'page' : undefined}
                                className={`inline-flex min-h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-semibold transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary sm:px-3 ${
                                    active
                                        ? 'border-primary bg-primary text-white shadow-sm'
                                        : 'border-transparent text-muted hover:border-line hover:bg-white hover:text-ink'
                                }`}
                            >
                                <span
                                    aria-hidden="true"
                                    className={`inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold tabular-nums ${
                                        active
                                            ? 'bg-white/20 text-white'
                                            : 'border border-line bg-white text-muted'
                                    }`}
                                >
                                    {tab.step}
                                </span>
                                <span>{tab.label}</span>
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

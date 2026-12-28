import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef } from 'react';
import AppLink from '@/Components/Navigation/AppLink';

interface Props {
    active: 'belanja' | 'nota' | 'invoice' | null;
    mode?: 'admin' | 'gudang';
    customerId?: string | number | null;
    billingPeriod?: string | null;
}

export default function NotaInvoiceTabs({ active, mode = 'admin', customerId, billingPeriod }: Props) {
    const { auth, app, adminFlowCounts } = usePage().props;
    const canAccessWarehouse = Boolean(auth.permissions?.['warehouse.access']);
    const scrollerRef = useRef<HTMLElement>(null);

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

    useEffect(() => {
        const scroller = scrollerRef.current;
        if (!scroller) {
            return;
        }

        let cancelled = false;
        const alignActiveTab = () => {
            if (cancelled) {
                return;
            }
            const activeLink = scroller.querySelector<HTMLElement>('a[aria-current="page"]');
            if (activeLink) {
                ensureLinkFullyVisible(activeLink);
            }
        };

        alignActiveTab();
        window.addEventListener('resize', alignActiveTab);
        document.fonts?.ready.then(alignActiveTab).catch(() => {});

        if (typeof ResizeObserver === 'undefined') {
            return () => {
                cancelled = true;
                window.removeEventListener('resize', alignActiveTab);
            };
        }

        const observer = new ResizeObserver(alignActiveTab);
        observer.observe(scroller);
        return () => {
            cancelled = true;
            window.removeEventListener('resize', alignActiveTab);
            observer.disconnect();
        };
    }, [active, mode, ensureLinkFullyVisible]);

    const cid = customerId ? String(customerId).trim() : '';
    const period = billingPeriod || app.operationalPeriod || '';

    const belanjaHref = cid
        ? `/shopping-list?customer_id=${encodeURIComponent(cid)}`
        : '/shopping-list';

    const notaParams = new URLSearchParams({ tab: 'nota' });
    if (cid) {
        notaParams.set('customer_id', cid);
    }

    const invoiceParams = new URLSearchParams();
    if (period) {
        invoiceParams.set('billing_period', period);
    }
    if (cid) {
        invoiceParams.set('customer_id', cid);
    }

    const allTabs = [
        {
            key: 'belanja' as const,
            label: 'Belanja & Packing',
            href: belanjaHref,
            routeName: 'shopping-list.index',
            count: mode === 'admin' ? (adminFlowCounts?.belanja ?? null) : null,
            badgeTitle: (n: number) => `${n} pesanan hari ini`,
            badgeVisible: (n: number) => String(n),
            badgeSrOnly: (n: number) => `${n} pesanan hari ini`,
        },
        {
            key: 'nota' as const,
            label: mode === 'gudang' ? 'Surat Jalan Hari Ini' : 'Nota Harian',
            href: `/supply-orders?${notaParams.toString()}`,
            routeName: 'supply-orders.index',
            count: mode === 'admin' ? (adminFlowCounts?.nota ?? null) : null,
            badgeTitle: (n: number) => `${n} nota hari ini`,
            badgeVisible: (n: number) => String(n),
            badgeSrOnly: (n: number) => `${n} nota hari ini`,
        },
        {
            key: 'invoice' as const,
            label: 'Invoice Bulanan',
            href: invoiceParams.toString()
                ? `/monthly-invoices?${invoiceParams.toString()}`
                : '/monthly-invoices',
            routeName: 'monthly-invoices.index',
            count: adminFlowCounts?.invoice ?? null,
            badgeTitle: (n: number) => `${n} nota siap ditagih bulan ini`,
            badgeVisible: (n: number) => `${n} siap tagih`,
            badgeSrOnly: (n: number) => `${n} nota siap ditagih bulan ini`,
        },
    ];

    const tabs =
        mode === 'gudang'
            ? allTabs.filter((t) => t.key !== 'invoice')
            : canAccessWarehouse
              ? allTabs
              : allTabs.filter((t) => t.key !== 'belanja');

    return (
        <nav
            ref={scrollerRef}
            aria-label={
                mode === 'gudang'
                    ? 'Tab Belanja & Packing dan Surat Jalan Hari Ini'
                    : canAccessWarehouse
                      ? 'Tab Belanja, Nota Harian, dan Invoice Bulanan'
                      : 'Tab Nota Harian dan Invoice Bulanan'
            }
            onFocus={(event) => {
                const link =
                    event.target instanceof HTMLElement
                        ? event.target.closest('a')
                        : null;
                if (link && event.currentTarget.contains(link)) {
                    ensureLinkFullyVisible(link);
                }
            }}
            className="relative mb-5 flex flex-nowrap items-center gap-5 overflow-x-auto scroll-px-2 border-b border-line px-1.5 py-0.5 sm:gap-7 print:hidden"
        >
            {tabs.map((tab) => {
                const isActive = active === tab.key;

                return (
                    <AppLink
                        key={tab.key}
                        href={tab.href}
                        routeName={tab.routeName}
                        aria-current={isActive ? 'page' : undefined}
                        className={`relative inline-flex min-h-[44px] shrink-0 items-center gap-2 whitespace-nowrap rounded-t border-b-2 px-1 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary ${
                            isActive
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted hover:text-ink'
                        }`}
                    >
                        <span>{tab.label}</span>
                        {tab.count !== null && tab.count > 0 && (
                            <>
                                {' '}
                                <span
                                    title={tab.badgeTitle(tab.count)}
                                    className={`whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-bold leading-4 tabular-nums ${
                                        isActive
                                            ? 'bg-primary text-white'
                                            : 'bg-primary-soft text-primary-dark'
                                    }`}
                                >
                                    <span aria-hidden="true">{tab.badgeVisible(tab.count)}</span>
                                    <span className="sr-only">{tab.badgeSrOnly(tab.count)}</span>
                                </span>
                            </>
                        )}
                    </AppLink>
                );
            })}
        </nav>
    );
}

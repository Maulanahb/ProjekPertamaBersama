import { usePage } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';

interface Props {
    active: 'belanja' | 'nota' | 'invoice';
    mode?: 'admin' | 'gudang';
    customerId?: string | number | null;
    billingPeriod?: string | null;
}

export default function NotaInvoiceTabs({ active, mode = 'admin', customerId, billingPeriod }: Props) {
    const { app, adminFlowCounts } = usePage().props;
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
        },
        {
            key: 'nota' as const,
            label: mode === 'gudang' ? 'Surat Jalan Hari Ini' : 'Nota Harian',
            href: `/supply-orders?${notaParams.toString()}`,
            routeName: 'supply-orders.index',
            count: mode === 'admin' ? (adminFlowCounts?.nota ?? null) : null,
        },
        {
            key: 'invoice' as const,
            label: 'Invoice Bulanan',
            href: invoiceParams.toString()
                ? `/monthly-invoices?${invoiceParams.toString()}`
                : '/monthly-invoices',
            routeName: 'monthly-invoices.index',
            count: adminFlowCounts?.invoice ?? null,
        },
    ];

    const tabs = mode === 'gudang' ? allTabs.filter((t) => t.key !== 'invoice') : allTabs;

    return (
        <nav
            aria-label={
                mode === 'gudang'
                    ? 'Tab Belanja & Packing dan Surat Jalan Hari Ini'
                    : 'Tab Belanja, Nota Harian, dan Invoice Bulanan'
            }
            className="mb-5 flex flex-nowrap items-center gap-5 overflow-x-auto border-b border-line sm:gap-7 print:hidden"
        >
            {tabs.map((tab) => {
                const isActive = active === tab.key;

                return (
                    <AppLink
                        key={tab.key}
                        href={tab.href}
                        routeName={tab.routeName}
                        aria-current={isActive ? 'page' : undefined}
                        className={`inline-flex min-h-[44px] shrink-0 items-center gap-2 whitespace-nowrap border-b-2 px-1 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                            isActive
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted hover:text-ink'
                        }`}
                    >
                        <span>{tab.label}</span>
                        {tab.count !== null && tab.count > 0 && (
                            <span
                                className={`rounded-full px-2 py-0.5 text-xs font-bold leading-4 tabular-nums ${
                                    isActive
                                        ? 'bg-primary text-white'
                                        : 'bg-primary-soft text-primary-dark'
                                }`}
                            >
                                {tab.count}
                            </span>
                        )}
                    </AppLink>
                );
            })}
        </nav>
    );
}

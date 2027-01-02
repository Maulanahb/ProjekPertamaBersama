import { usePage } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';

export type ProcurementTabRoute = 'material-receipts.create' | 'material-receipts.index' | 'purchase-orders.index' | 'suppliers.index';

export default function ProcurementTabs({ current }: { current: ProcurementTabRoute }) {
    const { auth, navBadges } = usePage().props;

    const tabs = [
        auth.permissions?.['material-receipts.create']
            ? { routeName: 'material-receipts.create' as const, label: 'Catat Pembelian', badge: 0 }
            : null,
        auth.permissions?.['material-receipts.view'] && auth.permissions?.['purchase-orders.view']
            ? {
                  routeName: 'material-receipts.index' as const,
                  label: 'Riwayat Pembelian',
                  badge: navBadges?.['material-receipts.index'] ?? 0,
              }
            : null,
        auth.permissions?.['purchase-orders.view']
            ? {
                  routeName: 'purchase-orders.index' as const,
                  label: 'Pesanan Vendor',
                  badge: navBadges?.['purchase-orders.index'] ?? 0,
              }
            : null,
        auth.permissions?.['suppliers.manage']
            ? {
                  routeName: 'suppliers.index' as const,
                  label: 'Daftar Vendor',
                  badge: 0,
              }
            : null,
    ].filter((tab): tab is NonNullable<typeof tab> => tab !== null);

    if (tabs.length < 2) {
        return null;
    }

    return (
        <nav
            aria-label="Navigasi Pengadaan Vendor"
            className="mb-5 flex flex-nowrap items-center gap-5 overflow-x-auto border-b border-line px-1 py-0.5 sm:gap-7 print:hidden"
        >
            {tabs.map(({ routeName, label, badge }) => {
                const active = current === routeName;

                return (
                    <AppLink
                        key={routeName}
                        href={route(routeName)}
                        routeName={routeName}
                        aria-current={active ? 'page' : undefined}
                        className={`inline-flex min-h-[44px] shrink-0 items-center gap-2 whitespace-nowrap rounded-t border-b-2 px-1 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary ${
                            active ? 'border-primary text-primary' : 'border-transparent text-muted hover:text-ink'
                        }`}
                    >
                        <span>{label}</span>
                        {badge > 0 && (
                            <span
                                className={`rounded-full px-2 py-0.5 text-xs font-bold leading-4 tabular-nums ${
                                    active ? 'bg-primary text-white' : 'bg-primary-soft text-primary-dark'
                                }`}
                            >
                                {badge}
                                <span className="sr-only"> menunggu</span>
                            </span>
                        )}
                    </AppLink>
                );
            })}
        </nav>
    );
}

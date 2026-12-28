import { usePage } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';

export type InventoryTabRoute = 'ingredients.index' | 'stock-cards.index';

export default function InventoryTabs({ current }: { current: InventoryTabRoute }) {
    const { auth, navBadges } = usePage().props;

    if (!auth.permissions?.['stock-cards.view']) {
        return null;
    }

    const isGudang = auth.user?.role === 'gudang';
    const tabs: ReadonlyArray<{ routeName: InventoryTabRoute; label: string; badge?: number }> = [
        {
            routeName: 'ingredients.index',
            label: isGudang ? 'Stok Bahan Baku' : 'Katalog & Stok Bahan',
            badge: navBadges?.['ingredients.index'] ?? 0,
        },
        {
            routeName: 'stock-cards.index',
            label: 'Kartu Stok',
        },
    ];

    return (
        <nav
            aria-label="Navigasi Stok dan Kartu Stok"
            className="mb-5 flex flex-nowrap items-center gap-5 overflow-x-auto border-b border-line px-1 py-0.5 sm:gap-7 print:hidden"
        >
            {tabs.map(({ routeName, label, badge = 0 }) => {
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
                                <span className="sr-only"> stok rendah</span>
                            </span>
                        )}
                    </AppLink>
                );
            })}
        </nav>
    );
}

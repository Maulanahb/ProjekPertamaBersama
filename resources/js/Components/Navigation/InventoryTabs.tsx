import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef } from 'react';
import AppLink from '@/Components/Navigation/AppLink';

export type InventoryTabRoute = 'ingredients.index' | 'stock-cards.index' | 'material-receipts.index';

export default function InventoryTabs({ current }: { current: InventoryTabRoute }) {
    const { auth, navBadges } = usePage().props;
    const scrollerRef = useRef<HTMLElement | null>(null);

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
    }, [current, ensureLinkFullyVisible]);

    if (!auth.permissions?.['stock-cards.view']) {
        return null;
    }

    const isGudang = auth.user?.role === 'gudang';
    const tabs: ReadonlyArray<{ routeName: InventoryTabRoute; label: string; badge?: number; badgeSr?: string }> = [
        {
            routeName: 'ingredients.index',
            label: isGudang ? 'Stok Bahan Baku' : 'Katalog & Stok Bahan',
            badge: navBadges?.['ingredients.index'] ?? 0,
            badgeSr: ' stok rendah',
        },
        {
            routeName: 'stock-cards.index',
            label: 'Kartu Stok',
        },
        ...(isGudang
            ? [
                  {
                      routeName: 'material-receipts.index' as const,
                      label: 'Penerimaan Fisik',
                      badge: navBadges?.['material-receipts.index'] ?? 0,
                      badgeSr: ' menunggu konfirmasi',
                  },
              ]
            : []),
    ];

    return (
        <nav
            ref={scrollerRef}
            onFocus={(event) => {
                const link = event.target instanceof HTMLElement ? event.target.closest('a') : null;
                if (link && event.currentTarget.contains(link)) {
                    ensureLinkFullyVisible(link);
                }
            }}
            aria-label={isGudang ? 'Navigasi Persediaan' : 'Navigasi Stok dan Kartu Stok'}
            className="mb-5 flex flex-nowrap items-center gap-5 overflow-x-auto scroll-px-2 border-b border-line px-1 py-0.5 sm:gap-7 print:hidden"
        >
            {tabs.map(({ routeName, label, badge = 0, badgeSr = '' }) => {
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
                                {badgeSr && <span className="sr-only">{badgeSr}</span>}
                            </span>
                        )}
                    </AppLink>
                );
            })}
        </nav>
    );
}

import { usePage } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';

const tabs = [
    { routeName: 'admin.users.index', label: 'Pengguna' },
    { routeName: 'customers.index', label: 'Rumah Sakit' },
    { routeName: 'admin.account-requests.index', label: 'Pengajuan Akun' },
    { routeName: 'admin.password-resets.index', label: 'Reset Kata Sandi' },
] as const;

export default function AccountTabs({ current }: { current: typeof tabs[number]['routeName'] }) {
    const { navBadges } = usePage().props;

    return (
        <nav aria-label="Manajemen Akun" className="flex flex-wrap gap-x-3 border-b border-line sm:gap-x-6">
            {tabs.map(({ routeName, label }) => {
                const active = current === routeName;
                const pending =
                    routeName === 'admin.users.index' || routeName === 'customers.index'
                        ? 0
                        : navBadges?.[routeName] ?? 0;

                return (
                    <AppLink
                        key={routeName}
                        href={route(routeName)}
                        routeName={routeName}
                        aria-current={active ? 'page' : undefined}
                        className={`inline-flex min-h-[44px] items-center gap-2 rounded-t border-b-2 px-1 text-sm font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                            active ? 'border-primary text-primary' : 'border-transparent text-muted hover:text-ink'
                        }`}
                    >
                        {label}
                        {pending > 0 && (
                            <>
                                {' '}
                                <span className="rounded-full bg-primary-soft px-2 text-xs leading-5 tabular-nums text-primary-dark">
                                    {pending}<span className="sr-only"> menunggu</span>
                                </span>
                            </>
                        )}
                    </AppLink>
                );
            })}
        </nav>
    );
}

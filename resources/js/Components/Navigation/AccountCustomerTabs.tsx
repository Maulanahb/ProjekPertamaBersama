import { usePage } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';

export default function AccountCustomerTabs({
    active,
}: {
    active: 'users' | 'customers';
}) {
    const { auth } = usePage().props;

    if (!auth.permissions['admin.users.manage']) {
        return null;
    }

    const tabs = [
        {
            key: 'users' as const,
            label: 'Kelola Akun',
            icon: 'users',
            href: route('admin.users.index'),
            routeName: 'admin.users.index',
        },
        {
            key: 'customers' as const,
            label: 'Rumah Sakit (Klien)',
            icon: 'user',
            href: route('customers.index'),
            routeName: 'customers.index',
        },
    ];

    return (
        <nav
            aria-label="Navigasi Akun dan Rumah Sakit"
            className="mb-5 flex overflow-x-auto border-b border-line"
        >
            {tabs.map((tab) => {
                const isActive = active === tab.key;
                return (
                    <AppLink
                        key={tab.key}
                        href={tab.href}
                        routeName={tab.routeName}
                        aria-current={isActive ? 'page' : undefined}
                        className={`relative inline-flex shrink-0 items-center gap-2 whitespace-nowrap px-4 py-2.5 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                            isActive
                                ? 'text-primary after:absolute after:inset-x-0 after:bottom-0 after:border-b-[3px] after:border-primary after:content-[""]'
                                : 'text-muted hover:text-ink'
                        }`}
                    >
                        <Icon name={tab.icon} className="h-4 w-4" />
                        <span>{tab.label}</span>
                    </AppLink>
                );
            })}
        </nav>
    );
}

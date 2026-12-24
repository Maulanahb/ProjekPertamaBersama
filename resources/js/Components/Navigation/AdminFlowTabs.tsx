import { usePage } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import type { AdminFlowCounts } from '@/types/inertia';

type FlowTabKey = keyof AdminFlowCounts;

interface FlowTabItem {
    key: FlowTabKey;
    step: number;
    label: string;
    href: string;
    routeName: string;
}

const FLOW_TABS: FlowTabItem[] = [
    { key: 'po_masuk', step: 1, label: 'PO Masuk', href: '/order-intakes', routeName: 'order-intakes.index' },
    { key: 'belanja', step: 2, label: 'Belanja', href: '/shopping-list', routeName: 'shopping-list.index' },
    { key: 'timbang', step: 3, label: 'Timbang', href: '/supply-orders?tab=timbang', routeName: 'supply-orders.index' },
    { key: 'nota', step: 4, label: 'Nota', href: '/supply-orders?tab=nota', routeName: 'supply-orders.index' },
    { key: 'invoice', step: 5, label: 'Invoice', href: '/monthly-invoices', routeName: 'monthly-invoices.index' },
];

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
        if (tabParam === 'timbang') return 'timbang';
        if (orderStatus === 'delivered') return 'nota';
        if (orderStatus === 'confirmed' || orderStatus === 'preparing') return 'timbang';
        const statusParam = params.get('status');
        if (statusParam === 'delivered') return 'nota';
        if (statusParam === 'confirmed' || statusParam === 'preparing') return 'timbang';
    }

    return null;
}

export function isAdminFlowRoute(url: string): boolean {
    const path = url.split('?')[0] ?? '';
    return (
        path === '/dashboard' ||
        path.startsWith('/admin/dashboard') ||
        path.startsWith('/admin/margin') ||
        path.startsWith('/order-intakes') ||
        path.startsWith('/shopping-list') ||
        path.startsWith('/supply-orders') ||
        path.startsWith('/monthly-invoices')
    );
}

export default function AdminFlowTabs() {
    const { url, props } = usePage();
    const { auth, adminFlowCounts } = props;

    if (auth.user?.role !== 'admin' || !isAdminFlowRoute(url)) {
        return null;
    }

    const path = url.split('?')[0] ?? '';
    const isDashboard =
        path === '/dashboard' ||
        path.startsWith('/admin/dashboard') ||
        path.startsWith('/admin/margin');

    const orderStatus = (props as { order?: { status?: string } }).order?.status;
    const activeKey = resolveActiveTab(url, orderStatus);
    const counts: AdminFlowCounts = adminFlowCounts ?? {
        po_masuk: 0,
        belanja: 0,
        timbang: 0,
        nota: 0,
        invoice: 0,
    };

    // Tombol Lanjutkan di Beranda hanya memilih dari PO Masuk, Belanja, Timbang; jika semua 0 arahkan ke Nota.
    const nextTarget: FlowTabItem =
        (['po_masuk', 'belanja', 'timbang'] as const)
            .map((key) => FLOW_TABS.find((t) => t.key === key)!)
            .find((t) => counts[t.key] > 0) ?? FLOW_TABS.find((t) => t.key === 'nota')!;

    return (
        <nav
            aria-label="Alur kerja utama Admin"
            className="mb-5 flex flex-col gap-2.5 rounded-2xl border border-line bg-white p-2.5 shadow-[0_1px_2px_rgba(15,23,42,0.03)] sm:flex-row sm:items-center sm:justify-between print:hidden"
        >
            <div className="flex min-w-0 items-center gap-1.5 overflow-x-auto pb-0.5 sm:pb-0 [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                {FLOW_TABS.map((tab) => {
                    const active = activeKey === tab.key;
                    const count = counts[tab.key];
                    return (
                        <AppLink
                            key={tab.key}
                            href={tab.href}
                            routeName={tab.routeName}
                            aria-current={active ? 'page' : undefined}
                            className={`inline-flex min-h-[40px] shrink-0 items-center gap-2 whitespace-nowrap rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                active
                                    ? 'bg-primary text-white shadow-sm'
                                    : 'bg-[#F5F7FA] text-ink hover:bg-[#E4EDF9] hover:text-[#24457A]'
                            }`}
                        >
                            <span
                                className={`inline-flex h-5 w-5 items-center justify-center rounded-full text-[11px] font-bold tabular-nums ${
                                    active
                                        ? 'bg-white/20 text-white'
                                        : 'bg-white text-muted'
                                }`}
                            >
                                {tab.step}
                            </span>
                            <span>{tab.label}</span>
                            <span
                                data-flow-count={tab.key}
                                className={`inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-[11px] font-bold tabular-nums ${
                                    active
                                        ? 'bg-white text-primary'
                                        : count > 0
                                          ? 'bg-[#E4EDF9] text-[#24457A]'
                                          : 'bg-white/80 text-muted'
                                }`}
                            >
                                {count}
                            </span>
                        </AppLink>
                    );
                })}
            </div>

            {isDashboard && (
                <AppLink
                    href={nextTarget.href}
                    routeName={nextTarget.routeName}
                    className="inline-flex min-h-[40px] shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-full bg-primary px-4 py-1.5 text-xs font-semibold text-white transition-colors duration-150 hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                >
                    <span>{`Lanjutkan: ${nextTarget.label}`}</span>
                    <Icon name="arrow-right" className="h-3.5 w-3.5" />
                </AppLink>
            )}
        </nav>
    );
}

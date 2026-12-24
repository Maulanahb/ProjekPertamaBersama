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
    scopeTitle: string;
}

function buildFlowTabs(
    dateShort: string,
    billingPeriod: string | undefined,
    periodFull: string,
): FlowTabItem[] {
    const invoiceHref = billingPeriod
        ? `/monthly-invoices?billing_period=${encodeURIComponent(billingPeriod)}`
        : '/monthly-invoices';

    return [
        {
            key: 'po_masuk',
            step: 1,
            label: 'PO Masuk',
            href: '/order-intakes',
            routeName: 'order-intakes.index',
            scopeTitle: 'Semua PO yang perlu ditinjau',
        },
        {
            key: 'belanja',
            step: 2,
            label: 'Belanja',
            href: '/shopping-list',
            routeName: 'shopping-list.index',
            scopeTitle: `PO terjadwal kirim hari ini (${dateShort})`,
        },
        {
            key: 'timbang',
            step: 3,
            label: 'Timbang',
            href: '/supply-orders?tab=timbang',
            routeName: 'supply-orders.index',
            scopeTitle: 'Semua pesanan menunggu timbang dan kirim',
        },
        {
            key: 'nota',
            step: 4,
            label: 'Nota',
            href: '/supply-orders?tab=nota',
            routeName: 'supply-orders.index',
            scopeTitle: `Nota terkirim realisasi hari ini (${dateShort})`,
        },
        {
            key: 'invoice',
            step: 5,
            label: 'Invoice',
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
    const { auth, app, adminFlowCounts } = props;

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

    const dateShort = app.operationalDateShort;
    const periodFull = app.operationalPeriodFull ?? app.operationalPeriodLabel ?? 'bulan berjalan';
    const flowTabs = buildFlowTabs(dateShort, app.operationalPeriod, periodFull);

    // Tombol Lanjutkan di Beranda hanya memilih dari PO Masuk, Belanja, Timbang; jika semua 0 arahkan ke Nota.
    const nextTarget: FlowTabItem =
        (['po_masuk', 'belanja', 'timbang'] as const)
            .map((key) => flowTabs.find((t) => t.key === key)!)
            .find((t) => counts[t.key] > 0) ?? flowTabs.find((t) => t.key === 'nota')!;

    return (
        <nav
            aria-label="Alur kerja utama Admin"
            className="mb-5 rounded-2xl border border-line bg-white p-2.5 shadow-[0_1px_2px_rgba(15,23,42,0.03)] print:hidden"
        >
            <div className="flex flex-col gap-2.5 xl:flex-row xl:items-center xl:justify-between">
                <div className="flex min-w-0 flex-wrap items-center gap-1.5">
                    {flowTabs.map((tab) => {
                        const active = activeKey === tab.key;
                        const count = counts[tab.key];
                        return (
                            <AppLink
                                key={tab.key}
                                href={tab.href}
                                routeName={tab.routeName}
                                title={tab.scopeTitle}
                                aria-label={`${tab.label}: ${count} (${tab.scopeTitle})`}
                                aria-current={active ? 'page' : undefined}
                                className={`inline-flex min-h-11 grow items-center justify-center gap-1 whitespace-nowrap rounded-full border px-2 py-1.5 text-xs font-semibold transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary sm:min-h-10 sm:grow-0 sm:gap-2 xl:px-3.5 ${
                                    active
                                        ? 'border-primary bg-primary text-white shadow-sm'
                                        : 'border-transparent bg-[#F5F7FA] text-ink hover:bg-[#E4EDF9] hover:text-[#24457A]'
                                }`}
                            >
                                <span
                                    aria-hidden="true"
                                    className={`hidden h-5 w-5 items-center justify-center rounded-full text-[11px] font-bold tabular-nums sm:inline-flex ${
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
            </div>

            <p className="mt-2 border-t border-line/70 px-1.5 pt-1.5 text-[11px] leading-snug text-muted">
                {`PO Masuk dan Timbang mencakup seluruh antrean. Belanja dan Nota untuk ${dateShort}. Invoice menghitung nota RS aktif yang siap ditagih pada ${periodFull}.`}
            </p>
        </nav>
    );
}

import type { CSSProperties } from 'react';
import ActionQueueCard from '@/Components/Dashboard/ActionQueueCard';
import type { ActionQueueItem, SpendAnalytics } from '@/Components/Dashboard/types';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatSourceType, getSupplyOrderStatus } from '@/lib/statuses';
import { formatCompactDate, formatDecimal, formatRupiah } from '@/lib/units';

interface Props {
    customer: {
        id: number;
        name: string;
        city?: string | null;
        address?: string | null;
        payment_term_days: number;
        preferred_intake_channel: string;
    };
    stats: {
        active_orders: number;
        delivered_orders: number;
        draft_intakes?: number;
        pending_intakes: number;
        unpaid_invoices_total: number;
    };
    actionQueue?: ActionQueueItem[];
    spendAnalytics?: SpendAnalytics | null;
    recentOrders: Array<{
        id: number;
        order_number: string;
        nota_number: string | null;
        nota_category?: string | null;
        external_po_number: string | null;
        source_type: string;
        order_date: string;
        delivery_date: string;
        status: string;
        items_count: number;
        total_sell_amount: number;
        monthly_invoice_id: number | null;
        invoice_number: string | null;
    }>;
    draftIntakes?: Array<{
        id: number;
        source_type: string;
        parser_engine?: string | null;
        external_po_number: string | null;
        delivery_date: string | null;
        original_filename: string | null;
        items_count: number;
        created_at: string | null;
    }>;
    pendingIntakes: Array<{
        id: number;
        source_type: string;
        external_po_number: string | null;
        delivery_date: string | null;
        original_filename: string | null;
        created_at: string | null;
    }>;
}

export default function CustomerPortalDashboard({ customer, stats, actionQueue = [], spendAnalytics, recentOrders, draftIntakes = [], pendingIntakes }: Props) {
    const safeActionQueue = Array.isArray(actionQueue) ? actionQueue : [];
    const queuedDraftIds = new Set(
        safeActionQueue
            .filter((item) => item.id.startsWith('portal-draft-'))
            .map((item) => Number(item.id.replace('portal-draft-', ''))),
    );
    const queuedPendingIds = new Set(
        safeActionQueue
            .filter((item) => item.id.startsWith('portal-pending-'))
            .map((item) => Number(item.id.replace('portal-pending-', ''))),
    );
    const remainingDraftIntakes = draftIntakes.filter((it) => !queuedDraftIds.has(it.id));
    const remainingPendingIntakes = pendingIntakes.filter((it) => !queuedPendingIds.has(it.id));

    return (
        <ErpLayout title={`Portal ${customer.name}`}>
            <PageHeader
                eyebrow={`Portal Klien RS · ${customer.city ?? 'Jawa Timur & Bali'}`}
                title={customer.name}
                subtitle="Kirim PO (PDF, foto, teks WA, atau Excel) dan pantau status kirim serta nota di satu tempat."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href="/portal/catalog"
                            routeName="portal.catalog"
                            className="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-outline bg-white px-4 py-2 text-xs font-semibold text-ink shadow-card transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                        >
                            <Icon name="package" className="h-4 w-4 text-muted" />
                            <span>Daftar Harga Jual</span>
                        </AppLink>
                        <AppLink
                            href="/portal/orders/create"
                            routeName="portal.orders.create"
                            className="inline-flex min-h-10 items-center gap-2 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white shadow-card transition-colors hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                        >
                            <Icon name="plus" className="h-4 w-4" />
                            <span>Kirim Pesanan Baru</span>
                        </AppLink>
                    </div>
                }
            />

            <dl className="mb-6 grid gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
                <div className="bento-card p-4">
                    <dt className="truncate text-xs font-semibold uppercase tracking-wider text-muted">Pesanan Aktif</dt>
                    <dd className="mt-1.5 text-2xl font-bold text-mas-green tabular-nums">{stats.active_orders}</dd>
                    <dd className="mt-0.5 text-xs text-muted">Sedang diproses / disiapkan</dd>
                </div>
                <div className="bento-card p-4">
                    <dt className="truncate text-xs font-semibold uppercase tracking-wider text-muted" title="PO menunggu verifikasi Admin PT MAS">Menunggu Verifikasi</dt>
                    <dd className="mt-1.5 text-2xl font-bold text-amber-600 tabular-nums">{stats.pending_intakes}</dd>
                    <dd className="mt-0.5 text-xs text-muted">Oleh admin PT MAS · PDF/foto/WA/Excel</dd>
                </div>
                <div className="bento-card p-4">
                    <dt className="truncate text-xs font-semibold uppercase tracking-wider text-muted">Pengiriman Selesai</dt>
                    <dd className="mt-1.5 text-2xl font-bold text-mas-green-dark tabular-nums">{stats.delivered_orders}</dd>
                    <dd className="mt-0.5 text-xs text-muted">Nota pengiriman tersedia</dd>
                </div>
                <div className="bento-card p-4">
                    <dt className="truncate text-xs font-semibold uppercase tracking-wider text-muted">Tagihan Berjalan</dt>
                    <dd className="mt-1.5 text-xl font-bold text-ink tabular-nums">{formatRupiah(stats.unpaid_invoices_total)}</dd>
                    <dd className="mt-1 flex flex-wrap items-center justify-between gap-2">
                        <span className="text-xs text-muted" title="TOP: Term of Payment (batas waktu pembayaran)">{`Termin pembayaran TOP ${customer.payment_term_days} hari`}</span>
                        <AppLink
                            href="/portal/invoices"
                            routeName="portal.invoices.index"
                            className="inline-flex min-h-7 items-center gap-1 text-xs font-semibold text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                        >
                            <span>Lihat Invoice</span>
                            <Icon name="arrow-right" className="h-3 w-3" />
                        </AppLink>
                    </dd>
                </div>
            </dl>

            <ActionQueueCard
                items={actionQueue}
                title="Perlu Tindak Lanjut"
                subtitle="Ringkasan invoice jatuh tempo dan draf pesanan rumah sakit Anda."
            />

            {spendAnalytics && (
                <section
                    aria-label={`Ringkasan belanja ${spendAnalytics.period_label}`}
                    className="bento-card mb-6 grid grid-cols-1 gap-4 p-4 sm:p-5 lg:grid-cols-2"
                >
                    <div className="min-w-0 space-y-2">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-sm font-semibold text-ink">
                                {`Realisasi Belanja · ${spendAnalytics.period_label}`}
                            </h2>
                            {spendAnalytics.mom_change_pct !== null && (
                                <Badge variant={spendAnalytics.mom_change_pct > 0 ? 'info' : 'success'}>
                                    {`${spendAnalytics.mom_change_pct > 0 ? '+' : ''}${formatDecimal(spendAnalytics.mom_change_pct, 1)}% vs ${spendAnalytics.previous_period_label}`}
                                </Badge>
                            )}
                        </div>
                        <p className="text-2xl font-bold text-ink tabular-nums">
                            {formatRupiah(spendAnalytics.current_spend)}
                        </p>
                        <p className="text-xs text-muted tabular-nums">
                            {`${spendAnalytics.current_orders_count} nota selesai · ${spendAnalytics.previous_period_label}: ${formatRupiah(spendAnalytics.previous_spend)} (${spendAnalytics.previous_orders_count} nota)`}
                        </p>
                        <div className="flex flex-wrap gap-2 pt-1 text-xs">
                            {spendAnalytics.overdue_count > 0 && (
                                <Badge variant="danger">
                                    {`${spendAnalytics.overdue_count} lewat jatuh tempo (${formatRupiah(spendAnalytics.overdue_total)})`}
                                </Badge>
                            )}
                            {spendAnalytics.due_soon_count > 0 && (
                                <Badge variant="warning">
                                    {`${spendAnalytics.due_soon_count} segera jatuh tempo (${formatRupiah(spendAnalytics.due_soon_total)})`}
                                </Badge>
                            )}
                            {spendAnalytics.nearest_due_date && (
                                <span className="self-center text-muted tabular-nums">
                                    {`Terdekat: ${spendAnalytics.nearest_due_invoice_number ?? 'Invoice'} (${formatCompactDate(spendAnalytics.nearest_due_date)})`}
                                </span>
                            )}
                        </div>
                    </div>

                    <div className="min-w-0">
                        <h3 className="mb-2 text-xs font-semibold uppercase tracking-wider text-muted">
                            Kategori Belanja Teratas
                        </h3>
                        {spendAnalytics.top_categories.length === 0 ? (
                            <p className="py-4 text-xs text-muted">
                                Belum ada transaksi selesai pada periode ini.
                            </p>
                        ) : (
                            <ul className="space-y-2">
                                {spendAnalytics.top_categories.map((cat) => (
                                    <li key={cat.category} className="space-y-1">
                                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs tabular-nums">
                                            <span className="font-medium text-ink">{cat.category}</span>
                                            <span className="text-muted">
                                                <strong className="font-semibold text-ink">{formatRupiah(cat.total_spend)}</strong>
                                                {` · ${formatDecimal(cat.share_pct, 1)}%`}
                                            </span>
                                        </div>
                                        <progress
                                            className="mas-progress h-1.5 w-full"
                                            max={100}
                                            value={Math.min(Math.max(cat.share_pct, 0), 100)}
                                            aria-label={`Porsi belanja ${cat.category}`}
                                            style={{ '--progress-bar-fill': '#15803D', '--progress-bar-track': '#ECEEF1' } as CSSProperties}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </section>
            )}

            {remainingDraftIntakes.length > 0 && (
                <div className="mb-6 rounded-card border border-emerald-200/90 bg-emerald-50/35 p-4 shadow-card">
                    <div className="mb-2 flex items-center gap-2 text-sm font-semibold text-mas-green-dark">
                        <Icon name="pencil" className="h-4 w-4 text-mas-green" />
                        <span>{`Periksa Ulang Draf PO (${remainingDraftIntakes.length})`}</span>
                    </div>
                    <p className="mb-3 text-xs text-mas-green-dark/80">
                        Periksa &amp; revisi tabel hasil baca otomatis lalu klik Konfirmasi agar pesanan resmi masuk ke antrean PT MAS.
                    </p>
                    <div className="grid gap-2.5 sm:grid-cols-2">
                        {remainingDraftIntakes.map((it) => (
                            <AppLink
                                key={it.id}
                                href={route('portal.intakes.review', it.id)}
                                routeName="portal.intakes.review"
                                className="bento-interactive min-h-10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-white px-3.5 py-2.5 text-xs shadow-card hover:border-emerald-300"
                            >
                                <div className="min-w-0 flex-1">
                                    <span className="font-semibold text-ink tabular-nums">{it.external_po_number || `Draf #${it.id}`}</span>
                                    <span className="ml-2 break-words text-muted [overflow-wrap:anywhere]">
                                        {`${it.original_filename || formatSourceType(it.source_type)} · ${it.items_count} item`}
                                    </span>
                                </div>
                                <span className="inline-flex shrink-0 items-center gap-1 rounded-full border border-outline bg-white px-3 py-1 text-xs font-semibold text-ink">
                                    Periksa PO
                                </span>
                            </AppLink>
                        ))}
                    </div>
                </div>
            )}

            {remainingPendingIntakes.length > 0 && (
                <div className="mb-6 rounded-card border border-amber-200/90 bg-amber-50/40 p-4 shadow-card">
                    <div className="mb-2.5 flex items-center gap-2 text-sm font-semibold text-amber-900">
                        <Icon name="clock" className="h-4 w-4 text-amber-600" />
                        <span>{`Dokumen PO Sedang Diverifikasi Admin PT MAS (${remainingPendingIntakes.length})`}</span>
                    </div>
                    <div className="grid gap-2.5 sm:grid-cols-2">
                        {remainingPendingIntakes.map((it) => (
                            <AppLink
                                key={it.id}
                                href={route('portal.intakes.review', it.id)}
                                routeName="portal.intakes.review"
                                className="bento-interactive min-h-10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200/90 bg-white px-3.5 py-2.5 text-xs shadow-card hover:border-amber-300"
                            >
                                <div className="min-w-0 flex-1">
                                    <span className="font-semibold text-ink tabular-nums">{it.external_po_number || `Draf #${it.id}`}</span>
                                    <span className="ml-2 break-words text-muted [overflow-wrap:anywhere]">{it.original_filename || formatSourceType(it.source_type)}</span>
                                </div>
                                <Badge variant="warning">Lihat Status</Badge>
                            </AppLink>
                        ))}
                    </div>
                </div>
            )}

            <div className="bento-card overflow-hidden">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-4">
                    <h2 className="text-base font-semibold text-ink">Pesanan &amp; Nota Terbaru</h2>
                    <AppLink
                        href="/portal/orders"
                        routeName="portal.orders.index"
                        className="min-h-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 inline-flex items-center text-xs font-semibold text-mas-green hover:underline"
                    >
                        Lihat Semua Pesanan
                    </AppLink>
                </div>

                {/* Mobile cards (< md) */}
                <div className="divide-y divide-line md:hidden">
                    {recentOrders.length === 0 ? (
                        <p className="px-4 py-8 text-center text-sm text-muted">
                            Belum ada riwayat pesanan. Klik &ldquo;Kirim Pesanan Baru&rdquo; untuk memulai.
                        </p>
                    ) : (
                        recentOrders.map((order) => {
                            const meta = getSupplyOrderStatus(order.status);
                            return (
                                <div key={order.id} className="space-y-2.5 p-4 text-xs">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="font-semibold text-ink tabular-nums">{order.order_number}</p>
                                            {order.nota_number && (
                                                <p className="text-mas-green tabular-nums">{`Nota: ${order.nota_number}`}</p>
                                            )}
                                            <p className="mt-0.5 text-muted tabular-nums">
                                                {`PO: ${order.external_po_number?.trim() || '-'} · Kirim ${formatCompactDate(order.delivery_date)}`}
                                            </p>
                                            {order.nota_category && (
                                                <div className="mt-1">
                                                    <Badge variant="info">{order.nota_category}</Badge>
                                                </div>
                                            )}
                                        </div>
                                        <Badge variant={meta.variant}>{meta.label}</Badge>
                                    </div>
                                    <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                                        <span className="text-sm font-semibold text-ink tabular-nums">
                                            {formatRupiah(order.total_sell_amount)}
                                        </span>
                                        <AppLink
                                            href={`/portal/orders/${order.id}`}
                                            routeName="portal.orders.show"
                                            className="inline-flex min-h-9 items-center gap-1 rounded-full border border-outline bg-white px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                        >
                                            Lihat Detail
                                        </AppLink>
                                    </div>
                                </div>
                            );
                        })
                    )}
                </div>

                {/* Desktop table (>= md) */}
                <div role="region" aria-label="Pesanan dan nota terbaru" tabIndex={0} className="hidden overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 md:block">
                    <table className="w-full min-w-[700px] text-left text-sm">
                        <thead className="border-b border-line bg-surface-low/70 text-xs font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th scope="col" className="px-4 py-3">Pesanan / Nota</th>
                                <th scope="col" className="px-4 py-3">No. PO RS</th>
                                <th scope="col" className="px-4 py-3">Tgl Kirim</th>
                                <th scope="col" className="px-4 py-3 text-right">Total Harga Jual</th>
                                <th scope="col" className="px-4 py-3">Status</th>
                                <th scope="col" className="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {recentOrders.length === 0 ? (
                                <tr>
                                    <td colSpan={6} className="px-4 py-8 text-center text-sm text-muted">
                                        Belum ada riwayat pesanan. Klik &ldquo;Kirim Pesanan Baru&rdquo; untuk memulai.
                                    </td>
                                </tr>
                            ) : (
                                recentOrders.map((order) => {
                                    const meta = getSupplyOrderStatus(order.status);
                                    return (
                                        <tr key={order.id} className="hover:bg-surface-low/50">
                                            <td className="px-4 py-3">
                                                <div className="text-xs font-semibold text-ink tabular-nums">{order.order_number}</div>
                                                {order.nota_number && (
                                                    <div className="text-xs text-mas-green tabular-nums">{`Nota: ${order.nota_number}`}</div>
                                                )}
                                                {order.nota_category && (
                                                    <div className="mt-1">
                                                        <Badge variant="info">{order.nota_category}</Badge>
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted tabular-nums">{order.external_po_number?.trim() || '-'}</td>
                                            <td className="px-4 py-3 text-xs tabular-nums">{formatCompactDate(order.delivery_date)}</td>
                                            <td className="px-4 py-3 text-right font-semibold tabular-nums">
                                                {formatRupiah(order.total_sell_amount)}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge variant={meta.variant}>{meta.label}</Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <AppLink
                                                    href={`/portal/orders/${order.id}`}
                                                    routeName="portal.orders.show"
                                                    className="inline-flex min-h-8 items-center gap-1 rounded-full border border-outline bg-white px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                                >
                                                    Lihat Detail
                                                </AppLink>
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </ErpLayout>
    );
}

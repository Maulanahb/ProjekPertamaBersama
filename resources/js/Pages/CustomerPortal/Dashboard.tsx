import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatSourceType, getSupplyOrderStatus } from '@/lib/statuses';
import { formatCompactDate, formatRupiah } from '@/lib/units';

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

export default function CustomerPortalDashboard({ customer, stats, recentOrders, draftIntakes = [], pendingIntakes }: Props) {
    return (
        <ErpLayout title={`Portal ${customer.name}`}>
            <PageHeader
                eyebrow={`Portal Klien Rumah Sakit · PT MAS (${customer.city ?? 'Jawa Timur & Bali'})`}
                title={customer.name}
                subtitle="Kirim pesanan dengan format yang biasa digunakan RS Anda (PDF, foto, teks WA, atau Excel) dan pantau status kirim serta Nota/Invoice di satu tempat."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href="/portal/catalog"
                            routeName="portal.catalog"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-outline bg-white px-3.5 py-2 text-sm font-semibold text-ink hover:bg-slate-50"
                        >
                            <Icon name="package" className="h-4 w-4 text-slate-500" />
                            <span>Daftar Harga Jual</span>
                        </AppLink>
                        <AppLink
                            href="/portal/orders/create"
                            routeName="portal.orders.create"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white hover:bg-primary-dark"
                        >
                            <Icon name="plus" className="h-4 w-4" />
                            <span>Kirim Pesanan Baru</span>
                        </AppLink>
                    </div>
                }
            />

            <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Pesanan Aktif</p>
                    <p className="mt-1 text-2xl font-bold text-mas-green tabular-nums">{stats.active_orders}</p>
                    <p className="mt-0.5 text-xs text-muted">Sedang diproses / disiapkan</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted" title="PO: Pesanan Pembelian">PO Menunggu Ditinjau</p>
                    <p className="mt-1 text-2xl font-bold text-amber-600 tabular-nums">{stats.pending_intakes}</p>
                    <p className="mt-0.5 text-xs text-muted">Unggahan PDF/foto/WA/Excel</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Pengiriman Selesai</p>
                    <p className="mt-1 text-2xl font-bold text-emerald-600 tabular-nums">{stats.delivered_orders}</p>
                    <p className="mt-0.5 text-xs text-muted">Nota pengiriman tersedia</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Tagihan Berjalan</p>
                    <p className="mt-1 text-xl font-bold text-ink tabular-nums">{formatRupiah(stats.unpaid_invoices_total)}</p>
                    <div className="mt-1 flex flex-wrap items-center justify-between gap-2">
                        <p className="text-xs text-muted" title="TOP: Term of Payment (batas waktu pembayaran)">{`Termin pembayaran TOP ${customer.payment_term_days} hari`}</p>
                        <AppLink
                            href="/portal/invoices"
                            routeName="portal.invoices.index"
                            className="inline-flex min-h-7 items-center gap-1 text-xs font-semibold text-blue-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            <span>Lihat Invoice</span>
                            <Icon name="arrow-right" className="h-3 w-3" />
                        </AppLink>
                    </div>
                </div>
            </div>

            {draftIntakes.length > 0 && (
                <div className="mb-6 rounded-xl border border-primary bg-blue-50/70 p-4">
                    <div className="mb-2 flex items-center gap-2 text-sm font-bold text-blue-950">
                        <Icon name="pencil" className="h-4 w-4 text-mas-green" />
                        <span>{`Periksa Ulang Draf PO (${draftIntakes.length})`}</span>
                    </div>
                    <p className="mb-3 text-xs text-mas-green-dark/80">
                        Periksa &amp; revisi tabel hasil baca otomatis lalu klik Konfirmasi agar pesanan resmi masuk ke antrean PT MAS.
                    </p>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {draftIntakes.map((it) => (
                            <AppLink
                                key={it.id}
                                href={route('portal.intakes.review', it.id)}
                                routeName="portal.intakes.review"
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 flex items-center justify-between rounded-lg border border-primary bg-white px-3.5 py-2.5 text-xs transition hover:border-primary-dark"
                            >
                                <div>
                                    <span className="font-mono font-semibold text-ink">{it.external_po_number || `Draf #${it.id}`}</span>
                                    <span className="ml-2 text-muted">
                                        {`${it.original_filename || formatSourceType(it.source_type)} · ${it.items_count} item`}
                                    </span>
                                </div>
                                <span className="inline-flex items-center gap-1 rounded-md border border-outline bg-white px-2.5 py-1 text-[11px] font-semibold text-ink">
                                    Periksa PO
                                </span>
                            </AppLink>
                        ))}
                    </div>
                </div>
            )}

            {pendingIntakes.length > 0 && (
                <div className="mb-6 rounded-xl border border-amber-700 bg-amber-50/70 p-4">
                    <div className="mb-2 flex items-center gap-2 text-sm font-bold text-amber-900">
                        <Icon name="clock" className="h-4 w-4 text-amber-600" />
                        <span>{`Dokumen PO Sedang Diverifikasi Admin PT MAS (${pendingIntakes.length})`}</span>
                    </div>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {pendingIntakes.map((it) => (
                            <AppLink
                                key={it.id}
                                href={route('portal.intakes.review', it.id)}
                                routeName="portal.intakes.review"
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 flex items-center justify-between rounded-lg border border-amber-700 bg-white px-3 py-2 text-xs transition hover:border-amber-900"
                            >
                                <div>
                                    <span className="font-mono font-semibold text-ink">{it.external_po_number || `Draf #${it.id}`}</span>
                                    <span className="ml-2 text-muted">{it.original_filename || formatSourceType(it.source_type)}</span>
                                </div>
                                <Badge variant="warning">Lihat Status</Badge>
                            </AppLink>
                        ))}
                    </div>
                </div>
            )}

            <div className="rounded-xl border border-line bg-white">
                <div className="flex items-center justify-between border-b border-line px-5 py-4">
                    <h2 className="text-base font-bold text-ink">Pesanan &amp; Nota Terbaru</h2>
                    <AppLink
                        href="/portal/orders"
                        routeName="portal.orders.index"
                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center text-xs font-semibold text-mas-green hover:underline"
                    >
                        Lihat Semua Pesanan
                    </AppLink>
                </div>
                <div role="region" aria-label="Pesanan dan nota terbaru" tabIndex={0} className="overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                    <table className="w-full min-w-[700px] text-left text-sm">
                        <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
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
                                        <tr key={order.id} className="hover:bg-slate-50/70">
                                            <td className="px-4 py-3">
                                                <div className="font-mono text-xs font-bold text-ink">{order.order_number}</div>
                                                {order.nota_number && (
                                                    <div className="font-mono text-[11px] text-mas-green">{`Nota: ${order.nota_number}`}</div>
                                                )}
                                                {order.nota_category && (
                                                    <div className="mt-1">
                                                        <Badge variant="info">{order.nota_category}</Badge>
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs text-muted">{order.external_po_number?.trim() || '-'}</td>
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
                                                    className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1 rounded-lg border border-outline bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50"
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

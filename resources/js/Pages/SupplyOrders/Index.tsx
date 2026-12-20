import { router } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { SupplyOrderSummaryRow } from '@/types/ptmas';

interface Props {
    orders: SupplyOrderSummaryRow[];
    canViewFinancials: boolean;
    filters: { status: string };
    stats: {
        pending: number;
        confirmed: number;
        delivered: number;
        unbilled_nota: number;
    };
}

const STATUS_META: Record<string, { label: string; variant: BadgeVariant }> = {
    pending: { label: 'Menunggu Konfirmasi', variant: 'warning' },
    confirmed: { label: 'Siap Disiapkan', variant: 'info' },
    preparing: { label: 'Sedang Ditimbang', variant: 'info' },
    delivered: { label: 'Terkirim', variant: 'success' },
    cancelled: { label: 'Dibatalkan', variant: 'danger' },
};

function formatRupiah(value: number): string {
    return 'Rp ' + Math.round(value).toLocaleString('id-ID');
}

export default function SupplyOrdersIndex({ orders, canViewFinancials, filters, stats }: Props) {
    return (
        <ErpLayout title={canViewFinancials ? 'Order & Nota Kirim RS' : 'Antrean Kirim RS'}>
            <PageHeader
                eyebrow={canViewFinancials ? 'Database Order Terpadu PT MAS' : 'Fulfillment Gudang PT MAS'}
                title={canViewFinancials ? 'Order & Nota Pengiriman Rumah Sakit' : 'Antrean Persiapan & Pengiriman RS'}
                subtitle={
                    canViewFinancials
                        ? 'Seluruh PO dari PDF, foto, WA, Excel, dan Portal RS bermuara di sini — 1 klik cetak Nota harian dan siap direkap ke Invoice akhir bulan.'
                        : 'Input timbang aktual (kg/satuan) dan cetak surat jalan tanpa akses perubahan harga.'
                }
                actions={
                    canViewFinancials ? (
                        <div className="flex items-center gap-2">
                            <AppLink
                                href="/order-intakes"
                                routeName="order-intakes.index"
                                className="inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                            >
                                <Icon name="inbox" className="h-4 w-4" />
                                Intake PO Masuk
                            </AppLink>
                            <AppLink
                                href="/monthly-invoices"
                                routeName="monthly-invoices.index"
                                className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                            >
                                <Icon name="file" className="h-4 w-4" />
                                Rekap Invoice ({stats.unbilled_nota} Nota)
                            </AppLink>
                        </div>
                    ) : null
                }
            />

            <div className="mb-6 grid gap-4 sm:grid-cols-4">
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Menunggu Konfirmasi</p>
                    <p className="mt-1 text-2xl font-bold text-amber-600 tabular-nums">{stats.pending}</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Antrean Gudang</p>
                    <p className="mt-1 text-2xl font-bold text-blue-700 tabular-nums">{stats.confirmed}</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Sudah Terkirim</p>
                    <p className="mt-1 text-2xl font-bold text-emerald-600 tabular-nums">{stats.delivered}</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Nota Belum Di-Invoice</p>
                    <p className="mt-1 text-2xl font-bold text-ink tabular-nums">{stats.unbilled_nota}</p>
                </div>
            </div>

            <div className="rounded-xl border border-line bg-white">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3.5">
                    <h2 className="text-sm font-bold text-ink">Daftar Order Seragam ({orders.length})</h2>
                    <div className="flex flex-wrap gap-1.5">
                        {[
                            { key: '', label: 'Semua' },
                            { key: 'pending', label: 'Pending' },
                            { key: 'confirmed', label: 'Antrean Kirim' },
                            { key: 'delivered', label: 'Terkirim' },
                        ].map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => router.get('/supply-orders', tab.key ? { status: tab.key } : {}, { preserveState: true })}
                                className={`rounded-lg px-3 py-1.5 text-xs font-semibold ${
                                    filters.status === tab.key
                                        ? 'bg-blue-600 text-white'
                                        : 'border border-line bg-white text-slate-600 hover:bg-slate-50'
                                }`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full min-w-[820px] text-left text-sm">
                        <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th className="px-4 py-3">Order &amp; Nota</th>
                                <th className="px-4 py-3">Rumah Sakit</th>
                                <th className="px-4 py-3">Sumber / PO RS</th>
                                <th className="px-4 py-3">Tgl Kirim</th>
                                <th className="px-4 py-3 text-right">Item</th>
                                {canViewFinancials && <th className="px-4 py-3 text-right">Total Kontrak</th>}
                                {canViewFinancials && <th className="px-4 py-3 text-right">Est. Margin</th>}
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {orders.map((order) => {
                                const meta = STATUS_META[order.status] ?? { label: order.status, variant: 'neutral' as BadgeVariant };
                                return (
                                    <tr key={order.id} className="hover:bg-slate-50/70">
                                        <td className="px-4 py-3">
                                            <div className="font-mono text-xs font-bold text-ink">{order.order_number}</div>
                                            {order.has_pending_revision && <span className="text-xs font-semibold text-amber-800">Revisi menunggu</span>}
                                            {order.nota_number && (
                                                <div className="font-mono text-[11px] text-blue-700">{order.nota_number}</div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="font-semibold text-ink">{order.customer_name}</div>
                                            {order.customer_city && <div className="text-xs text-muted">{order.customer_city}</div>}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge variant="neutral">{order.source_type}</Badge>
                                            <div className="mt-1 font-mono text-[11px] text-muted">{order.external_po_number || '-'}</div>
                                        </td>
                                        <td className="px-4 py-3 text-xs tabular-nums">{order.delivery_date}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{order.items_count}</td>
                                        {canViewFinancials && (
                                            <td className="px-4 py-3 text-right font-mono text-xs font-semibold tabular-nums">
                                                {formatRupiah(order.total_sell_amount ?? 0)}
                                            </td>
                                        )}
                                        {canViewFinancials && (
                                            <td className="px-4 py-3 text-right font-mono text-xs font-semibold text-emerald-700 tabular-nums">
                                                {order.is_cost_complete === false || order.margin_amount === null || order.margin_amount === undefined
                                                    ? 'Belum lengkap'
                                                    : formatRupiah(order.margin_amount)}
                                            </td>
                                        )}
                                        <td className="px-4 py-3">
                                            <Badge variant={meta.variant}>{meta.label}</Badge>
                                            {order.invoice_number && (
                                                <div className="mt-1 font-mono text-[10px] text-emerald-700">{order.invoice_number}</div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex items-center justify-end gap-1.5">
                                                <AppLink
                                                    href={`/supply-orders/${order.id}`}
                                                    routeName="supply-orders.show"
                                                    className="rounded-lg border border-line bg-white px-2.5 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50"
                                                >
                                                    {canViewFinancials ? 'Detail' : 'Timbang'}
                                                </AppLink>
                                                {order.nota_number && (
                                                    <a
                                                        href={`/supply-orders/${order.id}/nota-pdf`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-blue-700"
                                                    >
                                                        <Icon name="printer" className="h-3.5 w-3.5" />
                                                        {canViewFinancials ? 'Nota' : 'SJ'}
                                                    </a>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </div>
        </ErpLayout>
    );
}

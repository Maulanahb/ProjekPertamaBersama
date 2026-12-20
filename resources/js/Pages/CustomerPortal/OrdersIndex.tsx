import AppLink from '@/Components/Navigation/AppLink';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { SupplyOrderSummaryRow } from '@/types/ptmas';

interface Props {
    customerName: string;
    orders: SupplyOrderSummaryRow[];
}

const STATUS_BADGE: Record<string, { label: string; variant: BadgeVariant }> = {
    pending: { label: 'Menunggu Konfirmasi', variant: 'warning' },
    confirmed: { label: 'Dikonfirmasi', variant: 'info' },
    preparing: { label: 'Disiapkan Gudang', variant: 'info' },
    delivered: { label: 'Terkirim', variant: 'success' },
    cancelled: { label: 'Dibatalkan', variant: 'danger' },
};

function formatRupiah(value: number): string {
    return 'Rp ' + Math.round(value).toLocaleString('id-ID');
}

export default function CustomerPortalOrdersIndex({ customerName, orders }: Props) {
    return (
        <ErpLayout title="Riwayat Pesanan & Nota">
            <PageHeader
                eyebrow={`Portal ${customerName}`}
                title="Riwayat Pesanan & Nota Pengiriman"
                subtitle="Pantau seluruh PO yang masuk dan unduh Nota pengiriman PT MAS kapan saja."
                actions={
                    <AppLink
                        href="/portal/orders/create"
                        routeName="portal.orders.create"
                        className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                    >
                        <Icon name="plus" className="h-4 w-4" />
                        Pesanan Baru
                    </AppLink>
                }
            />

            <div className="rounded-xl border border-line bg-white overflow-x-auto">
                <table className="w-full min-w-[740px] text-left text-sm">
                    <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th className="px-4 py-3">Order / Nota</th>
                            <th className="px-4 py-3">No. PO RS</th>
                            <th className="px-4 py-3">Tgl Kirim</th>
                            <th className="px-4 py-3 text-right">Item</th>
                            <th className="px-4 py-3 text-right">Total Kontrak</th>
                            <th className="px-4 py-3">Status</th>
                            <th className="px-4 py-3 text-right">Dokumen</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {orders.length === 0 ? (
                            <tr>
                                <td colSpan={7} className="px-4 py-8 text-center text-sm text-muted">
                                    Belum ada pesanan tercatat.
                                </td>
                            </tr>
                        ) : (
                            orders.map((order) => {
                                const meta = STATUS_BADGE[order.status] ?? { label: order.status, variant: 'neutral' as BadgeVariant };
                                return (
                                    <tr key={order.id} className="hover:bg-slate-50/70">
                                        <td className="px-4 py-3">
                                            <div className="font-mono text-xs font-bold text-ink">{order.order_number}</div>
                                            {order.nota_number && (
                                                <div className="font-mono text-[11px] text-blue-700">{order.nota_number}</div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-xs text-muted">{order.external_po_number || '-'}</td>
                                        <td className="px-4 py-3 text-xs tabular-nums">{order.delivery_date}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{order.items_count}</td>
                                        <td className="px-4 py-3 text-right font-mono font-semibold tabular-nums">
                                            {formatRupiah(order.total_sell_amount ?? 0)}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge variant={meta.variant}>{meta.label}</Badge>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex items-center justify-end gap-2">
                                                <AppLink
                                                    href={`/portal/orders/${order.id}`}
                                                    routeName="portal.orders.show"
                                                    className="rounded-lg border border-line bg-white px-2.5 py-1 text-xs font-semibold text-ink hover:bg-slate-50"
                                                >
                                                    Detail
                                                </AppLink>
                                                {order.status === 'delivered' && order.nota_number && (
                                                    <a
                                                        href={`/supply-orders/${order.id}/nota-pdf`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-blue-700"
                                                    >
                                                        <Icon name="printer" className="h-3.5 w-3.5" />
                                                        Nota PDF
                                                    </a>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })
                        )}
                    </tbody>
                </table>
            </div>
        </ErpLayout>
    );
}

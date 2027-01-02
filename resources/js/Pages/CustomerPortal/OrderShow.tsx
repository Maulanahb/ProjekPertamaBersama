import { usePage } from '@inertiajs/react';
import OrderRevision from '@/Components/Forms/OrderRevision';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getSupplyOrderStatus } from '@/lib/statuses';
import { formatCompactDate, formatDecimal, formatRupiah } from '@/lib/units';
import type { SupplyOrderItemDetail } from '@/types/ptmas';

interface Props {
    order: {
        id: number;
        order_number: string;
        nota_number: string | null;
        customer_name: string;
        external_po_number: string | null;
        source_type: string;
        order_date: string;
        delivery_date: string;
        status: string;
        total_sell_amount: number;
        notes?: string | null;
        invoice_number: string | null;
        nota_pdf_url: string | null;
        draft_nota_url: string | null;
        invoice_pdf_url: string | null;
        items: SupplyOrderItemDetail[];
    };
}

export default function CustomerPortalOrderShow({ order }: Props) {
    const fromDashboard = new URLSearchParams(usePage().url.split('?')[1]).get('from') === 'dashboard';
    const meta = getSupplyOrderStatus(order.status);
    return (
        <ErpLayout title={`Detail Pesanan ${order.order_number}`}>
            <PageHeader
                eyebrow={`Portal ${order.customer_name}`}
                title={`Pesanan ${order.order_number}`}
                subtitle={`Rencana Kirim: ${formatCompactDate(order.delivery_date)} · No. PO RS: ${order.external_po_number || '-'}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {(order.nota_pdf_url || order.draft_nota_url) && (
                            <a
                                href={order.nota_pdf_url ?? order.draft_nota_url ?? undefined}
                                target="_blank"
                                rel="noreferrer"
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                            >
                                <Icon name="printer" className="h-4 w-4" />
                                <span>{order.draft_nota_url ? 'Unduh Draf Nota PDF' : 'Unduh Nota PDF'}</span>
                            </a>
                        )}
                        {order.invoice_pdf_url && (
                            <a
                                href={order.invoice_pdf_url}
                                target="_blank"
                                rel="noreferrer"
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3.5 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                            >
                                <Icon name="file" className="h-4 w-4" />
                                <span>{`Unduh Invoice (${order.invoice_number})`}</span>
                            </a>
                        )}
                        <AppLink
                            href={fromDashboard ? '/portal/dashboard' : '/portal/orders'}
                            routeName={fromDashboard ? 'portal.dashboard' : 'portal.orders.index'}
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                        >
                            <Icon name="arrow-left" className="h-3.5 w-3.5" />
                            Kembali ke {fromDashboard ? 'Dashboard' : 'Riwayat'}
                        </AppLink>
                    </div>
                }
            />
            <OrderRevision orderId={order.id} />
            {order.draft_nota_url && <p className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">
                Draf ini merupakan bukti pesanan yang disetujui dan belum menjadi tagihan. Unduh ulang setelah revisi disetujui. Nota final tersedia setelah pengiriman dikonfirmasi.
            </p>}

            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs text-muted">Status Pesanan</p>
                    <div className="mt-1.5">
                        <Badge variant={meta.variant}>{meta.label}</Badge>
                    </div>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs text-muted">Nomor Nota Pengiriman</p>
                    <p className="mt-1 font-mono text-sm font-bold text-ink">{order.nota_number || 'Menunggu Konfirmasi Admin'}</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs text-muted">{order.draft_nota_url ? 'Estimasi nilai pesanan' : 'Total Nilai Nota (Harga Kontrak)'}</p>
                    <p className="mt-1 text-lg font-bold text-blue-700 tabular-nums">{formatRupiah(order.total_sell_amount)}</p>
                </div>
            </div>

            <div className="rounded-xl border border-line bg-white overflow-x-auto">
                <table className="w-full min-w-[640px] text-left text-sm">
                    <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th className="px-4 py-3">Barang</th>
                            <th className="px-4 py-3 text-right">Jumlah Dipesan</th>
                            <th className="px-4 py-3 text-right">Jumlah Dikirim</th>
                            <th className="px-4 py-3">Satuan</th>
                            <th className="px-4 py-3 text-right">Harga Kontrak</th>
                            <th className="px-4 py-3 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {order.items.map((item) => (
                            <tr key={item.id}>
                                <td className="px-4 py-2.5">
                                    <div className="font-semibold text-ink">{item.ingredient_name || item.raw_item_name}</div>
                                    {item.notes && <div className="text-xs text-muted">{item.notes}</div>}
                                </td>
                                <td className="px-4 py-2.5 text-right font-mono tabular-nums">{formatDecimal(item.quantity, 3)}</td>
                                <td className="px-4 py-2.5 text-right font-mono font-semibold text-ink tabular-nums">
                                    {item.delivered_quantity != null ? formatDecimal(item.delivered_quantity, 3) : '-'}
                                </td>
                                <td className="px-4 py-2.5 font-mono text-xs">{item.unit}</td>
                                <td className="px-4 py-2.5 text-right font-mono tabular-nums">
                                    {formatRupiah(item.unit_sell_price ?? 0)}
                                </td>
                                <td className="px-4 py-2.5 text-right font-mono font-semibold text-ink tabular-nums">
                                    {formatRupiah(item.subtotal_sell ?? 0)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </ErpLayout>
    );
}

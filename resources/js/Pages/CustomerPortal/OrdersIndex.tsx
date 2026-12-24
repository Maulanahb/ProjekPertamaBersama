import { useState } from 'react';
import { TextInput } from '@/Components/Forms/FormInputs';
import Button from '@/Components/Ui/Button';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getSupplyOrderStatus } from '@/lib/statuses';
import { formatCompactDate, formatRupiah } from '@/lib/units';
import type { SupplyOrderSummaryRow } from '@/types/ptmas';

interface Props {
    customerName: string;
    orders: SupplyOrderSummaryRow[];
}

export default function CustomerPortalOrdersIndex({ customerName, orders }: Props) {
    const [search, setSearch] = useState('');
    const query = search.trim().toLowerCase();
    const visibleOrders = orders.filter((order) =>
        [order.order_number, order.external_po_number, order.nota_number, order.nota_category].some((value) =>
            value?.toLowerCase().includes(query),
        ),
    );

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
                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                    >
                        <Icon name="plus" className="h-4 w-4" />
                        Kirim Pesanan Baru
                    </AppLink>
                }
            />

            <div className="mb-4 flex items-center gap-2">
                <TextInput
                    type="search"
                    aria-label="Cari nomor pesanan, PO, atau nota"
                    placeholder="Cari nomor pesanan, PO, atau nota"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                />
                <Button variant="outline" onClick={() => setSearch('')}>Atur Ulang</Button>
            </div>

            <div role="region" aria-label="Tabel riwayat pesanan dan nota" tabIndex={0} className="rounded-xl border border-line bg-white overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                <table className="w-full min-w-[740px] text-left text-sm">
                    <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th scope="col" className="px-4 py-3">Pesanan / Nota</th>
                            <th scope="col" className="px-4 py-3">No. PO RS</th>
                            <th scope="col" className="px-4 py-3">Tgl Kirim</th>
                            <th scope="col" className="px-4 py-3 text-right">Item</th>
                            <th scope="col" className="px-4 py-3 text-right">Total Harga Jual</th>
                            <th scope="col" className="px-4 py-3">Status</th>
                            <th scope="col" className="px-4 py-3 text-right">Dokumen</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {visibleOrders.length === 0 ? (
                            <tr>
                                <td colSpan={7} className="px-4 py-8 text-center text-sm text-muted">
                                    {query ? 'Pesanan tidak ditemukan. Coba nomor lain atau hapus pencarian.' : 'Belum ada pesanan tercatat.'}
                                </td>
                            </tr>
                        ) : (
                            visibleOrders.map((order) => {
                                const meta = getSupplyOrderStatus(order.status);
                                return (
                                    <tr key={order.id} className="hover:bg-slate-50/70">
                                        <td className="px-4 py-3">
                                            <div className="font-mono text-xs font-bold text-ink">{order.order_number}</div>
                                            {order.nota_number && (
                                                <div className="font-mono text-[11px] text-blue-700">{`Nota: ${order.nota_number}`}</div>
                                            )}
                                            {order.nota_category && (
                                                <div className="mt-1">
                                                    <Badge variant="info">{order.nota_category}</Badge>
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-xs text-muted">{order.external_po_number?.trim() || '-'}</td>
                                        <td className="px-4 py-3 text-xs tabular-nums">{formatCompactDate(order.delivery_date)}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{order.items_count}</td>
                                        <td className="px-4 py-3 text-right font-mono font-semibold tabular-nums">
                                            {formatRupiah(order.total_sell_amount ?? 0)}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge variant={meta.variant}>{meta.label}</Badge>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex whitespace-nowrap items-center justify-end gap-2">
                                                <AppLink
                                                    href={`/portal/orders/${order.id}`}
                                                    routeName="portal.orders.show"
                                                    className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center rounded-lg border border-line bg-white px-2.5 py-1 text-xs font-semibold text-ink hover:bg-slate-50"
                                                >
                                                    Lihat Detail
                                                </AppLink>
                                                {order.status === 'delivered' && order.nota_number && (
                                                    <a
                                                        href={`/supply-orders/${order.id}/nota-pdf`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1 rounded-lg border border-line bg-white px-2.5 py-1 text-xs font-semibold text-ink hover:bg-slate-50"
                                                    >
                                                        <Icon name="printer" className="h-3.5 w-3.5" />
                                                        Unduh Nota PDF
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

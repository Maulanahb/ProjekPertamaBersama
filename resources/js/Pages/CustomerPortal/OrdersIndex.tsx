import { useState } from 'react';
import { DateInput, TextInput } from '@/Components/Forms/FormInputs';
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
    const [page, setPage] = useState(1);
    const [search, setSearch] = useState('');
    const [deliveryDate, setDeliveryDate] = useState('');
    const [newestFirst, setNewestFirst] = useState(true);
    const query = search.trim().toLowerCase();
    const visibleOrders = orders.filter((order) =>
        (!deliveryDate || order.delivery_date === deliveryDate) &&
        [order.order_number, order.external_po_number, order.nota_number].some((value) =>
            value?.toLowerCase().includes(query),
        ),
    );

    if (!newestFirst) {
        visibleOrders.reverse();
    }

    const pageCount = Math.max(1, Math.ceil(visibleOrders.length / 10));
    const currentPage = Math.min(page, pageCount);
    const pageOrders = visibleOrders.slice((currentPage - 1) * 10, currentPage * 10);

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

            <div className="mb-4 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto]">
                <TextInput
                    type="search"
                    aria-label="Cari nomor pesanan, PO, atau nota"
                    placeholder="Cari nomor pesanan, PO, atau nota"
                    value={search}
                    onChange={(event) => { setSearch(event.target.value); setPage(1); }}
                />
                <div>
                    <label htmlFor="delivery-date" className="mb-1 block text-sm font-medium text-ink">Tanggal kirim</label>
                    <DateInput id="delivery-date" value={deliveryDate} onChange={value => { setDeliveryDate(value); setPage(1); }} />
                </div>
                <label className="grid gap-1 text-sm font-medium text-ink">
                    Urutkan pesanan
                    <select className="rounded-lg border-line text-sm" value={newestFirst ? 'desc' : 'asc'}
                        onChange={(event) => { setNewestFirst(event.target.value === 'desc'); setPage(1); }}>
                        <option value="desc">Terbaru</option>
                        <option value="asc">Terlama</option>
                    </select>
                </label>
                <Button variant="outline" onClick={() => {
                    setPage(1);
                    setSearch('');
                    setDeliveryDate('');
                    setNewestFirst(true);
                }}>Atur Ulang</Button>
            </div>

            <div className="rounded-xl border border-line bg-white overflow-x-auto">
                <table className="w-full min-w-[740px] text-left text-sm">
                    <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th className="px-4 py-3">Pesanan / Nota</th>
                            <th className="px-4 py-3">No. PO RS</th>
                            <th className="px-4 py-3">Tgl Kirim</th>
                            <th className="px-4 py-3 text-right">Item</th>
                            <th className="px-4 py-3 text-right">Total Harga Jual</th>
                            <th className="px-4 py-3">Status</th>
                            <th className="px-4 py-3 text-right">Dokumen</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {visibleOrders.length === 0 ? (
                            <tr>
                                <td colSpan={7} className="px-4 py-8 text-center text-sm text-muted">
                                    {query || deliveryDate ? 'Tidak ada pesanan yang cocok. Coba atur ulang filter.' : 'Belum ada pesanan tercatat.'}
                                </td>
                            </tr>
                        ) : (
                            pageOrders.map((order) => {
                                const meta = getSupplyOrderStatus(order.status);
                                return (
                                    <tr key={order.id} className="hover:bg-slate-50/70">
                                        <td className="px-4 py-3">
                                            <div className="font-mono text-xs font-bold text-ink">{order.order_number}</div>
                                            {order.nota_number && (
                                                <div className="font-mono text-[11px] text-blue-700">{`Nota: ${order.nota_number}`}</div>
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
            {pageCount > 1 && (
                <nav aria-label="Halaman pesanan" className="mt-4 flex flex-wrap items-center justify-center gap-3 text-sm">
                    <Button variant="outline" disabled={currentPage === 1} onClick={() => setPage(currentPage - 1)}>Sebelumnya</Button>
                    <span aria-live="polite">Halaman {currentPage} dari {pageCount}</span>
                    <Button variant="outline" disabled={currentPage === pageCount} onClick={() => setPage(currentPage + 1)}>Berikutnya</Button>
                </nav>
            )}
        </ErpLayout>
    );
}

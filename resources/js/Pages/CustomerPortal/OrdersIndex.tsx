import { useState } from 'react';
import { TextInput } from '@/Components/Forms/FormInputs';
import Button from '@/Components/Ui/Button';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatSourceType, getSupplyOrderStatus } from '@/lib/statuses';
import { formatCompactDate, formatRupiah } from '@/lib/units';
import type { SupplyOrderSummaryRow } from '@/types/ptmas';

interface PortalIntakeRow {
    id: number;
    source_type: string;
    external_po_number: string | null;
    delivery_date: string | null;
    original_filename: string | null;
    items_count: number;
    submitted_at?: string | null;
    created_at?: string | null;
}

interface Props {
    customerName: string;
    orders: SupplyOrderSummaryRow[];
    draftIntakes?: PortalIntakeRow[];
    pendingIntakes?: PortalIntakeRow[];
}

export default function CustomerPortalOrdersIndex({
    customerName,
    orders,
    draftIntakes = [],
    pendingIntakes = [],
}: Props) {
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
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href="/portal/invoices"
                            routeName="portal.invoices.index"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-outline bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                        >
                            <Icon name="clipboard" className="h-4 w-4 text-slate-500" />
                            <span>Invoice Bulanan</span>
                        </AppLink>
                        <AppLink
                            href="/portal/orders/create"
                            routeName="portal.orders.create"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                        >
                            <Icon name="plus" className="h-4 w-4" />
                            <span>Kirim Pesanan Baru</span>
                        </AppLink>
                    </div>
                }
            />

            {draftIntakes.length > 0 && (
                <div className="mb-4 rounded-xl border border-primary bg-blue-50/70 p-4">
                    <div className="mb-2 flex items-center gap-2 text-xs font-bold text-blue-950">
                        <Icon name="pencil" className="h-4 w-4 text-blue-600" />
                        <span>{`Draf PO Belum Dikirim (${draftIntakes.length})`}</span>
                    </div>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {draftIntakes.map((it) => (
                            <AppLink
                                key={it.id}
                                href={route('portal.intakes.review', it.id)}
                                routeName="portal.intakes.review"
                                className="min-h-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary flex items-center justify-between gap-2 rounded-lg border border-primary bg-white px-3 py-2 text-xs transition hover:border-primary-dark"
                            >
                                <div className="min-w-0">
                                    <span className="font-mono font-semibold text-ink">{it.external_po_number || `Draf #${it.id}`}</span>
                                    <span className="ml-2 text-muted">{`${it.original_filename || formatSourceType(it.source_type)} · ${it.items_count} item`}</span>
                                </div>
                                <span className="shrink-0 font-semibold text-blue-700">Periksa PO</span>
                            </AppLink>
                        ))}
                    </div>
                </div>
            )}

            {pendingIntakes.length > 0 && (
                <div className="mb-4 rounded-xl border border-amber-700 bg-amber-50/70 p-4">
                    <div className="mb-2 flex items-center gap-2 text-xs font-bold text-amber-950">
                        <Icon name="clock" className="h-4 w-4 text-amber-600" />
                        <span>{`PO Menunggu Verifikasi Admin PT MAS (${pendingIntakes.length})`}</span>
                    </div>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {pendingIntakes.map((it) => (
                            <AppLink
                                key={it.id}
                                href={route('portal.intakes.review', it.id)}
                                routeName="portal.intakes.review"
                                className="min-h-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary flex items-center justify-between gap-2 rounded-lg border border-amber-700 bg-white px-3 py-2 text-xs transition hover:border-amber-900"
                            >
                                <div className="min-w-0">
                                    <span className="font-mono font-semibold text-ink">{it.external_po_number || `PO #${it.id}`}</span>
                                    <span className="ml-2 text-muted">
                                        {`${it.delivery_date ? `Kirim ${formatCompactDate(it.delivery_date)}` : formatSourceType(it.source_type)} · ${it.items_count} item`}
                                    </span>
                                </div>
                                <Badge variant="warning">Lihat Status</Badge>
                            </AppLink>
                        ))}
                    </div>
                </div>
            )}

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
                                                    className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center rounded-lg border border-outline bg-white px-2.5 py-1 text-xs font-semibold text-ink hover:bg-slate-50"
                                                >
                                                    Lihat Detail
                                                </AppLink>
                                                {order.status === 'delivered' && order.nota_number && (
                                                    <a
                                                        href={`/supply-orders/${order.id}/nota-pdf`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1 rounded-lg border border-outline bg-white px-2.5 py-1 text-xs font-semibold text-ink hover:bg-slate-50"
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

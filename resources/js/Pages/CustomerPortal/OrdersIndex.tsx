import { useState } from 'react';
import { DateInput, TextInput } from '@/Components/Forms/FormInputs';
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
    const [page, setPage] = useState(1);
    const [search, setSearch] = useState('');
    const [orderDate, setOrderDate] = useState('');
    const [newestFirst, setNewestFirst] = useState(true);
    const query = search.trim().toLowerCase();
    const visibleOrders = orders.filter((order) =>
        (!orderDate || order.order_date === orderDate) &&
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
            <AppLink href="/portal/dashboard" routeName="portal.dashboard"
                className="mb-2 inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-blue-700 hover:underline">
                <Icon name="arrow-left" className="h-4 w-4" />
                Kembali ke Dashboard
            </AppLink>
            <PageHeader
                eyebrow={`Portal ${customerName}`}
                title="Riwayat Pesanan & Nota Pengiriman"
                subtitle="Pantau seluruh PO yang masuk dan unduh Nota pengiriman PT MAS kapan saja."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href="/portal/invoices"
                            routeName="portal.invoices.index"
                            className="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-outline bg-white px-4 py-2 text-xs font-semibold text-ink shadow-card transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                        >
                            <Icon name="clipboard" className="h-4 w-4 text-muted" />
                            <span>Invoice Bulanan</span>
                        </AppLink>
                        <AppLink
                            href="/portal/orders/create"
                            routeName="portal.orders.create"
                            className="inline-flex min-h-10 items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white shadow-card transition-colors hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                        >
                            <Icon name="plus" className="h-4 w-4" />
                            <span>Kirim Pesanan Baru</span>
                        </AppLink>
                    </div>
                }
            />

            {draftIntakes.length > 0 && (
                <div className="mb-4 rounded-card border border-emerald-200/90 bg-emerald-50/35 p-4 shadow-card">
                    <div className="mb-2 flex items-center gap-2 text-xs font-semibold text-mas-green-dark">
                        <Icon name="pencil" className="h-4 w-4 text-mas-green" />
                        <span>{`Draf PO Belum Dikirim (${draftIntakes.length})`}</span>
                    </div>
                    <div className="grid gap-2">
                        {draftIntakes.map((it, index) => (
                            <AppLink
                                key={it.id}
                                href={route('portal.intakes.review', it.id)}
                                routeName="portal.intakes.review"
                                className="bento-interactive min-h-10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-white px-3.5 py-2.5 text-xs shadow-card hover:border-emerald-300"
                            >
                                <span className="grid size-7 shrink-0 place-items-center rounded-full bg-emerald-100 font-bold tabular-nums text-emerald-900">
                                    {index + 1}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <span className="break-all font-semibold text-ink tabular-nums">{it.external_po_number || `Draf #${it.id}`}</span>
                                    <span className="ml-2 break-words text-muted [overflow-wrap:anywhere]">{`${it.original_filename || formatSourceType(it.source_type)} · ${it.items_count} item`}</span>
                                </div>
                                {index === 0 && <span className="hidden text-xs font-semibold text-emerald-800 sm:inline">Terbaru</span>}
                                <span className="shrink-0 font-semibold text-mas-green-dark">Periksa PO</span>
                            </AppLink>
                        ))}
                    </div>
                </div>
            )}

            {pendingIntakes.length > 0 && (
                <div className="mb-4 rounded-card border border-amber-200/90 bg-amber-50/40 p-4 shadow-card">
                    <div className="mb-2 flex items-center gap-2 text-xs font-semibold text-amber-900">
                        <Icon name="clock" className="h-4 w-4 text-amber-600" />
                        <span>{`PO Menunggu Verifikasi Admin PT MAS (${pendingIntakes.length})`}</span>
                    </div>
                    <div className="grid gap-2">
                        {pendingIntakes.map((it, index) => (
                            <AppLink
                                key={it.id}
                                href={route('portal.intakes.review', it.id)}
                                routeName="portal.intakes.review"
                                className="bento-interactive min-h-10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200/90 bg-white px-3.5 py-2.5 text-xs shadow-card hover:border-amber-300"
                            >
                                <span className="grid size-7 shrink-0 place-items-center rounded-full bg-amber-100 font-bold tabular-nums text-amber-900">
                                    {index + 1}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <span className="break-all font-semibold text-ink tabular-nums">{it.external_po_number || `PO #${it.id}`}</span>
                                    <span className="ml-2 text-muted">
                                        {`${it.delivery_date ? `Kirim ${formatCompactDate(it.delivery_date)}` : formatSourceType(it.source_type)} · ${it.items_count} item`}
                                    </span>
                                </div>
                                {index === 0 && <span className="hidden text-xs font-semibold text-amber-900 sm:inline">Terbaru</span>}
                                <Badge variant="warning">Lihat Status</Badge>
                            </AppLink>
                        ))}
                    </div>
                </div>
            )}

            <div className="mb-4 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto]">
                <TextInput
                    type="search"
                    aria-label="Cari nomor pesanan, PO, atau nota"
                    placeholder="Cari nomor pesanan, PO, atau nota"
                    value={search}
                    onChange={(event) => { setSearch(event.target.value); setPage(1); }}
                />
                <div>
                    <label htmlFor="order-date" className="mb-1 block text-sm font-medium text-ink">Tanggal PO</label>
                    <DateInput id="order-date" value={orderDate} onChange={value => { setOrderDate(value); setPage(1); }} />
                </div>
                <label className="grid gap-1 text-sm font-medium text-ink">
                    Urutkan tanggal PO
                    <select className="rounded-lg border-line text-sm" value={newestFirst ? 'desc' : 'asc'}
                        onChange={(event) => { setNewestFirst(event.target.value === 'desc'); setPage(1); }}>
                        <option value="desc">Terbaru</option>
                        <option value="asc">Terlama</option>
                    </select>
                </label>
                <Button variant="outline" onClick={() => {
                    setPage(1);
                    setSearch('');
                    setOrderDate('');
                    setNewestFirst(true);
                }}>Atur Ulang</Button>
            </div>

            <div className="bento-card overflow-hidden">
                {/* Mobile cards */}
                <div className="divide-y divide-line md:hidden">
                    {visibleOrders.length === 0 ? (
                        <p className="px-4 py-8 text-center text-sm text-muted">
                            {query ? 'Pesanan tidak ditemukan. Coba nomor lain atau hapus pencarian.' : 'Belum ada pesanan tercatat.'}
                        </p>
                    ) : (
                        pageOrders.map((order) => {
                            const meta = getSupplyOrderStatus(order.status);
                            return (
                                <div key={order.id} className="space-y-2.5 p-4 text-xs">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="font-semibold text-ink tabular-nums">{order.order_number}</p>
                                            {order.nota_number && (
                                                <p className="text-mas-green tabular-nums">{`Nota: ${order.nota_number}`}</p>
                                            )}
                                            {order.external_po_number && <p className="break-all text-muted">{order.external_po_number}</p>}
                                            <p className="mt-0.5 text-muted tabular-nums">
                                                {`PO ${formatCompactDate(order.order_date)} · Kirim ${formatCompactDate(order.delivery_date)} · ${order.items_count} item`}
                                            </p>
                                        </div>
                                        <Badge variant={meta.variant}>{meta.label}</Badge>
                                    </div>
                                    <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                                        <span className="text-sm font-semibold text-ink tabular-nums">
                                            {formatRupiah(order.total_sell_amount ?? 0)}
                                        </span>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <AppLink
                                                href={`/portal/orders/${order.id}`}
                                                routeName="portal.orders.show"
                                                className="inline-flex min-h-9 items-center rounded-full border border-outline bg-white px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-surface-low"
                                            >
                                                Lihat Detail
                                            </AppLink>
                                            {order.status === 'delivered' && order.nota_number && (
                                                <a
                                                    href={`/supply-orders/${order.id}/nota-pdf`}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    aria-label={`Unduh Nota PDF ${order.nota_number}`}
                                                    className="inline-flex min-h-9 items-center gap-1 rounded-full border border-outline bg-white px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                                >
                                                    <Icon name="printer" className="h-3.5 w-3.5" />
                                                    PDF
                                                </a>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            );
                        })
                    )}
                </div>

                {/* Desktop table */}
                <div role="region" aria-label="Tabel riwayat pesanan dan nota" tabIndex={0} className="hidden overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 md:block">
                    <table className="w-full min-w-[740px] text-left text-sm">
                        <thead className="border-b border-line bg-surface-low/70 text-xs font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th scope="col" className="px-4 py-3">Pesanan / Nota</th>
                                <th scope="col" className="px-4 py-3">No. PO RS</th>
                                <th scope="col" className="px-4 py-3">Tanggal PO / Kirim</th>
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
                                pageOrders.map((order) => {
                                    const meta = getSupplyOrderStatus(order.status);
                                    return (
                                        <tr key={order.id} className="hover:bg-surface-low/50">
                                            <td className="px-4 py-3">
                                                <div className="text-xs font-semibold text-ink tabular-nums">{order.order_number}</div>
                                                {order.nota_number && (
                                                    <div className="text-xs text-mas-green tabular-nums">{`Nota: ${order.nota_number}`}</div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted tabular-nums">{order.external_po_number?.trim() || '-'}</td>
                                            <td className="px-4 py-3 text-xs tabular-nums">
                                                <span className="block font-semibold text-ink">{formatCompactDate(order.order_date)}</span>
                                                <span className="text-muted">Kirim {formatCompactDate(order.delivery_date)}</span>
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">{order.items_count}</td>
                                            <td className="px-4 py-3 text-right font-semibold tabular-nums">
                                                {formatRupiah(order.total_sell_amount ?? 0)}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge variant={meta.variant}>{meta.label}</Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="flex items-center justify-end gap-2 whitespace-nowrap">
                                                    <AppLink
                                                        href={`/portal/orders/${order.id}`}
                                                        routeName="portal.orders.show"
                                                        className="inline-flex min-h-8 items-center rounded-full border border-outline bg-white px-3 py-1 text-xs font-semibold text-ink hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                                    >
                                                        Lihat Detail
                                                    </AppLink>
                                                    {order.status === 'delivered' && order.nota_number && (
                                                        <a
                                                            href={`/supply-orders/${order.id}/nota-pdf`}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="inline-flex min-h-8 items-center gap-1 rounded-full border border-outline bg-white px-3 py-1 text-xs font-semibold text-ink hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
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

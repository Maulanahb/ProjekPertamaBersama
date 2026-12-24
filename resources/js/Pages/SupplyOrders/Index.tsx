import { router } from '@inertiajs/react';
import { useState } from 'react';
import { FORM_INPUT_CLASS, TextInput } from '@/Components/Forms/FormInputs';
import Button from '@/Components/Ui/Button';
import { formatSourceType, getSupplyOrderStatus, SUPPLY_ORDER_STATUS } from '@/lib/statuses';
import { daysOverdue, formatCompactDate, formatRupiah } from '@/lib/units';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { SupplyOrderSummaryRow } from '@/types/ptmas';

interface Props {
    orders: SupplyOrderSummaryRow[];
    canViewFinancials: boolean;
    today?: string;
    filters: { status: string; search?: string; tab?: string };
    stats: {
        pending: number;
        confirmed: number;
        delivered: number;
        unbilled_nota?: number;
    };
}

export default function SupplyOrdersIndex({ orders, canViewFinancials, filters, stats, today }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    function applyFilters(nextStatus: string, nextSearch: string) {
        const params: Record<string, string> = {};
        if (nextStatus) params.status = nextStatus;
        if (nextSearch.trim()) params.search = nextSearch.trim();
        router.get('/supply-orders', params, { preserveState: true, preserveScroll: true });
    }

    return (
        <ErpLayout title={canViewFinancials ? 'Pesanan & Nota Kirim RS' : 'Antrean Kirim RS'}>
            <PageHeader
                eyebrow={canViewFinancials ? 'Database Pesanan Terpadu PT MAS' : 'Pengiriman Gudang PT MAS'}
                title={canViewFinancials ? 'Pesanan & Nota Pengiriman Rumah Sakit' : 'Antrean Persiapan & Pengiriman RS'}
                subtitle={
                    canViewFinancials
                        ? 'Seluruh PO (Pesanan Pembelian) dari PDF, foto, WA, Excel, dan Portal RS bermuara di sini untuk penerbitan Nota dan Invoice bulanan.'
                        : 'Input timbang aktual dan cetak Surat Jalan (SJ) tanpa akses harga beli.'
                }
                actions={
                    canViewFinancials ? (
                        <div className="flex flex-wrap items-center gap-2">
                            <AppLink
                                href="/order-intakes"
                                routeName="order-intakes.index"
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-4 py-2 text-xs font-semibold text-ink hover:bg-[#F5F7FA]"
                            >
                                <Icon name="inbox" className="h-4 w-4" />
                                Buka Intake PO
                            </AppLink>
                            {filters.tab === 'timbang' ? (
                                <AppLink
                                    href="/supply-orders?tab=nota"
                                    routeName="supply-orders.index"
                                    className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                                >
                                    <span>Lanjut ke Nota</span>
                                    <Icon name="arrow-right" className="h-4 w-4" />
                                </AppLink>
                            ) : filters.tab === 'nota' ? (
                                <AppLink
                                    href="/monthly-invoices"
                                    routeName="monthly-invoices.index"
                                    className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                                >
                                    <span>Lanjut ke Invoice</span>
                                    <Icon name="arrow-right" className="h-4 w-4" />
                                </AppLink>
                            ) : (
                                <AppLink
                                    href="/monthly-invoices"
                                    routeName="monthly-invoices.index"
                                    className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                                >
                                    <Icon name="file" className="h-4 w-4" />
                                    <span>{`Rekap Invoice (${stats.unbilled_nota} siap ditagih bulan ini)`}</span>
                                </AppLink>
                            )}
                        </div>
                    ) : null
                }
            />

            <div className={`mb-6 grid gap-4 ${canViewFinancials ? 'sm:grid-cols-4' : 'sm:grid-cols-3'}`}>
                <div className="rounded-[20px] border border-line bg-white p-5">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Menunggu Konfirmasi</p>
                    <p className="mt-1 text-2xl font-bold text-amber-600 tabular-nums">{stats.pending}</p>
                </div>
                <div className="rounded-[20px] border border-line bg-white p-5">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Antrean Gudang</p>
                    <p className="mt-1 text-2xl font-bold text-blue-700 tabular-nums">{stats.confirmed}</p>
                </div>
                <div className="rounded-[20px] border border-line bg-white p-5">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Sudah Terkirim</p>
                    <p className="mt-1 text-2xl font-bold text-emerald-600 tabular-nums">{stats.delivered}</p>
                </div>
                {canViewFinancials && (
                    <div className="rounded-[20px] border border-line bg-white p-5">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">Nota Siap Ditagih Bulan Ini</p>
                        <p className="mt-1 text-2xl font-bold text-ink tabular-nums">{stats.unbilled_nota}</p>
                    </div>
                )}
            </div>

            {canViewFinancials && stats.pending > 0 && filters.status !== 'pending' && (
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs text-amber-900">
                    <span className="font-medium">
                        {`Ada ${stats.pending} pesanan API menunggu konfirmasi Admin sebelum masuk antrean gudang.`}
                    </span>
                    <AppLink
                        href="/supply-orders?status=pending"
                        routeName="supply-orders.index"
                        className="inline-flex min-h-8 items-center rounded-full border border-amber-300 bg-white px-3 py-1 font-semibold text-amber-900 hover:bg-amber-100"
                    >
                        Lihat Menunggu Konfirmasi
                    </AppLink>
                </div>
            )}

            {canViewFinancials && filters.tab === 'nota' && (
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line bg-white px-4 py-2.5 text-xs text-muted">
                    <span>Menampilkan nota terkirim dengan tanggal realisasi hari ini.</span>
                    <AppLink
                        href="/supply-orders?status=delivered"
                        routeName="supply-orders.index"
                        className="inline-flex min-h-8 items-center rounded-full border border-line bg-[#F5F7FA] px-3 py-1 font-semibold text-ink hover:bg-slate-200"
                    >
                        Lihat semua nota lama
                    </AppLink>
                </div>
            )}

            <div className="rounded-[20px] border border-line bg-white overflow-hidden">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3.5">
                    <h2 className="text-sm font-bold text-ink">{`Daftar Pesanan (${orders.length})`}</h2>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            applyFilters(filters.status, search);
                        }}
                        className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:items-center"
                    >
                        <TextInput
                            type="search"
                            aria-label="Cari nomor pesanan, PO, atau rumah sakit"
                            placeholder="Cari pesanan (SO), nota (NT), PO, atau RS"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            className="h-9 rounded-[20px] px-3.5 py-0 text-xs leading-normal"
                        />
                        <select
                            aria-label="Status pesanan"
                            className={`${FORM_INPUT_CLASS} h-9 rounded-[20px] px-3.5 py-0 text-xs leading-normal`}
                            value={filters.status}
                            onChange={(event) => applyFilters(event.target.value, search)}
                        >
                            <option value="">Semua status</option>
                            {Object.entries(SUPPLY_ORDER_STATUS).map(([status, meta]) => (
                                <option key={status} value={status}>{meta.label}</option>
                            ))}
                        </select>
                        <Button type="submit" variant="outline" size="sm" className="shrink-0 whitespace-nowrap">Cari</Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="shrink-0 whitespace-nowrap"
                            onClick={() => {
                                setSearch('');
                                if (filters.status || filters.search) {
                                    applyFilters('', '');
                                }
                            }}
                        >
                            Atur Ulang
                        </Button>
                    </form>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full min-w-[820px] text-left font-sans text-sm">
                        <thead>
                            <tr>
                                <th className="px-4 py-3"><abbr title="Pesanan Suplai (SO)">Pesanan</abbr> &amp; <abbr title="Nota Pengiriman (NT)">Nota</abbr></th>
                                <th className="px-4 py-3">Rumah Sakit</th>
                                <th className="px-4 py-3">Sumber / <abbr title="Pesanan Pembelian Rumah Sakit">No. PO RS</abbr></th>
                                <th className="px-4 py-3">Tgl Kirim</th>
                                <th className="px-4 py-3 text-right">Item</th>
                                {canViewFinancials && <th className="px-4 py-3 text-right">Total Kontrak</th>}
                                {canViewFinancials && <th className="px-4 py-3 text-right">Est. Margin</th>}
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {orders.length === 0 && (
                                <tr>
                                    <td colSpan={canViewFinancials ? 9 : 7} className="p-6 text-center text-muted">
                                        Tidak ada pesanan yang sesuai. Coba ubah atau atur ulang filter.
                                    </td>
                                </tr>
                            )}
                            {orders.map((order) => {
                                const meta = getSupplyOrderStatus(order.status);
                                const closed = order.status === 'delivered' || order.status === 'cancelled';
                                const canPrepare = order.status === 'confirmed' || order.status === 'preparing';
                                const overdue = closed ? 0 : daysOverdue(order.delivery_date, today);
                                return (
                                    <tr key={order.id} className="hover:bg-slate-50/70">
                                        <td className="px-4 py-3">
                                            <div className="font-sans tabular-nums text-xs font-bold text-ink">{order.order_number}</div>
                                            {order.has_pending_revision && <span className="text-xs font-semibold text-amber-800">Revisi menunggu</span>}
                                            {order.nota_number && (
                                                <div className="font-sans tabular-nums text-[11px] text-blue-700">{order.nota_number}</div>
                                            )}
                                            {order.nota_category && (
                                                <div className="mt-0.5 inline-flex rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-700">
                                                    {order.nota_category}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="font-semibold text-ink">{order.customer_name}</div>
                                            {order.customer_city && <div className="text-xs text-muted">{order.customer_city}</div>}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge variant="neutral">{formatSourceType(order.source_type)}</Badge>
                                            <div className="mt-1 font-sans tabular-nums text-[11px] text-muted">{order.external_po_number || '-'}</div>
                                        </td>
                                        <td className="px-4 py-3 text-xs tabular-nums">{formatCompactDate(order.delivery_date)}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{order.items_count}</td>
                                        {canViewFinancials && (
                                            <td className="px-4 py-3 text-right font-sans tabular-nums text-xs font-semibold tabular-nums">
                                                {formatRupiah(order.total_sell_amount ?? 0)}
                                            </td>
                                        )}
                                        {canViewFinancials && (
                                            <td className="px-4 py-3 text-right font-sans tabular-nums text-xs font-semibold text-emerald-700 tabular-nums">
                                                {order.is_cost_complete === false || order.margin_amount === null || order.margin_amount === undefined
                                                    ? 'Belum lengkap'
                                                    : formatRupiah(order.margin_amount)}
                                            </td>
                                        )}
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap gap-1">
                                                <Badge variant={meta.variant}>{meta.label}</Badge>
                                                {overdue > 0 && <Badge variant="danger">{`Lewat ${overdue} hari`}</Badge>}
                                            </div>
                                            {canViewFinancials && order.invoice_number && (
                                                <div className="mt-1 font-sans tabular-nums text-[10px] text-emerald-700">{order.invoice_number}</div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex whitespace-nowrap items-center justify-end gap-1.5">
                                                <Button
                                                    href={`/supply-orders/${order.id}`}
                                                    routeName="supply-orders.show"
                                                    size="sm"
                                                    variant={!canViewFinancials && canPrepare ? 'primary' : 'outline'}
                                                >
                                                    {canViewFinancials
                                                        ? 'Detail'
                                                        : canPrepare
                                                          ? 'Timbang & Siapkan'
                                                          : closed
                                                            ? 'Detail Timbang'
                                                            : 'Detail'}
                                                </Button>
                                                {order.nota_number && (
                                                    <a
                                                        href={`/supply-orders/${order.id}/nota-pdf`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1 rounded-full border border-line bg-white px-3 py-1 text-xs font-semibold text-ink hover:bg-[#F5F7FA]"
                                                    >
                                                        <Icon name="printer" className="h-3.5 w-3.5" />
                                                        {canViewFinancials ? 'Nota PDF' : 'Surat Jalan'}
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

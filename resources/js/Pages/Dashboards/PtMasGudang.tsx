import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getSupplyOrderStatus } from '@/lib/statuses';
import { daysOverdue, formatCompactDate, formatDecimal } from '@/lib/units';

interface Props {
    todayFormatted: string;
    today?: string;
    stats: {
        ready_to_fulfill: number;
        delivered_today: number;
        pending_receipts: number;
        low_stock_count: number;
    };
    fulfillmentQueue: Array<{
        id: number;
        order_number: string;
        nota_number: string | null;
        customer_name: string;
        customer_city: string | null;
        delivery_date: string;
        status: string;
        items_count: number;
    }>;
    pendingReceipts: Array<{
        id: number;
        receipt_number: string;
        po_number: string;
        supplier_name: string;
        receipt_date: string;
    }>;
    lowStockItems: Array<{
        id: number;
        name: string;
        unit: string;
        current_stock: number;
        minimum_stock: number;
    }>;
}

export default function PtMasGudangDashboard({
    todayFormatted,
    today,
    stats,
    fulfillmentQueue,
    pendingReceipts,
    lowStockItems,
}: Props) {
    return (
        <ErpLayout title="Beranda Gudang PT MAS">
            <PageHeader
                eyebrow={`Operasional Gudang & Pengiriman · ${formatCompactDate(today ?? todayFormatted)}`}
                title="Beranda Gudang PT MAS"
                subtitle="Siapkan pesanan RS, catat timbang aktual, dan konfirmasi penerimaan barang vendor."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href="/supply-orders"
                            routeName="supply-orders.index"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                        >
                            <Icon name="truck" className="h-4 w-4" />
                            <span>{`Buka Antrean Kirim RS (${stats.ready_to_fulfill})`}</span>
                        </AppLink>
                        <AppLink
                            href="/material-receipts"
                            routeName="material-receipts.index"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                        >
                            <Icon name="inbox" className="h-4 w-4" />
                            <span>{`Buka Penerimaan Vendor (${stats.pending_receipts})`}</span>
                        </AppLink>
                    </div>
                }
            />

            {/* KPI Gudang */}
            <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="cursor-default rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Antrean Kirim RS</p>
                    <p className="mt-1 text-2xl font-bold text-blue-700 tabular-nums">{stats.ready_to_fulfill}</p>
                    <p className="mt-0.5 text-xs text-muted">Menunggu timbang &amp; pengiriman</p>
                </div>
                <div className="cursor-default rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Terkirim Hari Ini</p>
                    <p className="mt-1 text-2xl font-bold text-emerald-600 tabular-nums">{stats.delivered_today}</p>
                    <p className="mt-0.5 text-xs text-muted">Pesanan RS selesai dikirim</p>
                </div>
                <div className="cursor-default rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Penerimaan Vendor</p>
                    <p className="mt-1 text-2xl font-bold text-amber-600 tabular-nums">{stats.pending_receipts}</p>
                    <p className="mt-0.5 text-xs text-muted">Menunggu cek fisik &amp; retur</p>
                </div>
                <div className="cursor-default rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Bahan Stok Kritis</p>
                    <p className="mt-1 text-2xl font-bold text-red-600 tabular-nums">{stats.low_stock_count}</p>
                    <p className="mt-0.5 text-xs text-muted">Di bawah batas minimum stok</p>
                </div>
            </div>

            {/* Antrean Kirim RS */}
            <div className="mb-6 rounded-xl border border-line bg-white overflow-x-auto">
                <div className="flex items-center justify-between border-b border-line px-5 py-3.5">
                    <h2 className="text-sm font-bold text-ink">Antrean Persiapan &amp; Pengiriman Rumah Sakit</h2>
                    <AppLink
                        href="/supply-orders"
                        routeName="supply-orders.index"
                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center text-xs font-semibold text-blue-700 hover:underline"
                    >
                        Lihat Semua Pesanan
                    </AppLink>
                </div>
                <table className="w-full min-w-[680px] text-left text-sm">
                    <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th className="px-4 py-3">Pesanan &amp; Surat Jalan</th>
                            <th className="px-4 py-3">Rumah Sakit</th>
                            <th className="px-4 py-3">Tgl Kirim</th>
                            <th className="px-4 py-3 text-right">Jumlah Item</th>
                            <th className="px-4 py-3">Status</th>
                            <th className="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {fulfillmentQueue.length === 0 ? (
                            <tr>
                                <td colSpan={6} className="px-4 py-8 text-center text-xs text-muted">
                                    Tidak ada antrean kirim RS yang menunggu saat ini.
                                </td>
                            </tr>
                        ) : (
                            fulfillmentQueue.map((row) => {
                                const meta = getSupplyOrderStatus(row.status);
                                const overdue = daysOverdue(row.delivery_date, today);
                                return (
                                    <tr key={row.id} className="hover:bg-slate-50/70">
                                        <td className="px-4 py-3">
                                            <div className="font-mono text-xs font-bold text-ink">{row.order_number}</div>
                                            {row.nota_number && (
                                                <div className="font-mono text-[11px] text-blue-700">{row.nota_number}</div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="font-semibold text-ink">{row.customer_name}</div>
                                            {row.customer_city && <div className="text-xs text-muted">{row.customer_city}</div>}
                                        </td>
                                        <td className="px-4 py-3 text-xs tabular-nums">{formatCompactDate(row.delivery_date)}</td>
                                        <td className="px-4 py-3 text-right font-semibold tabular-nums">{row.items_count}</td>
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap gap-1">
                                                <Badge variant={meta.variant}>{meta.label}</Badge>
                                                {overdue > 0 && <Badge variant="danger">{`Lewat ${overdue} hari`}</Badge>}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <AppLink
                                                href={`/supply-orders/${row.id}`}
                                                routeName="supply-orders.show"
                                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex whitespace-nowrap items-center gap-1 rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-primary-dark"
                                            >
                                                Timbang &amp; Siapkan
                                            </AppLink>
                                        </td>
                                    </tr>
                                );
                            })
                        )}
                    </tbody>
                </table>
            </div>

            {/* Penerimaan Vendor & Stok Kritis */}
            <div className="grid gap-6 lg:grid-cols-2">
                <div className="rounded-xl border border-line bg-white p-5">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-sm font-bold text-ink">Penerimaan Barang Vendor Menunggu Konfirmasi</h2>
                        <AppLink href="/material-receipts" routeName="material-receipts.index" className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center text-xs font-semibold text-blue-700 hover:underline">
                            Buka Semua
                        </AppLink>
                    </div>
                    {pendingReceipts.length === 0 ? (
                        <p className="py-6 text-center text-xs text-muted">Semua penerimaan barang vendor sudah dikonfirmasi.</p>
                    ) : (
                        <div className="space-y-2">
                            {pendingReceipts.map((rc) => (
                                <AppLink
                                    key={rc.id}
                                    href={`/material-receipts/${rc.id}`}
                                    routeName="material-receipts.show"
                                    className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 flex items-center justify-between rounded-lg border border-line bg-slate-50/70 px-3.5 py-2.5 text-xs hover:border-blue-300"
                                >
                                    <div>
                                        <p className="font-semibold text-ink">{rc.supplier_name}</p>
                                        <p className="font-mono text-[11px] text-muted">{rc.receipt_number} · {formatCompactDate(rc.receipt_date)}</p>
                                    </div>
                                    <Badge variant="warning">Cek Fisik</Badge>
                                </AppLink>
                            ))}
                        </div>
                    )}
                </div>

                <div className="rounded-xl border border-line bg-white p-5">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-sm font-bold text-ink">Peringatan Stok Minimum Bahan</h2>
                        <AppLink href="/ingredients" routeName="ingredients.index" className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center text-xs font-semibold text-blue-700 hover:underline">
                            Lihat Katalog
                        </AppLink>
                    </div>
                    {lowStockItems.length === 0 ? (
                        <p className="py-6 text-center text-xs text-muted">Semua bahan baku berada di atas batas minimum.</p>
                    ) : (
                        <div className="space-y-2">
                            {lowStockItems.map((it) => (
                                <div key={it.id} className="flex items-center justify-between rounded-lg border border-red-200 bg-red-50/50 px-3.5 py-2 text-xs">
                                    <span className="font-semibold text-ink">{it.name}</span>
                                    <span className="font-mono font-bold text-red-700">
                                        {formatDecimal(it.current_stock, 3)} / min {formatDecimal(it.minimum_stock, 3)} {it.unit}
                                    </span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </ErpLayout>
    );
}

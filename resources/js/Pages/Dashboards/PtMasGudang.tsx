import AppLink from '@/Components/Navigation/AppLink';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';

interface Props {
    todayFormatted: string;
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

const STATUS_META: Record<string, { label: string; variant: BadgeVariant }> = {
    confirmed: { label: 'Siap Ditimbang', variant: 'info' },
    preparing: { label: 'Sedang Disiapkan', variant: 'warning' },
    delivered: { label: 'Terkirim', variant: 'success' },
};

export default function PtMasGudangDashboard({
    todayFormatted,
    stats,
    fulfillmentQueue,
    pendingReceipts,
    lowStockItems,
}: Props) {
    return (
        <ErpLayout title="Dashboard Gudang PT MAS">
            <PageHeader
                eyebrow={`Operasional Gudang & Pengiriman · ${todayFormatted}`}
                title="Dashboard Gudang PT MAS"
                subtitle="Siapkan pesanan bahan makanan rumah sakit, catat berat timbang aktual, konfirmasi barang masuk vendor (termasuk rusak/retur), dan pantau stok minimum."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href="/supply-orders"
                            routeName="supply-orders.index"
                            className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                        >
                            <Icon name="truck" className="h-4 w-4" />
                            Antrean Kirim RS ({stats.ready_to_fulfill})
                        </AppLink>
                        <AppLink
                            href="/material-receipts"
                            routeName="material-receipts.index"
                            className="inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                        >
                            <Icon name="inbox" className="h-4 w-4" />
                            Penerimaan Vendor ({stats.pending_receipts})
                        </AppLink>
                    </div>
                }
            />

            {/* KPI Gudang */}
            <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Antrean Kirim RS</p>
                    <p className="mt-1 text-2xl font-bold text-blue-700 tabular-nums">{stats.ready_to_fulfill}</p>
                    <p className="mt-0.5 text-xs text-muted">Menunggu timbang &amp; pengiriman</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Terkirim Hari Ini</p>
                    <p className="mt-1 text-2xl font-bold text-emerald-600 tabular-nums">{stats.delivered_today}</p>
                    <p className="mt-0.5 text-xs text-muted">Order RS selesai dikirim</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Penerimaan Vendor</p>
                    <p className="mt-1 text-2xl font-bold text-amber-600 tabular-nums">{stats.pending_receipts}</p>
                    <p className="mt-0.5 text-xs text-muted">Menunggu cek fisik &amp; retur</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Bahan Stok Kritis</p>
                    <p className="mt-1 text-2xl font-bold text-red-600 tabular-nums">{stats.low_stock_count}</p>
                    <p className="mt-0.5 text-xs text-muted">Di bawah batas minimum stok</p>
                </div>
            </div>

            <div className="mb-5 flex items-center gap-2 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-xs text-blue-900">
                <Icon name="lock" className="h-4 w-4 shrink-0 text-blue-700" />
                <span>Akses Gudang difokuskan pada fisik barang (timbang aktual kirim RS, penerimaan &amp; retur vendor, kartu stok). Perubahan harga beli pasar dan margin terkunci khusus untuk Admin/Owner.</span>
            </div>

            {/* Antrean Kirim RS */}
            <div className="mb-6 rounded-xl border border-line bg-white overflow-x-auto">
                <div className="flex items-center justify-between border-b border-line px-5 py-3.5">
                    <h2 className="text-sm font-bold text-ink">Antrean Persiapan &amp; Pengiriman Rumah Sakit</h2>
                    <AppLink
                        href="/supply-orders"
                        routeName="supply-orders.index"
                        className="text-xs font-semibold text-blue-700 hover:underline"
                    >
                        Lihat Semua Order
                    </AppLink>
                </div>
                <table className="w-full min-w-[680px] text-left text-sm">
                    <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th className="px-4 py-3">Order &amp; Surat Jalan</th>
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
                                const meta = STATUS_META[row.status] ?? { label: row.status, variant: 'neutral' as BadgeVariant };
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
                                        <td className="px-4 py-3 text-xs tabular-nums">{row.delivery_date}</td>
                                        <td className="px-4 py-3 text-right font-semibold tabular-nums">{row.items_count}</td>
                                        <td className="px-4 py-3">
                                            <Badge variant={meta.variant}>{meta.label}</Badge>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <AppLink
                                                href={`/supply-orders/${row.id}`}
                                                routeName="supply-orders.show"
                                                className="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700"
                                            >
                                                Timbang &amp; Kirim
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
                        <AppLink href="/material-receipts" routeName="material-receipts.index" className="text-xs font-semibold text-blue-700 hover:underline">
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
                                    className="flex items-center justify-between rounded-lg border border-line bg-slate-50/70 px-3.5 py-2.5 text-xs hover:border-blue-300"
                                >
                                    <div>
                                        <p className="font-semibold text-ink">{rc.supplier_name}</p>
                                        <p className="font-mono text-[11px] text-muted">{rc.receipt_number} · {rc.receipt_date}</p>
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
                        <AppLink href="/ingredients" routeName="ingredients.index" className="text-xs font-semibold text-blue-700 hover:underline">
                            Lihat Katalog
                        </AppLink>
                    </div>
                    {lowStockItems.length === 0 ? (
                        <p className="py-6 text-center text-xs text-muted">Seluruh 294 SKU bahan baku berada di atas batas minimum.</p>
                    ) : (
                        <div className="space-y-2">
                            {lowStockItems.map((it) => (
                                <div key={it.id} className="flex items-center justify-between rounded-lg border border-red-200 bg-red-50/50 px-3.5 py-2 text-xs">
                                    <span className="font-semibold text-ink">{it.name}</span>
                                    <span className="font-mono font-bold text-red-700">
                                        {it.current_stock} / min {it.minimum_stock} {it.unit}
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

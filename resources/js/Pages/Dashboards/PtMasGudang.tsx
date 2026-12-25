import AppLink from '@/Components/Navigation/AppLink';
import { Alert, AlertDescription, AlertTitle } from '@/Components/Ui/Alert';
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
        shopping_today_count?: number;
        overdue_fulfillment_count?: number;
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
    const shoppingToday = stats.shopping_today_count ?? 0;
    const overdueCount = stats.overdue_fulfillment_count ?? 0;
    const dateLabel = formatCompactDate(today ?? todayFormatted);
    const primaryCta: 'shopping' | 'receipts' | 'stock' | 'fulfill' =
        shoppingToday > 0
            ? 'shopping'
            : stats.pending_receipts > 0
              ? 'receipts'
              : stats.ready_to_fulfill > 0
                ? 'fulfill'
                : 'shopping';
    const ctaClass = (key: 'shopping' | 'receipts' | 'stock' | 'fulfill') =>
        key === primaryCta
            ? 'min-h-9 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white hover:bg-primary-dark'
            : 'min-h-9 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-outline bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50';

    return (
        <ErpLayout title="Beranda Gudang PT MAS">
            <PageHeader
                eyebrow={`Operasional Gudang & Pengiriman · ${dateLabel}`}
                title="Beranda Gudang PT MAS"
                subtitle="Siapkan daftar belanja hari ini, konfirmasi penerimaan barang, cek kartu stok, lalu selesaikan timbang aktual pesanan RS."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href="/shopping-list"
                            routeName="shopping-list.index"
                            className={ctaClass('shopping')}
                        >
                            <Icon name="cart" className="h-4 w-4" />
                            <span>{`Daftar Belanja (${shoppingToday})`}</span>
                        </AppLink>
                        <AppLink
                            href={stats.pending_receipts > 0 ? '/material-receipts?status=pending_confirmation' : '/material-receipts'}
                            routeName="material-receipts.index"
                            className={ctaClass('receipts')}
                        >
                            <Icon name="inbox" className="h-4 w-4" />
                            <span>{`Pembelian & Penerimaan (${stats.pending_receipts})`}</span>
                        </AppLink>
                        <AppLink
                            href="/stock-cards"
                            routeName="stock-cards.index"
                            className={ctaClass('stock')}
                        >
                            <Icon name="clipboard" className="h-4 w-4" />
                            <span>Kartu Stok</span>
                        </AppLink>
                        <AppLink
                            href="/supply-orders?tab=timbang"
                            routeName="supply-orders.index"
                            className={ctaClass('fulfill')}
                        >
                            <Icon name="truck" className="h-4 w-4" />
                            <span>{`Antrean Timbang (${stats.ready_to_fulfill})`}</span>
                        </AppLink>
                    </div>
                }
            />

            {overdueCount > 0 && (
                <Alert role="status" className="mb-5 border-danger-border bg-danger-bg text-danger-text">
                    <AlertTitle>{`${overdueCount} pesanan melewati jadwal kirim`}</AlertTitle>
                    <AlertDescription>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span>Periksa kebutuhan barang yang tertunda sebelum menyiapkan kiriman hari ini.</span>
                            <AppLink
                                href="/shopping-list?overdue=1"
                                routeName="shopping-list.index"
                                className="inline-flex min-h-8 items-center font-semibold underline"
                            >
                                Lihat Daftar Belanja Terlambat
                            </AppLink>
                        </div>
                    </AlertDescription>
                </Alert>
            )}

            {/* KPI Gudang dengan cakupan tanggal/status yang jelas */}
            <dl className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div className="rounded-xl border border-line bg-white p-4">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">{`Daftar Belanja · ${dateLabel}`}</dt>
                    <dd className="mt-1 text-2xl font-bold text-primary tabular-nums">{shoppingToday}</dd>
                    <dd className="mt-0.5 text-xs text-muted">PO terjadwal kirim hari ini</dd>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">Antrean Timbang (Semua)</dt>
                    <dd className="mt-1 text-2xl font-bold text-blue-700 tabular-nums">{stats.ready_to_fulfill}</dd>
                    <dd className="mt-0.5 text-xs text-muted">Menunggu timbang &amp; pengiriman</dd>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">{`Terkirim · ${dateLabel}`}</dt>
                    <dd className="mt-1 text-2xl font-bold text-emerald-600 tabular-nums">{stats.delivered_today}</dd>
                    <dd className="mt-0.5 text-xs text-muted">Realisasi selesai hari ini</dd>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">Pembelian &amp; Penerimaan</dt>
                    <dd className="mt-1 text-2xl font-bold text-amber-600 tabular-nums">{stats.pending_receipts}</dd>
                    <dd className="mt-0.5 text-xs text-muted">Menunggu cek fisik &amp; retur</dd>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">Bahan Stok Kritis</dt>
                    <dd className="mt-1 text-2xl font-bold text-red-600 tabular-nums">{stats.low_stock_count}</dd>
                    <dd className="mt-0.5 text-xs text-muted">Di bawah batas minimum stok</dd>
                </div>
            </dl>

            {/* Antrean Timbang */}
            <div className="mb-6 overflow-hidden rounded-xl border border-line bg-white">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3.5">
                    <h2 id="gudang-queue-heading" className="text-sm font-bold text-ink">
                        {`Antrean Persiapan & Pengiriman Rumah Sakit (${stats.ready_to_fulfill})`}
                    </h2>
                    <AppLink
                        href="/supply-orders?tab=timbang"
                        routeName="supply-orders.index"
                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center text-xs font-semibold text-blue-700 hover:underline"
                    >
                        Lihat Antrean Timbang
                    </AppLink>
                </div>

                {fulfillmentQueue.length === 0 ? (
                    <p className="px-4 py-8 text-center text-xs text-muted">
                        Tidak ada antrean timbang yang menunggu saat ini.
                    </p>
                ) : (
                    <>
                        {/* Mobile cards: tombol Timbang & Siapkan langsung terlihat tanpa geser tabel */}
                        <div className="divide-y divide-line md:hidden">
                            {fulfillmentQueue.map((row) => {
                                const meta = getSupplyOrderStatus(row.status);
                                const overdue = daysOverdue(row.delivery_date, today);
                                return (
                                    <div key={row.id} className="space-y-2.5 p-4 text-xs">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="font-semibold text-ink">{row.customer_name}</p>
                                                <p className="font-mono text-ink">{row.order_number}</p>
                                                {row.nota_number && (
                                                    <p className="font-mono text-[11px] text-blue-700">{row.nota_number}</p>
                                                )}
                                            </div>
                                            <AppLink
                                                href={`/supply-orders/${row.id}?from=gudang-dashboard`}
                                                routeName="supply-orders.show"
                                                className="inline-flex min-h-9 shrink-0 items-center rounded-lg bg-primary px-3 py-1.5 font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                            >
                                                Timbang &amp; Siapkan
                                            </AppLink>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5 text-[11px]">
                                            <Badge variant={meta.variant}>{meta.label}</Badge>
                                            {overdue > 0 && <Badge variant="danger">{`Lewat ${overdue} hari`}</Badge>}
                                            <span className="text-muted tabular-nums">{`Kirim ${formatCompactDate(row.delivery_date)} · ${row.items_count} item`}</span>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>

                        {/* Desktop table */}
                        <div
                            role="region"
                            tabIndex={0}
                            aria-labelledby="gudang-queue-heading"
                            className="hidden overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary md:block"
                        >
                            <table className="w-full min-w-[680px] text-left text-sm">
                                <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                                    <tr>
                                        <th scope="col" className="px-4 py-3">Pesanan &amp; Surat Jalan</th>
                                        <th scope="col" className="px-4 py-3">Rumah Sakit</th>
                                        <th scope="col" className="px-4 py-3">Tgl Kirim</th>
                                        <th scope="col" className="px-4 py-3 text-right">Jumlah Item</th>
                                        <th scope="col" className="px-4 py-3">Status</th>
                                        <th scope="col" className="px-4 py-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {fulfillmentQueue.map((row) => {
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
                                                        href={`/supply-orders/${row.id}?from=gudang-dashboard`}
                                                        routeName="supply-orders.show"
                                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex whitespace-nowrap items-center gap-1 rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-primary-dark"
                                                    >
                                                        Timbang &amp; Siapkan
                                                    </AppLink>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </div>

            {/* Penerimaan Vendor & Stok Kritis */}
            <div className="grid gap-6 lg:grid-cols-2">
                <div className="rounded-xl border border-line bg-white p-5">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-sm font-bold text-ink">Penerimaan Barang Vendor Menunggu Konfirmasi</h2>
                        <AppLink href="/material-receipts" routeName="material-receipts.index" className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center text-xs font-semibold text-blue-700 hover:underline">
                            Buka Pembelian &amp; Penerimaan
                        </AppLink>
                    </div>
                    {pendingReceipts.length === 0 ? (
                        <p className="py-6 text-center text-xs text-muted">Semua penerimaan barang vendor sudah dikonfirmasi.</p>
                    ) : (
                        <div className="space-y-2">
                            {pendingReceipts.map((rc) => (
                                <AppLink
                                    key={rc.id}
                                    href={`/material-receipts/${rc.id}?from=gudang-dashboard`}
                                    routeName="material-receipts.show"
                                    className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 flex items-center justify-between rounded-lg border border-outline bg-slate-50/70 px-3.5 py-2.5 text-xs hover:border-primary"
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
                                <div key={it.id} className="flex items-center justify-between gap-2 rounded-lg border border-red-200 bg-red-50/50 px-3.5 py-2 text-xs">
                                    <span className="min-w-0 truncate font-semibold text-ink">{it.name}</span>
                                    <span className="shrink-0 font-mono font-bold text-red-700 tabular-nums">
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

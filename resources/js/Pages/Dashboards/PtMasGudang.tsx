import { router } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import ActionQueueCard from '@/Components/Dashboard/ActionQueueCard';
import type { ActionQueueItem, DeliveryQuality } from '@/Components/Dashboard/types';
import { FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import { Alert, AlertDescription, AlertTitle } from '@/Components/Ui/Alert';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getSupplyOrderStatus } from '@/lib/statuses';
import { daysOverdue, formatCompactDate, formatDecimal, formatPurposeCode } from '@/lib/units';

interface CustomerOption {
    id: number;
    name: string;
    city?: string | null;
}

interface Props {
    todayFormatted: string;
    today?: string;
    customers?: CustomerOption[];
    selectedCustomerId?: string;
    stats: {
        ready_to_fulfill: number;
        shopping_today_count?: number;
        overdue_fulfillment_count?: number;
        delivered_today: number;
        pending_receipts: number;
        low_stock_count: number;
    };
    actionQueue?: ActionQueueItem[];
    deliveryQuality?: DeliveryQuality | null;
    fulfillmentQueue: Array<{
        id: number;
        customer_id?: number;
        order_number: string;
        external_po_number?: string | null;
        nota_number: string | null;
        nota_category?: string | null;
        customer_name: string;
        customer_city: string | null;
        delivery_date: string;
        status: string;
        items_count: number;
        shopping_url?: string;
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
    customers = [],
    selectedCustomerId = '',
    stats,
    actionQueue = [],
    deliveryQuality,
    fulfillmentQueue,
    pendingReceipts,
    lowStockItems,
}: Props) {
    const shoppingToday = stats.shopping_today_count ?? 0;
    const overdueCount = stats.overdue_fulfillment_count ?? 0;
    const dateLabel = formatCompactDate(today ?? todayFormatted);

    const handleHospitalFilter = (nextCustomerId: string) => {
        router.get(
            '/gudang/dashboard',
            nextCustomerId ? { customer_id: nextCustomerId } : {},
            { preserveScroll: true, preserveState: true },
        );
    };

    const shoppingBaseHref = selectedCustomerId
        ? `/shopping-list?customer_id=${encodeURIComponent(selectedCustomerId)}`
        : '/shopping-list';
    const suratJalanHref = selectedCustomerId
        ? `/supply-orders?tab=nota&customer_id=${encodeURIComponent(selectedCustomerId)}`
        : '/supply-orders?tab=nota';

    return (
        <ErpLayout title="Beranda Gudang PT MAS">
            <PageHeader
                eyebrow={`Operasional Gudang & Pengiriman · ${dateLabel}`}
                title="Beranda Gudang"
                subtitle="Pilih rumah sakit, kerjakan belanja dan packing, lalu terbitkan surat jalan tanpa harga jual."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <label htmlFor="gudang-rs-filter" className="sr-only">
                            Filter Rumah Sakit
                        </label>
                        <select
                            id="gudang-rs-filter"
                            value={selectedCustomerId}
                            onChange={(e) => handleHospitalFilter(e.target.value)}
                            className={`${FORM_INPUT_CLASS} h-10 w-full max-w-full rounded-full text-xs font-medium sm:w-auto sm:min-w-[200px]`}
                        >
                            <option value="">Semua Rumah Sakit</option>
                            {customers.map((rs) => (
                                <option key={rs.id} value={String(rs.id)}>
                                    {rs.city ? `${rs.name} (${rs.city})` : rs.name}
                                </option>
                            ))}
                        </select>
                        <AppLink
                            href={shoppingBaseHref}
                            routeName="shopping-list.index"
                            className="inline-flex h-10 items-center gap-1.5 rounded-full bg-primary px-4 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                        >
                            <Icon name="cart" className="h-4 w-4" />
                            <span>{`Belanja & Packing (${stats.ready_to_fulfill})`}</span>
                        </AppLink>
                        <AppLink
                            href={suratJalanHref}
                            routeName="supply-orders.index"
                            className="inline-flex h-10 items-center gap-1.5 rounded-full border border-outline bg-white px-4 text-xs font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                        >
                            <Icon name="file" className="h-4 w-4" />
                            <span>{`Surat Jalan (${stats.delivered_today})`}</span>
                        </AppLink>
                    </div>
                }
            />

            {overdueCount > 0 && (
                <Alert role="status" className="mb-5 border-danger-border bg-danger-bg text-danger-text">
                    <AlertTitle>{`${overdueCount} pesanan melewati jadwal kirim`}</AlertTitle>
                    <AlertDescription>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span>Prioritaskan belanja dan packing pesanan yang melewati jadwal kirim sebelum kiriman hari ini.</span>
                            <AppLink
                                href={
                                    selectedCustomerId
                                        ? `/shopping-list?overdue=1&customer_id=${encodeURIComponent(selectedCustomerId)}`
                                        : '/shopping-list?overdue=1'
                                }
                                routeName="shopping-list.index"
                                className="inline-flex min-h-8 items-center font-semibold underline"
                            >
                                Lihat Belanja Terlambat
                            </AppLink>
                        </div>
                    </AlertDescription>
                </Alert>
            )}

            {/* 3 Kartu Ringkas Operasional Gudang */}
            <dl className="mb-6 grid gap-4 sm:grid-cols-3">
                <div className="bento-card min-w-0 p-5">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">Siap Belanja &amp; Packing</dt>
                    <dd className="mt-1.5 text-3xl font-bold text-primary tabular-nums">{stats.ready_to_fulfill}</dd>
                    <dd className="mt-1 text-xs text-muted tabular-nums">
                        {`${shoppingToday} jadwal kirim ${dateLabel}`}
                    </dd>
                </div>
                <div className="bento-card min-w-0 p-5">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">{`Surat Jalan · ${dateLabel}`}</dt>
                    <dd className="mt-1.5 text-3xl font-bold text-mas-green tabular-nums">{stats.delivered_today}</dd>
                    <dd className="mt-1 text-xs text-muted">Pengiriman selesai hari ini</dd>
                </div>
                <div className="bento-card min-w-0 p-5">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">Penerimaan &amp; Stok Kritis</dt>
                    <dd className="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-2 tabular-nums">
                        <AppLink
                            href="/material-receipts"
                            routeName="material-receipts.index"
                            className="group inline-flex min-h-9 items-baseline gap-1.5 rounded-lg px-1.5 py-0.5 transition-colors hover:bg-amber-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                        >
                            <span className="text-3xl font-bold text-amber-600 group-hover:text-amber-700">{stats.pending_receipts}</span>
                            <span className="text-xs font-medium text-muted group-hover:text-ink">cek fisik</span>
                        </AppLink>
                        <AppLink
                            href="/stock-cards"
                            routeName="stock-cards.index"
                            className="group inline-flex min-h-9 items-baseline gap-1.5 rounded-lg px-1.5 py-0.5 transition-colors hover:bg-red-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                        >
                            <span className="text-3xl font-bold text-red-600 group-hover:text-red-700">{stats.low_stock_count}</span>
                            <span className="text-xs font-medium text-muted group-hover:text-ink">stok kritis</span>
                        </AppLink>
                    </dd>
                    <dd className="mt-1 text-xs text-muted">Klik angka untuk buka penerimaan vendor atau kartu stok</dd>
                </div>
            </dl>

            {/* Prioritas Operasional Gudang */}
            <ActionQueueCard
                items={actionQueue}
                title="Prioritas Gudang Hari Ini"
                subtitle="Urutan tugas terlambat, belanja hari ini, dan cek fisik yang perlu didahulukan."
            />

            {/* Kualitas Pengiriman & Akurasi Timbang (tanpa data harga) */}
            {deliveryQuality && (
                <section
                    aria-label={`Kualitas pengiriman ${deliveryQuality.period_label}`}
                    className="bento-card mb-6 grid grid-cols-1 gap-4 p-5 sm:grid-cols-2"
                >
                    <div className="min-w-0 space-y-1.5">
                        <div className="flex items-center justify-between gap-2 text-xs">
                            <span className="font-semibold text-ink">
                                {`Ketepatan Jadwal Kirim · ${deliveryQuality.period_label}`}
                            </span>
                            <Badge variant={deliveryQuality.on_time_rate_pct != null && deliveryQuality.on_time_rate_pct >= 90 ? 'success' : 'neutral'}>
                                {deliveryQuality.on_time_rate_pct != null
                                    ? `${formatDecimal(deliveryQuality.on_time_rate_pct, 1)}%`
                                    : '-'}
                            </Badge>
                        </div>
                        <progress
                            className="mas-progress h-2 w-full"
                            max={100}
                            value={deliveryQuality.on_time_rate_pct ?? 0}
                            aria-label="Persentase pengiriman tepat waktu"
                            style={{ '--progress-bar-fill': '#15803D', '--progress-bar-track': '#ECEEF1' } as CSSProperties}
                        />
                        <p className="text-xs text-muted tabular-nums">
                            {`${deliveryQuality.on_time_count} tepat waktu · ${deliveryQuality.late_count} terlambat (${deliveryQuality.total_delivered} kiriman)`}
                        </p>
                    </div>

                    <div className="min-w-0 space-y-1.5">
                        <div className="flex items-center justify-between gap-2 text-xs">
                            <span className="font-semibold text-ink">
                                {`Akurasi Timbang · ${deliveryQuality.period_label}`}
                            </span>
                            <Badge variant={deliveryQuality.exact_rate_pct != null && deliveryQuality.exact_rate_pct >= 90 ? 'success' : 'neutral'}>
                                {deliveryQuality.exact_rate_pct != null
                                    ? `${formatDecimal(deliveryQuality.exact_rate_pct, 1)}%`
                                    : '-'}
                            </Badge>
                        </div>
                        <progress
                            className="mas-progress h-2 w-full"
                            max={100}
                            value={deliveryQuality.exact_rate_pct ?? 0}
                            aria-label="Persentase akurasi berat kirim"
                            style={{ '--progress-bar-fill': '#14532D', '--progress-bar-track': '#ECEEF1' } as CSSProperties}
                        />
                        <p className="text-xs text-muted tabular-nums">
                            {`${deliveryQuality.exact_count} sesuai PO · ${deliveryQuality.short_count} kurang · ${deliveryQuality.over_count} lebih`}
                        </p>
                    </div>
                </section>
            )}

            {/* Antrean Belanja & Packing per Rumah Sakit */}
            <div className="bento-card mb-6 overflow-hidden">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-4">
                    <div>
                        <h2 id="gudang-queue-heading" className="text-sm font-bold text-ink">
                            {`Antrean Belanja & Packing Rumah Sakit (${stats.ready_to_fulfill})`}
                        </h2>
                        <p className="text-xs text-muted">
                            Klik Belanja &amp; Packing untuk langsung mencatat nota belanja pasar, timbang kirim, dan surat jalan.
                        </p>
                    </div>
                    <AppLink
                        href={shoppingBaseHref}
                        routeName="shopping-list.index"
                        className="inline-flex min-h-8 items-center rounded-full border border-outline bg-white px-3.5 text-xs font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        Buka Daftar Belanja
                    </AppLink>
                </div>

                {fulfillmentQueue.length === 0 ? (
                    <p className="px-4 py-8 text-center text-xs text-muted">
                        Tidak ada antrean belanja atau pengiriman RS yang menunggu pada filter ini.
                    </p>
                ) : (
                    <>
                        {/* Mobile cards */}
                        <div className="divide-y divide-line md:hidden">
                            {fulfillmentQueue.map((row) => {
                                const meta = getSupplyOrderStatus(row.status);
                                const overdue = daysOverdue(row.delivery_date, today);
                                const purposeCode = formatPurposeCode(row.nota_category);
                                const actionHref =
                                    row.shopping_url ??
                                    `/shopping-list?${row.customer_id ? `customer_id=${row.customer_id}&` : ''}order_id=${row.id}`;
                                return (
                                    <div key={row.id} className="space-y-2.5 p-4 text-xs">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="font-semibold text-ink">{row.customer_name}</p>
                                                <p className="font-mono text-ink">{row.external_po_number || row.order_number}</p>
                                                {row.nota_category && (
                                                    <p className="text-xs text-muted">
                                                        {purposeCode ? `${row.nota_category} (${purposeCode})` : row.nota_category}
                                                    </p>
                                                )}
                                            </div>
                                            <AppLink
                                                href={actionHref}
                                                routeName="shopping-list.index"
                                                className="inline-flex min-h-9 shrink-0 items-center rounded-full bg-primary px-3.5 py-1.5 font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                            >
                                                Belanja &amp; Packing
                                            </AppLink>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5 text-xs">
                                            <Badge variant={meta.variant}>{meta.label}</Badge>
                                            {overdue > 0 && <Badge variant="danger">{`Lewat ${overdue} hari`}</Badge>}
                                            <span className="text-muted tabular-nums">{`Kirim ${formatCompactDate(row.delivery_date)} · ${row.items_count} bahan`}</span>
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
                            <table className="w-full min-w-[720px] text-left text-sm">
                                <thead className="border-b border-line bg-surface-low/70 text-xs font-semibold uppercase tracking-wider text-muted">
                                    <tr>
                                        <th scope="col" className="px-4 py-3">Rumah Sakit</th>
                                        <th scope="col" className="px-4 py-3">PO / Surat Jalan</th>
                                        <th scope="col" className="px-4 py-3">Peruntukan</th>
                                        <th scope="col" className="px-4 py-3">Tgl Kirim</th>
                                        <th scope="col" className="px-4 py-3 text-right">Bahan</th>
                                        <th scope="col" className="px-4 py-3">Status</th>
                                        <th scope="col" className="px-4 py-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {fulfillmentQueue.map((row) => {
                                        const meta = getSupplyOrderStatus(row.status);
                                        const overdue = daysOverdue(row.delivery_date, today);
                                        const purposeCode = formatPurposeCode(row.nota_category);
                                        const actionHref =
                                            row.shopping_url ??
                                            `/shopping-list?${row.customer_id ? `customer_id=${row.customer_id}&` : ''}order_id=${row.id}`;
                                        return (
                                            <tr key={row.id} className="hover:bg-surface-low/65">
                                                <td className="px-4 py-3">
                                                    <div className="font-semibold text-ink">{row.customer_name}</div>
                                                    {row.customer_city && <div className="text-xs text-muted">{row.customer_city}</div>}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="font-mono text-xs font-bold text-ink">{row.external_po_number || row.order_number}</div>
                                                    {row.nota_number && (
                                                        <div className="font-mono text-xs text-primary">{row.nota_number}</div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-xs text-ink">
                                                    {row.nota_category ? (
                                                        <Badge variant="neutral">
                                                            {purposeCode ? `${row.nota_category} (${purposeCode})` : row.nota_category}
                                                        </Badge>
                                                    ) : (
                                                        <span className="text-muted">Umum</span>
                                                    )}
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
                                                        href={actionHref}
                                                        routeName="shopping-list.index"
                                                        className="inline-flex min-h-8 whitespace-nowrap items-center gap-1 rounded-full bg-primary px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                                    >
                                                        Belanja &amp; Packing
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
                <div className="bento-card min-w-0 p-5">
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <h2 className="text-sm font-bold text-ink">Penerimaan Barang Vendor Menunggu Konfirmasi</h2>
                        <AppLink href="/material-receipts" routeName="material-receipts.index" className="min-h-8 min-w-8 shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center text-xs font-semibold text-primary hover:underline">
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
                                    href={`/material-receipts/${rc.id}?from=gudang-dashboard`}
                                    routeName="material-receipts.show"
                                    className="bento-interactive flex min-h-10 items-center justify-between gap-2 rounded-xl border border-line bg-white px-3.5 py-2.5 text-xs shadow-card hover:border-outline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                                >
                                    <div className="min-w-0">
                                        <p className="break-words font-semibold text-ink">{rc.supplier_name}</p>
                                        <p className="font-mono text-xs text-muted">{rc.receipt_number} · {formatCompactDate(rc.receipt_date)}</p>
                                    </div>
                                    <Badge variant="warning">Cek Fisik</Badge>
                                </AppLink>
                            ))}
                        </div>
                    )}
                </div>

                <div className="bento-card min-w-0 p-5">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-sm font-bold text-ink">Peringatan Stok Minimum Bahan</h2>
                        <AppLink href="/ingredients" routeName="ingredients.index" className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center text-xs font-semibold text-mas-green hover:underline">
                            Lihat Katalog
                        </AppLink>
                    </div>
                    {lowStockItems.length === 0 ? (
                        <p className="py-6 text-center text-xs text-muted">Semua bahan baku berada di atas batas minimum.</p>
                    ) : (
                        <div className="space-y-2">
                            {lowStockItems.map((it) => (
                                <AppLink
                                    key={it.id}
                                    href={`/stock-cards?ingredient_id=${encodeURIComponent(String(it.id))}`}
                                    routeName="stock-cards.index"
                                    className="flex min-h-10 items-center justify-between gap-2 rounded-lg border border-red-200/70 bg-red-50/40 px-3.5 py-2 text-xs transition-colors hover:border-red-300 hover:bg-red-50/75 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                >
                                    <span className="min-w-0 truncate font-semibold text-ink">{it.name}</span>
                                    <span className="shrink-0 font-semibold text-red-700 tabular-nums">
                                        {`${formatDecimal(it.current_stock, 3)} / min ${formatDecimal(it.minimum_stock, 3)} ${it.unit}`}
                                    </span>
                                </AppLink>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </ErpLayout>
    );
}

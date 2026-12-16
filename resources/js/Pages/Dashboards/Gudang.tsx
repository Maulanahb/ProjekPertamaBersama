import type { ChartConfiguration, Plugin, ScriptableContext } from 'chart.js';
import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { GudangDashboardProps } from '@/types/dashboard';

const TX_TONE: Record<string, { classes: string; label: string }> = {
    in: { classes: 'bg-success-bg text-success-text', label: 'Masuk' },
    out: { classes: 'bg-info-bg text-info-text', label: 'Keluar' },
    adjustment: {
        classes: 'bg-warning-bg text-warning-text',
        label: 'Penyesuaian',
    },
};

const SECONDARY_BTN =
    'inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary/5 px-5 py-2.5 text-body font-medium text-primary transition hover:bg-primary/10';

const CHART_COLORS = {
    primary: '#7C5CE0',
    accent: '#06B6D4',
    accentDark: '#0891B2',
    warning: '#B45309',
    danger: '#B91C1C',
    ink: '#1E1B4B',
    muted: '#6B7280',
    line: '#ECE8F7',
};

const QTY_FMT = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});

const RATE_FMT = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
});

function formatK(value: number | string): string {
    const num = Number(value);
    if (!Number.isFinite(num)) {
        return String(value);
    }
    return num >= 1000
        ? `${(num / 1000).toLocaleString('id-ID', { maximumFractionDigits: 1 })}k`
        : num.toLocaleString('id-ID');
}

function barGradient(hex: string) {
    return (ctx: ScriptableContext<'bar'>) => {
        const area = ctx.chart.chartArea;
        if (!area) {
            return hex;
        }
        const gradient = ctx.chart.ctx.createLinearGradient(
            0,
            area.top,
            0,
            area.bottom,
        );
        gradient.addColorStop(0, hex);
        gradient.addColorStop(1, `${hex}73`);
        return gradient;
    };
}

export default function Gudang({
    todayFormatted,
    attentionCount,
    pendingReceiptCount,
    safeRate,
    stockSummary,
    flowChart,
    metrics,
    pendingReceipts,
    pendingRequests,
    incomingOrders,
    lowStockItems,
    recentTransactions,
}: GudangDashboardProps) {
    const { auth } = usePage().props;
    const userName = auth.user?.name ?? 'Staf Gudang';

    const flowConfig = useMemo<ChartConfiguration<'bar' | 'line'>>(() => {
        const lastIndex = flowChart.length - 1;
        const avgOut = flowChart.length
            ? flowChart.reduce((sum, item) => sum + Number(item.out), 0) /
              flowChart.length
            : 0;

        const dayLabelsPlugin: Plugin<'bar' | 'line'> = {
            id: 'dayLabels',
            afterDraw(chart) {
                const { ctx, chartArea, scales } = chart;
                if (!chartArea || !scales.x) {
                    return;
                }
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'alphabetic';
                flowChart.forEach((item, index) => {
                    const x = scales.x.getPixelForValue(index);
                    const isToday = index === lastIndex;
                    ctx.fillStyle = isToday
                        ? CHART_COLORS.primary
                        : CHART_COLORS.ink;
                    ctx.font =
                        "700 13px 'Plus Jakarta Sans', Inter, sans-serif";
                    ctx.fillText(item.label, x, chartArea.bottom + 22);
                    ctx.fillStyle = isToday
                        ? CHART_COLORS.primary
                        : CHART_COLORS.muted;
                    ctx.font = `${isToday ? '600 ' : '400 '}11px Inter, sans-serif`;
                    ctx.fillText(
                        isToday ? 'Hari Ini' : item.date,
                        x,
                        chartArea.bottom + 39,
                    );
                });
                ctx.restore();
            },
        };

        return {
            type: 'bar',
            plugins: [dayLabelsPlugin],
            data: {
                labels: flowChart.map((item) => item.label),
                datasets: [
                    {
                        type: 'line',
                        label: 'Tren Keluar',
                        data: flowChart.map((item) => item.out),
                        borderColor: CHART_COLORS.accentDark,
                        borderWidth: 2.5,
                        cubicInterpolationMode: 'monotone',
                        pointRadius: 0,
                        pointHoverRadius: 0,
                        fill: true,
                        backgroundColor: `${CHART_COLORS.primary}14`,
                        order: 0,
                    },
                    {
                        type: 'line',
                        label: 'Rata-rata Keluar',
                        data: flowChart.map(() => avgOut),
                        borderColor: CHART_COLORS.muted,
                        borderWidth: 1,
                        borderDash: [6, 4],
                        pointRadius: 0,
                        pointHoverRadius: 0,
                        fill: false,
                        order: 0,
                    },
                    {
                        type: 'bar',
                        label: 'Bahan Masuk',
                        data: flowChart.map((item) => item.in),
                        backgroundColor: barGradient(CHART_COLORS.primary),
                        borderRadius: { topLeft: 6, topRight: 6 },
                        borderSkipped: false,
                        barPercentage: 0.9,
                        categoryPercentage: 0.6,
                        maxBarThickness: 16,
                        order: 1,
                    },
                    {
                        type: 'bar',
                        label: 'Bahan Keluar',
                        data: flowChart.map((item) => item.out),
                        backgroundColor: barGradient(CHART_COLORS.accent),
                        borderRadius: { topLeft: 6, topRight: 6 },
                        borderSkipped: false,
                        barPercentage: 0.9,
                        categoryPercentage: 0.6,
                        maxBarThickness: 16,
                        order: 1,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { bottom: 48 } },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        filter: (item) => item.dataset.type !== 'line',
                        backgroundColor: CHART_COLORS.ink,
                        padding: 10,
                        cornerRadius: 12,
                        callbacks: {
                            label: (ctx) =>
                                `${ctx.dataset.label}: ${Number(ctx.parsed.y ?? 0).toLocaleString('id-ID')}`,
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        border: { display: false },
                        ticks: { display: false },
                    },
                    y: {
                        beginAtZero: true,
                        border: { display: false },
                        grid: { color: CHART_COLORS.line },
                        ticks: {
                            color: CHART_COLORS.muted,
                            font: {
                                family: 'Inter, ui-sans-serif, system-ui, sans-serif',
                                size: 11,
                            },
                            precision: 0,
                            callback: (val) => formatK(val),
                        },
                    },
                },
            },
        };
    }, [flowChart]);

    const stockConfig = useMemo<ChartConfiguration<'doughnut'>>(
        () => ({
            type: 'doughnut',
            data: {
                labels: ['Aman', 'Menipis', 'Habis'],
                datasets: [
                    {
                        data: [
                            stockSummary.safe,
                            stockSummary.low,
                            stockSummary.out,
                        ],
                        backgroundColor: [
                            CHART_COLORS.primary,
                            CHART_COLORS.warning,
                            CHART_COLORS.danger,
                        ],
                        borderWidth: 0,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '75%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: CHART_COLORS.ink,
                        cornerRadius: 12,
                        callbacks: {
                            label: (ctx) => `${ctx.label}: ${ctx.parsed} bahan`,
                        },
                    },
                },
            },
        }),
        [stockSummary],
    );

    return (
        <ErpLayout title="Dashboard Gudang">
            <PageHeader
                eyebrow="Dashboard Gudang"
                title={`Halo, ${userName}`}
                subtitle="Pantau stok bahan baku, permintaan dari dapur, dan penerimaan dari supplier."
                actions={
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="hidden items-center gap-2.5 rounded-full border border-line bg-white px-5 py-2.5 sm:inline-flex">
                            <Icon
                                name="calendar"
                                className="h-4 w-4 text-primary"
                            />
                            <span className="text-label uppercase text-muted">
                                Tanggal operasional
                            </span>
                            <span className="font-display text-body font-semibold text-ink">
                                {todayFormatted}
                            </span>
                        </div>
                        <AppLink
                            href={route('stock-cards.index')}
                            routeName="stock-cards.index"
                            className={SECONDARY_BTN}
                        >
                            Kartu Stok
                        </AppLink>
                        <Button
                            href={route('material-receipts.index', {
                                status: 'pending_confirmation',
                            })}
                            routeName="material-receipts.index"
                        >
                            <Icon name="check" className="h-4 w-4" />
                            <span>Konfirmasi Penerimaan</span>
                        </Button>
                    </div>
                }
            />

            <div className="space-y-6">
                <FlashAlert />

                {/* Kartu metrik */}
                <section
                    className="grid grid-cols-2 gap-4 xl:grid-cols-4"
                    aria-label="Ringkasan gudang"
                >
                    {metrics.map((metric) => (
                        <AppLink
                            key={metric.label}
                            href={metric.href}
                            className="rounded-card border border-line bg-white p-5 shadow-card transition hover:border-primary/40 focus:outline-none focus:ring-2 focus:ring-primary/30"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <div className="text-label uppercase text-muted">
                                        {metric.label}
                                    </div>
                                    <div
                                        className={`mt-2 font-display text-h1 ${metric.valueClass}`}
                                    >
                                        {metric.value}
                                    </div>
                                </div>
                                <span
                                    className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-input ${
                                        metric.icon === 'warning' &&
                                        attentionCount > 0
                                            ? 'bg-danger-bg text-danger-text'
                                            : 'bg-info-bg text-primary'
                                    }`}
                                >
                                    <Icon
                                        name={metric.icon}
                                        className="h-5 w-5"
                                    />
                                </span>
                            </div>
                            <div className="mt-1 text-small text-muted">
                                {metric.caption}
                            </div>
                        </AppLink>
                    ))}
                </section>

                {/* Grafik arus bahan + kondisi stok */}
                <section className="grid grid-cols-1 gap-6 xl:grid-cols-3">
                    <Card className="xl:col-span-2">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 className="font-display text-h3 text-ink">
                                    Arus bahan masuk dan keluar
                                </h2>
                                <p className="text-small text-muted">
                                    Total volume penerimaan dan pengeluaran
                                    selama 7 hari terakhir.
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-4 text-small text-muted">
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-full bg-primary" />
                                    Masuk
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-full bg-accent" />
                                    Keluar
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="w-4 border-t-2 border-dashed border-muted" />
                                    Rata-rata keluar
                                </span>
                            </div>
                        </div>

                        <div className="relative mt-5 h-72">
                            <ChartCanvas
                                config={flowConfig}
                                ariaLabel="Grafik bahan masuk dan keluar 7 hari terakhir"
                            />
                        </div>
                    </Card>

                    <Card>
                        <h2 className="font-display text-h3 text-ink">
                            Kondisi stok
                        </h2>
                        <p className="text-small text-muted">
                            Perbandingan bahan aman, menipis, dan habis.
                        </p>

                        <div className="relative mx-auto my-6 h-48">
                            <ChartCanvas
                                config={stockConfig}
                                ariaLabel="Grafik donat kondisi stok bahan baku"
                            />
                            <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                                <span className="font-display text-h2 text-primary">
                                    {RATE_FMT.format(safeRate)}%
                                </span>
                                <span className="text-small text-muted">
                                    Stok aman
                                </span>
                            </div>
                        </div>

                        <dl className="space-y-2">
                            <div className="flex items-center justify-between rounded-input bg-canvas px-4 py-3">
                                <dt className="flex items-center gap-2 text-small text-muted">
                                    <span className="h-2.5 w-2.5 rounded-full bg-primary" />
                                    Aman
                                </dt>
                                <dd className="font-display text-body font-semibold text-ink">
                                    {stockSummary.safe}{' '}
                                    <span className="font-sans text-small font-normal text-muted">
                                        bahan
                                    </span>
                                </dd>
                            </div>
                            <div className="flex items-center justify-between rounded-input bg-canvas px-4 py-3">
                                <dt className="flex items-center gap-2 text-small text-muted">
                                    <span className="h-2.5 w-2.5 rounded-full bg-warning-text" />
                                    Menipis
                                </dt>
                                <dd className="font-display text-body font-semibold text-warning-text">
                                    {stockSummary.low}{' '}
                                    <span className="font-sans text-small font-normal text-muted">
                                        bahan
                                    </span>
                                </dd>
                            </div>
                            <div className="flex items-center justify-between rounded-input bg-canvas px-4 py-3">
                                <dt className="flex items-center gap-2 text-small text-muted">
                                    <span className="h-2.5 w-2.5 rounded-full bg-danger-text" />
                                    Habis
                                </dt>
                                <dd className="font-display text-body font-semibold text-danger-text">
                                    {stockSummary.out}{' '}
                                    <span className="font-sans text-small font-normal text-muted">
                                        bahan
                                    </span>
                                </dd>
                            </div>
                        </dl>
                    </Card>
                </section>

                {/* Antrean Konfirmasi Penerimaan Bahan */}
                <section>
                    <Card padding={false} className="overflow-hidden">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-6 py-5">
                            <div>
                                <h2 className="font-display text-h3 text-ink">
                                    Penerimaan bahan menunggu konfirmasi
                                </h2>
                                <p className="text-small text-muted">
                                    Draft penerimaan dari Admin (baik dengan PO
                                    maupun penerimaan langsung tanpa PO) yang
                                    menunggu pemeriksaan fisik.
                                </p>
                            </div>
                            <AppLink
                                href={route('material-receipts.index', {
                                    status: 'pending_confirmation',
                                })}
                                routeName="material-receipts.index"
                                className="shrink-0 text-small font-medium text-primary transition hover:text-primary-dark"
                            >
                                Lihat antrean ({pendingReceiptCount})
                            </AppLink>
                        </div>

                        {pendingReceipts.length === 0 ? (
                            <div className="px-6 py-10 text-center">
                                <p className="font-medium text-ink">
                                    Tidak ada penerimaan yang menunggu
                                    konfirmasi.
                                </p>
                                <p className="mt-1 text-small text-muted">
                                    Penerimaan PO maupun penerimaan langsung
                                    dari Admin akan muncul di sini.
                                </p>
                            </div>
                        ) : (
                            pendingReceipts.map((rc) => (
                                <AppLink
                                    key={rc.id}
                                    href={route(
                                        'material-receipts.show',
                                        rc.id,
                                    )}
                                    routeName="material-receipts.show"
                                    className="flex flex-wrap items-center justify-between gap-4 border-b border-line px-6 py-4 transition last:border-b-0 hover:bg-primary/5"
                                >
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2 font-medium text-ink">
                                            <span>{rc.receipt_number}</span>
                                            {rc.po_number ? (
                                                <span className="rounded-md bg-info-bg px-2 py-0.5 text-[11px] font-semibold uppercase text-info-text">
                                                    PO {rc.po_number}
                                                </span>
                                            ) : (
                                                <span className="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold uppercase text-slate-700">
                                                    Penerimaan Langsung
                                                </span>
                                            )}
                                        </div>
                                        <div className="mt-0.5 truncate text-small text-muted">
                                            {rc.supplier_name} &middot;{' '}
                                            {rc.receipt_date}
                                            {rc.creator_name
                                                ? ` · Diinput ${rc.creator_name}`
                                                : ''}
                                        </div>
                                    </div>
                                    <span className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-warning-bg px-3 py-1 text-label uppercase text-warning-text">
                                        <span className="h-1.5 w-1.5 rounded-full bg-warning-text" />
                                        Konfirmasi / Tolak
                                    </span>
                                </AppLink>
                            ))
                        )}
                    </Card>
                </section>

                {/* Antrean kerja gudang */}
                <section className="grid grid-cols-1 gap-6 xl:grid-cols-2">
                    <Card padding={false} className="overflow-hidden">
                        <div className="flex items-center justify-between gap-3 border-b border-line px-6 py-5">
                            <div>
                                <h2 className="font-display text-h3 text-ink">
                                    Permintaan bahan dari dapur
                                </h2>
                                <p className="text-small text-muted">
                                    Menunggu verifikasi dan serah terima.
                                </p>
                            </div>
                            <AppLink
                                href={route('material-requests.index')}
                                routeName="material-requests.index"
                                className="shrink-0 text-small font-medium text-primary transition hover:text-primary-dark"
                            >
                                Lihat semua
                            </AppLink>
                        </div>

                        {pendingRequests.length === 0 ? (
                            <div className="px-6 py-12 text-center">
                                <p className="font-medium text-ink">
                                    Tidak ada permintaan yang menunggu.
                                </p>
                                <p className="mt-1 text-small text-muted">
                                    Permintaan baru dari dapur akan muncul di
                                    sini.
                                </p>
                            </div>
                        ) : (
                            pendingRequests.map((req) => (
                                <AppLink
                                    key={req.id}
                                    href={route(
                                        'material-requests.show',
                                        req.id,
                                    )}
                                    routeName="material-requests.show"
                                    className="flex items-center justify-between gap-4 border-b border-line px-6 py-4 transition last:border-b-0 hover:bg-primary/5"
                                >
                                    <div className="min-w-0">
                                        <div className="font-medium text-ink">
                                            {req.title}
                                        </div>
                                        <div className="truncate text-small text-muted">
                                            Diajukan {req.created_at ?? '-'}
                                            {req.requested_by
                                                ? ` · ${req.requested_by}`
                                                : ''}
                                        </div>
                                    </div>
                                    <span className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-warning-bg px-2.5 py-1 text-label uppercase text-warning-text">
                                        <span className="h-1.5 w-1.5 rounded-full bg-warning-text" />
                                        Menunggu
                                    </span>
                                </AppLink>
                            ))
                        )}
                    </Card>

                    <Card padding={false} className="overflow-hidden">
                        <div className="flex items-center justify-between gap-3 border-b border-line px-6 py-5">
                            <div>
                                <h2 className="font-display text-h3 text-ink">
                                    Pesanan menunggu diterima
                                </h2>
                                <p className="text-small text-muted">
                                    Purchase order yang belum selesai diterima.
                                </p>
                            </div>
                            <AppLink
                                href={route('purchase-orders.index')}
                                routeName="purchase-orders.index"
                                className="shrink-0 text-small font-medium text-primary transition hover:text-primary-dark"
                            >
                                Lihat semua
                            </AppLink>
                        </div>

                        {incomingOrders.length === 0 ? (
                            <div className="px-6 py-12 text-center">
                                <p className="font-medium text-ink">
                                    Tidak ada pesanan yang menunggu.
                                </p>
                                <p className="mt-1 text-small text-muted">
                                    Pesanan ke supplier yang belum diterima akan
                                    muncul di sini.
                                </p>
                            </div>
                        ) : (
                            incomingOrders.map((po) => (
                                <AppLink
                                    key={po.id}
                                    href={route('purchase-orders.show', po.id)}
                                    routeName="purchase-orders.show"
                                    className="flex items-center justify-between gap-4 border-b border-line px-6 py-4 transition last:border-b-0 hover:bg-primary/5"
                                >
                                    <div className="min-w-0">
                                        <div className="font-medium text-ink">
                                            {po.order_number}
                                        </div>
                                        <div className="truncate text-small text-muted">
                                            {po.vendor_name} &middot;{' '}
                                            {po.created_at ?? '-'}
                                        </div>
                                    </div>
                                    <span className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-info-bg px-2.5 py-1 text-label uppercase text-info-text">
                                        <span className="h-1.5 w-1.5 rounded-full bg-info-text" />
                                        {po.status_label}
                                    </span>
                                </AppLink>
                            ))
                        )}
                    </Card>
                </section>

                {/* Peringatan stok */}
                <Card padding={false} className="overflow-hidden">
                    <div className="flex flex-col gap-2 border-b border-line px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="font-display text-h3 text-ink">
                                Peringatan stok
                            </h2>
                            <p className="text-small text-muted">
                                Bahan yang stoknya di bawah batas minimum.
                            </p>
                        </div>
                        {attentionCount > 0 && (
                            <span className="inline-flex w-fit items-center rounded-full bg-danger-bg px-3 py-1 text-label uppercase text-danger-text">
                                {attentionCount} bahan perlu tindakan
                            </span>
                        )}
                    </div>

                    {lowStockItems.length === 0 ? (
                        <div className="px-6 py-12 text-center">
                            <p className="font-medium text-ink">
                                Semua stok bahan di atas batas minimum.
                            </p>
                        </div>
                    ) : (
                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Daftar bahan dengan stok di bawah batas minimum"
                            className="table-region overflow-x-auto"
                        >
                            <table className="min-w-full text-body">
                                <thead className="bg-primary/5">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Bahan
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Level Stok
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Stok
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Minimum
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Status
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white">
                                    {lowStockItems.map((item) => {
                                        const isOut = item.current_stock <= 0;
                                        const pct =
                                            item.minimum_stock > 0
                                                ? Math.min(
                                                      100,
                                                      Math.round(
                                                          (item.current_stock /
                                                              item.minimum_stock) *
                                                              100,
                                                      ),
                                                  )
                                                : 0;

                                        return (
                                            <tr
                                                key={item.id}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <AppLink
                                                        href={route(
                                                            'ingredients.show',
                                                            item.id,
                                                        )}
                                                        routeName="ingredients.show"
                                                        className="font-medium text-primary transition hover:text-primary-dark"
                                                    >
                                                        {item.name}
                                                    </AppLink>
                                                </td>
                                                <td className="px-6 py-4">
                                                    <div
                                                        className="h-2 w-40 overflow-hidden rounded-full bg-canvas"
                                                        role="progressbar"
                                                        aria-valuenow={pct}
                                                        aria-valuemin={0}
                                                        aria-valuemax={100}
                                                        aria-label={`Stok ${item.name} terhadap batas minimum`}
                                                    >
                                                        <div
                                                            className={`h-full rounded-full ${
                                                                isOut
                                                                    ? 'bg-danger-text'
                                                                    : 'bg-warning-text'
                                                            }`}
                                                            style={{
                                                                width: `${pct}%`,
                                                            }}
                                                        />
                                                    </div>
                                                </td>
                                                <td
                                                    className={`whitespace-nowrap px-6 py-4 text-right font-medium ${
                                                        isOut
                                                            ? 'text-danger-text'
                                                            : 'text-warning-text'
                                                    }`}
                                                >
                                                    {QTY_FMT.format(
                                                        item.current_stock,
                                                    )}{' '}
                                                    <span className="text-small font-normal text-muted">
                                                        {item.unit}
                                                    </span>
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-right text-ink">
                                                    {QTY_FMT.format(
                                                        item.minimum_stock,
                                                    )}{' '}
                                                    <span className="text-small text-muted">
                                                        {item.unit}
                                                    </span>
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <span
                                                        className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-label uppercase ${
                                                            isOut
                                                                ? 'bg-danger-bg text-danger-text'
                                                                : 'bg-warning-bg text-warning-text'
                                                        }`}
                                                    >
                                                        <span
                                                            className={`h-1.5 w-1.5 rounded-full ${
                                                                isOut
                                                                    ? 'bg-danger-text'
                                                                    : 'bg-warning-text'
                                                            }`}
                                                        />
                                                        {isOut
                                                            ? 'Stok habis'
                                                            : 'Menipis'}
                                                    </span>
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-right text-small font-medium">
                                                    <AppLink
                                                        href={route(
                                                            'purchase-orders.create',
                                                            {
                                                                ingredient_id:
                                                                    item.id,
                                                            },
                                                        )}
                                                        routeName="purchase-orders.create"
                                                        className="text-primary transition hover:text-primary-dark"
                                                    >
                                                        Buat PO
                                                    </AppLink>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>

                {/* Aktivitas stok terbaru */}
                <Card padding={false} className="overflow-hidden">
                    <div className="flex flex-col gap-2 border-b border-line px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="font-display text-h3 text-ink">
                                Aktivitas stok terbaru
                            </h2>
                            <p className="text-small text-muted">
                                Mutasi bahan masuk, keluar, dan penyesuaian.
                            </p>
                        </div>
                        <AppLink
                            href={route('stock-cards.index')}
                            routeName="stock-cards.index"
                            className="text-small font-medium text-primary transition hover:text-primary-dark"
                        >
                            Buka kartu stok
                        </AppLink>
                    </div>

                    {recentTransactions.length === 0 ? (
                        <div className="px-6 py-12 text-center">
                            <p className="font-medium text-ink">
                                Belum ada mutasi stok.
                            </p>
                        </div>
                    ) : (
                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Daftar aktivitas mutasi stok terbaru"
                            className="table-region overflow-x-auto"
                        >
                            <table className="min-w-full text-body">
                                <thead className="bg-primary/5">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Waktu
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Bahan
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Tipe
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Jumlah
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white">
                                    {recentTransactions.map((tx) => {
                                        const tone = TX_TONE[tx.type] ?? {
                                            classes: 'bg-canvas text-muted',
                                            label: tx.type,
                                        };

                                        return (
                                            <tr
                                                key={tx.id}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <div className="font-medium text-ink">
                                                        {tx.time}
                                                    </div>
                                                    <div className="text-small text-muted">
                                                        {tx.date}
                                                    </div>
                                                </td>
                                                <td className="px-6 py-4 font-medium text-ink">
                                                    {tx.ingredient_name}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <span
                                                        className={`inline-flex rounded-full px-2.5 py-1 text-label uppercase ${tone.classes}`}
                                                    >
                                                        {tone.label}
                                                    </span>
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-right font-medium text-ink">
                                                    {QTY_FMT.format(
                                                        tx.quantity,
                                                    )}{' '}
                                                    <span className="text-small font-normal text-muted">
                                                        {tx.unit}
                                                    </span>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            </div>
        </ErpLayout>
    );
}

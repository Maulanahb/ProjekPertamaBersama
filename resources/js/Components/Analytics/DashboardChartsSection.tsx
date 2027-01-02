import type { ChartConfiguration } from 'chart.js';
import { useMemo, useState } from 'react';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import FulfillmentRatioChart from '@/Components/Charts/FulfillmentRatioChart';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import { formatCompactDate, formatDecimal, formatPercent, formatPeriodMonth, formatRupiah } from '@/lib/units';
import type { OwnerFinancialReport } from '@/types/ptmas';
import {
    formatCompactRp,
    type FulfillmentAnalytics,
    type MarginAlertCode,
    type MarketTrendSeries,
    type PriceComparisonChart,
    type TopItemMetric,
    type TopItemRow,
} from '@/Components/Dashboard/types';

const ALERT_META: Record<MarginAlertCode, { label: string; variant: BadgeVariant }> = {
    ambiguous_price: { label: 'Urutan harga beli belum pasti', variant: 'warning' },
    missing_sell_price: { label: 'Harga belum tersedia', variant: 'info' },
    zero_sell_price: { label: 'Harga jual nol', variant: 'warning' },
    missing_buy_data: { label: 'Belum ada data', variant: 'neutral' },
    unit_mismatch: { label: 'Satuan tidak sebanding', variant: 'warning' },
    loss: { label: 'Merugi', variant: 'danger' },
    zero_margin: { label: 'Waspada (Margin 0%)', variant: 'warning' },
    alert: { label: 'Waspada', variant: 'danger' },
    caution: { label: 'Perhatian', variant: 'warning' },
    safe: { label: 'Aman', variant: 'success' },
};

const SPREAD_COLORS: Record<BadgeVariant, string> = {
    info: 'text-info-text',
    warning: 'text-warning-text',
    neutral: 'text-muted',
    danger: 'text-danger-text',
    success: 'text-success-text',
};

interface DashboardChartsSectionProps {
    period: string;
    marketTrendAnalytics: MarketTrendSeries[];
    priceComparisonChart: PriceComparisonChart;
    ownerReport: OwnerFinancialReport | null | undefined;
    topItems: TopItemRow[];
    topItemsByMetric?: {
        revenue: TopItemRow[];
        margin: TopItemRow[];
        qty: TopItemRow[];
    } | null;
    fulfillmentAnalytics: FulfillmentAnalytics | null | undefined;
}

export default function DashboardChartsSection({
    period,
    marketTrendAnalytics,
    priceComparisonChart,
    ownerReport,
    topItems,
    topItemsByMetric,
    fulfillmentAnalytics,
}: DashboardChartsSectionProps) {
    const periodLabel = formatPeriodMonth(period);
    const [selectedCommodityId, setSelectedCommodityId] = useState<number>(
        marketTrendAnalytics[0]?.ingredient_id ?? 0,
    );
    const [topItemMetric, setTopItemMetric] = useState<TopItemMetric>('revenue');
    const [showAllPrices, setShowAllPrices] = useState(false);
    const [showAllTopItems, setShowAllTopItems] = useState(false);
    const [pinnedPriceIdx, setPinnedPriceIdx] = useState<number | null>(null);
    const [hoveredPriceIdx, setHoveredPriceIdx] = useState<number | null>(null);
    const [pinnedTopItemKey, setPinnedTopItemKey] = useState<string | null>(null);
    const [hoveredTopItemKey, setHoveredTopItemKey] = useState<string | null>(null);
    const [discrepancyFilter, setDiscrepancyFilter] = useState<'all' | 'short_return' | 'over_weight'>('all');

    const activeTrend = useMemo(
        () =>
            marketTrendAnalytics.find((item) => item.ingredient_id === selectedCommodityId) ??
            marketTrendAnalytics[0] ??
            null,
        [marketTrendAnalytics, selectedCommodityId],
    );
    const alertMeta = activeTrend ? ALERT_META[activeTrend.margin_alert] : null;

    const trendLineConfig = useMemo<ChartConfiguration<'line'>>(() => {
        const points = Array.isArray(activeTrend?.points) ? activeTrend.points : [];
        const isRisingDanger = (activeTrend?.buy_change_pct ?? 0) > 0;

        return {
            type: 'line',
            data: {
                labels: points.map((p) => p.label),
                datasets: [
                    {
                        label: 'Harga Kontrak RS (Terkunci)',
                        data: points.map((p) => p.contract_price),
                        borderColor: '#B91C1C',
                        backgroundColor: 'rgba(185, 28, 28, 0.05)',
                        borderWidth: 2,
                        borderDash: [4, 4],
                        pointRadius: 3.5,
                        pointBackgroundColor: '#B91C1C',
                        tension: 0,
                        fill: false,
                    },
                    {
                        label: 'Harga Beli Nota Penerimaan',
                        data: points.map((p) => p.buy_price),
                        borderColor: isRisingDanger ? '#93000B' : '#15803D',
                        backgroundColor: isRisingDanger
                            ? 'rgba(147, 0, 11, 0.06)'
                            : 'rgba(21, 128, 61, 0.06)',
                        borderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#FFFFFF',
                        pointBorderColor: isRisingDanger ? '#93000B' : '#15803D',
                        pointBorderWidth: 2,
                        tension: 0.25,
                        fill: true,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                onHover: (event, elements) => {
                    const target = event?.native?.target as HTMLElement | null;
                    if (target) {
                        target.style.cursor = elements.length ? 'pointer' : 'default';
                    }
                },
                plugins: {
                    legend: {
                        position: 'bottom',
                        align: 'start',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'line',
                            boxWidth: 22,
                            padding: 16,
                            color: '#5B666E',
                        },
                    },
                    tooltip: {
                        backgroundColor: 'rgba(17, 24, 28, 0.94)',
                        titleColor: '#FFFFFF',
                        bodyColor: '#F3F4F6',
                        borderColor: 'rgba(255, 255, 255, 0.14)',
                        borderWidth: 1,
                        padding: 10,
                        cornerRadius: 10,
                        boxPadding: 5,
                        callbacks: {
                            label: (ctx) => {
                                if (ctx.raw === null || ctx.raw === undefined) {
                                    return `${ctx.dataset.label}: Belum tersedia`;
                                }
                                const point = points[ctx.dataIndex];
                                const base = `${ctx.dataset.label}: ${formatRupiah(Number(ctx.parsed.y ?? 0))}`;
                                if (ctx.datasetIndex === 1 && point) {
                                    const extras = [
                                        point.source_label,
                                        point.receipt_number ? `Nota ${point.receipt_number}` : null,
                                        point.is_carry_over ? 'harga terakhir sebelum periode' : null,
                                    ].filter(Boolean);
                                    return extras.length > 0 ? `${base} (${extras.join(', ')})` : base;
                                }
                                return base;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        title: {
                            display: true,
                            text: 'Tanggal Nota Belanja',
                            color: '#5B666E',
                            font: { size: 12, weight: 600 },
                        },
                        ticks: { color: '#5B666E', maxRotation: 0, autoSkip: true, font: { size: 12 } },
                        grid: { color: 'rgba(230, 232, 235, 0.9)' },
                    },
                    y: {
                        beginAtZero: false,
                        title: {
                            display: true,
                            text: 'Harga (Rp)',
                            color: '#5B666E',
                            font: { size: 12, weight: 600 },
                        },
                        ticks: {
                            color: '#5B666E',
                            font: { size: 12 },
                            callback: (val) => formatCompactRp(Number(val)),
                        },
                        grid: { color: 'rgba(230, 232, 235, 0.9)' },
                    },
                },
            },
        };
    }, [activeTrend]);

    const allTopItems = useMemo(() => {
        if (!ownerReport && topItemsByMetric) {
            const metricItems = topItemsByMetric[topItemMetric];
            return Array.isArray(metricItems) ? metricItems : topItems;
        }
        const rows: TopItemRow[] =
            ownerReport && Array.isArray(ownerReport.by_item)
                ? ownerReport.by_item.map((item) => ({
                      name: item.name,
                      unit: item.unit,
                      orders_count: item.orders_count,
                      total_qty: item.qty,
                      total_revenue: item.revenue,
                      total_cost: item.is_cost_complete ? item.estimated_cogs : null,
                      total_margin: item.is_cost_complete ? item.estimated_gross_profit : null,
                      margin_pct: item.is_cost_complete ? item.estimated_gross_margin_pct : null,
                      is_cost_complete: item.is_cost_complete,
                  }))
                : [...topItems];

        if (topItemMetric === 'margin') {
            return rows
                .filter((item) => item.total_margin !== null)
                .sort((a, b) => (b.total_margin ?? 0) - (a.total_margin ?? 0));
        }
        const key = topItemMetric === 'qty' ? 'total_qty' : 'total_revenue';
        return rows.sort((a, b) => b[key] - a[key]);
    }, [ownerReport, topItems, topItemsByMetric, topItemMetric]);

    const totalPriceCount = priceComparisonChart.labels.length;
    const visiblePriceLabels = showAllPrices
        ? priceComparisonChart.labels
        : priceComparisonChart.labels.slice(0, 6);
    const maxPrice = Math.max(
        1,
        ...priceComparisonChart.sellPrices.map((v) => v ?? 0),
        ...priceComparisonChart.buyPrices.map((v) => v ?? 0),
    );
    const displayedPriceIdx = hoveredPriceIdx ?? pinnedPriceIdx;
    const shownPriceIdx =
        displayedPriceIdx !== null && displayedPriceIdx < visiblePriceLabels.length ? displayedPriceIdx : null;
    const activeSell = shownPriceIdx !== null ? priceComparisonChart.sellPrices[shownPriceIdx] : null;
    const activeBuy = shownPriceIdx !== null ? priceComparisonChart.buyPrices[shownPriceIdx] : null;
    const activeDiff = activeSell !== null && activeBuy !== null ? activeSell - activeBuy : null;

    const visibleTopItems = showAllTopItems ? allTopItems : allTopItems.slice(0, 6);
    const getTopVal = (item: TopItemRow) =>
        topItemMetric === 'margin'
            ? (item.total_margin ?? 0)
            : topItemMetric === 'qty'
              ? item.total_qty
              : item.total_revenue;
    const maxTopVal = Math.max(1, ...visibleTopItems.map(getTopVal));
    const displayedTopItemKey = hoveredTopItemKey ?? pinnedTopItemKey;
    const hoveredTopItem =
        visibleTopItems.find((it) => `${it.name}-${it.unit}` === displayedTopItemKey) ?? null;

    const discrepancies = Array.isArray(fulfillmentAnalytics?.discrepancies)
        ? fulfillmentAnalytics.discrepancies
        : [];
    const filteredDiscrepancies = discrepancies.filter(
        (d) => discrepancyFilter === 'all' || d.type === discrepancyFilter,
    );

    return (
        <div className="space-y-6">
            {/* Baris 1: Tren Harga Beli vs Kontrak + Harga Jual vs Beli */}
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="bento-card flex min-w-0 flex-col justify-between p-5 lg:col-span-7">
                    <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div className="min-w-0 flex-1">
                            <h2 className="text-sm font-semibold text-ink">
                                Tren Harga Beli vs Kontrak
                            </h2>
                            <p className="mt-0.5 text-xs text-muted">
                                {`Harga terakhir hingga ${periodLabel} dari nota terverifikasi & catatan pasar.`}
                                {activeTrend?.latest_price_date && (
                                    <span>
                                        {` · Tercatat ${formatCompactDate(activeTrend.latest_price_date)}`}
                                        {activeTrend.is_carry_over
                                            ? ` (harga terakhir sebelum ${periodLabel})`
                                            : ''}
                                    </span>
                                )}
                                {activeTrend?.margin_alert === 'ambiguous_price' &&
                                    ' · Beberapa harga pada hari yang sama'}
                            </p>
                        </div>
                        <div className="flex min-w-0 flex-col items-stretch gap-2 sm:shrink-0 sm:items-end">
                            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-3">
                                {activeTrend && (
                                    <div className="text-left sm:text-right">
                                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                                            Sisa Selisih Margin
                                        </p>
                                        <p
                                            className={`text-xs font-bold tabular-nums ${
                                                alertMeta ? SPREAD_COLORS[alertMeta.variant] : 'text-muted'
                                            }`}
                                        >
                                            {activeTrend.spread_rp === null
                                                ? '—'
                                                : activeTrend.spread_pct !== null
                                                  ? `${formatRupiah(activeTrend.spread_rp)} (${formatPercent(activeTrend.spread_pct)})`
                                                  : formatRupiah(activeTrend.spread_rp)}
                                        </p>
                                    </div>
                                )}
                                {marketTrendAnalytics.length > 0 && (
                                    <select
                                        aria-label="Pilih komoditas tren harga"
                                        value={activeTrend?.ingredient_id ?? ''}
                                        onChange={(e) => setSelectedCommodityId(Number(e.target.value))}
                                        className="w-full max-w-full rounded-full border border-outline bg-white px-3.5 py-1.5 text-xs font-medium text-ink focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary/20 sm:w-auto sm:max-w-[220px]"
                                    >
                                        {marketTrendAnalytics.map((item) => (
                                            <option key={item.ingredient_id} value={item.ingredient_id}>
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                )}
                            </div>
                            {(alertMeta || activeTrend?.price_source_label) && (
                                <div className="flex flex-wrap items-center justify-start gap-1.5 sm:justify-end">
                                    {alertMeta && <Badge variant={alertMeta.variant}>{alertMeta.label}</Badge>}
                                    {activeTrend?.price_source_label && (
                                        <Badge
                                            variant={
                                                activeTrend.price_source === 'purchase_receipt'
                                                    ? 'info'
                                                    : 'warning'
                                            }
                                        >
                                            {activeTrend.price_source_label}
                                        </Badge>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>

                    {!activeTrend || !Array.isArray(activeTrend.points) || activeTrend.points.length === 0 ? (
                        <div className="flex h-[240px] items-center justify-center rounded-xl border border-dashed border-line px-4 text-center text-xs text-muted">
                            {`Belum ada data pembelian terverifikasi hingga ${periodLabel}.`}
                        </div>
                    ) : (
                        <div className="relative h-[270px] w-full min-w-0 flex-1 overflow-hidden">
                            <ChartCanvas
                                config={trendLineConfig}
                                ariaLabel={`Grafik tren ${activeTrend.price_source_label ?? 'harga beli'} dibanding harga kontrak untuk ${activeTrend.name}`}
                            />
                        </div>
                    )}
                </div>

                {/* Harga Kontrak vs Beli (Vortex dashed gridlines + keyboard button rows) */}
                <div className="bento-card flex min-w-0 max-w-full flex-col p-5 lg:col-span-5">
                    <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                        <div className="min-w-0">
                            <h2 className="text-sm font-semibold text-ink">Harga Kontrak vs Beli</h2>
                            <p className="text-xs text-muted">
                                {`Harga terakhir hingga ${periodLabel} dari nota atau catatan pasar.`}
                            </p>
                        </div>
                        {totalPriceCount > 6 && (
                            <button
                                type="button"
                                onClick={() => setShowAllPrices((prev) => !prev)}
                                className="shrink-0 text-xs font-semibold text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                            >
                                {showAllPrices
                                    ? 'Ringkas'
                                    : `Menampilkan ${visiblePriceLabels.length} dari ${totalPriceCount} · Lihat semua`}
                            </button>
                        )}
                    </div>

                    {totalPriceCount === 0 ||
                    (priceComparisonChart.buyPrices.every((p) => p === null) &&
                        priceComparisonChart.sellPrices.every((p) => p === null)) ? (
                        <div className="flex h-[260px] items-center justify-center rounded-xl border border-dashed border-line px-4 text-center text-xs text-muted">
                            {`Belum ada data pembelian terverifikasi hingga ${periodLabel}.`}
                        </div>
                    ) : (
                        <div className="flex flex-1 flex-col justify-between gap-3">
                            <div
                                aria-live="polite"
                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-surface-low px-3 py-2 text-xs tabular-nums"
                            >
                                {shownPriceIdx !== null ? (
                                    <>
                                        <span className="min-w-0 truncate font-semibold text-ink">
                                            {visiblePriceLabels[shownPriceIdx]}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-1.5 text-muted">
                                            <span>{`Kontrak ${activeSell === null ? '—' : formatRupiah(activeSell)}`}</span>
                                            <span>·</span>
                                            <span>{`Beli ${activeBuy === null ? '—' : formatRupiah(activeBuy)}`}</span>
                                            {activeDiff !== null && (
                                                <span
                                                    className={`font-semibold ${
                                                        activeDiff < 0 ? 'text-danger-text' : 'text-mas-green-dark'
                                                    }`}
                                                >
                                                    {`(${activeDiff >= 0 ? '+' : ''}${formatRupiah(activeDiff)})`}
                                                </span>
                                            )}
                                        </span>
                                    </>
                                ) : (
                                    <span className="text-muted">
                                        Pilih atau fokus baris untuk memeriksa selisih kontrak dan harga beli
                                    </span>
                                )}
                            </div>

                            <div className="relative space-y-2" onMouseLeave={() => setHoveredPriceIdx(null)}>
                                <div
                                    aria-hidden="true"
                                    className="pointer-events-none absolute inset-0 grid grid-cols-4 border-l border-dashed border-line"
                                >
                                    <div className="border-r border-dashed border-line/70" />
                                    <div className="border-r border-dashed border-line/70" />
                                    <div className="border-r border-dashed border-line/70" />
                                    <div className="border-r border-dashed border-line/70" />
                                </div>
                                {visiblePriceLabels.map((label, idx) => {
                                    const sell = priceComparisonChart.sellPrices[idx];
                                    const buy = priceComparisonChart.buyPrices[idx];
                                    const sellWidth =
                                        sell !== null && sell > 0
                                            ? Math.max(4, Math.round((sell / maxPrice) * 100))
                                            : 0;
                                    const buyWidth =
                                        buy !== null && buy > 0
                                            ? Math.max(4, Math.round((buy / maxPrice) * 100))
                                            : 0;
                                    const sellText = sell === null ? 'Belum tersedia' : formatCompactRp(sell);
                                    const buyText = buy === null ? 'Belum ada data' : formatCompactRp(buy);
                                    const isPinned = pinnedPriceIdx === idx;
                                    const isActive = shownPriceIdx === idx;

                                    return (
                                        <button
                                            key={label}
                                            type="button"
                                            aria-pressed={isPinned}
                                            aria-label={`${label}: Kontrak ${sellText}, Beli ${buyText}`}
                                            onMouseEnter={() => setHoveredPriceIdx(idx)}
                                            onFocus={() => setHoveredPriceIdx(idx)}
                                            onBlur={() => setHoveredPriceIdx((prev) => (prev === idx ? null : prev))}
                                            onClick={() => setPinnedPriceIdx((prev) => (prev === idx ? null : idx))}
                                            className={`relative z-10 flex w-full flex-col gap-1.5 rounded-lg p-2 text-left transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 ${
                                                isActive ? 'bg-surface-low' : 'hover:bg-surface-low/65'
                                            }`}
                                        >
                                            <div className="flex w-full min-w-0 flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-xs">
                                                <span className="min-w-0 truncate font-medium text-ink">{label}</span>
                                                <span className="text-muted tabular-nums">{`${sellText} vs ${buyText}`}</span>
                                            </div>
                                            <div className="w-full space-y-1">
                                                {sell !== null && (
                                                    <div className="h-2 w-full overflow-hidden rounded-full bg-surface-low">
                                                        <div
                                                            className="h-full rounded-full bg-primary transition-[width] duration-200"
                                                            style={{ width: `${sellWidth}%` }}
                                                        />
                                                    </div>
                                                )}
                                                {buy !== null && (
                                                    <div className="h-2 w-full overflow-hidden rounded-full bg-surface-low">
                                                        <div
                                                            className="h-full rounded-full bg-amber-600 transition-[width] duration-200"
                                                            style={{ width: `${buyWidth}%` }}
                                                        />
                                                    </div>
                                                )}
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-3 text-xs text-muted">
                                <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                                    <span className="inline-flex items-center gap-1.5">
                                        <span className="h-2.5 w-2.5 rounded-full bg-primary" />
                                        Harga Kontrak RS
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <span className="h-2.5 w-2.5 rounded-full bg-amber-600" />
                                        Harga Beli Terbaru
                                    </span>
                                </div>
                                {totalPriceCount <= 6 && (
                                    <span className="tabular-nums">{`${totalPriceCount} komoditas`}</span>
                                )}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Baris 2: Komoditas Terlaris + Rasio Akurasi & Retur */}
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="bento-card flex min-w-0 max-w-full flex-col justify-between p-5 lg:col-span-7">
                    <div className="mb-3 flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0">
                            <h2 id="top-items-title" className="text-sm font-semibold text-ink">
                                Komoditas Terlaris &amp; Laba Kotor
                            </h2>
                            <p className="text-xs text-muted">
                                Peringkat bahan berdasarkan omzet kontrak, estimasi laba kotor, atau volume kirim.
                            </p>
                        </div>
                        <div className="inline-flex max-w-full flex-wrap rounded-full border border-line bg-surface-low p-0.5 text-xs">
                            {(
                                [
                                    ['revenue', 'Omzet'],
                                    ['margin', 'Laba Kotor'],
                                    ['qty', 'Volume'],
                                ] as const
                            ).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={topItemMetric === key}
                                    onClick={() => setTopItemMetric(key)}
                                    className={`min-h-8 rounded-full px-3 py-1 font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 ${
                                        topItemMetric === key
                                            ? 'bg-white text-ink shadow-xs'
                                            : 'text-muted hover:text-ink'
                                    }`}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                    </div>

                    {allTopItems.length === 0 ? (
                        <div className="flex h-[240px] items-center justify-center rounded-xl border border-dashed border-line text-xs text-muted">
                            {topItemMetric === 'margin'
                                ? 'Belum ada barang dengan biaya lengkap pada periode ini.'
                                : `Belum ada barang terkirim pada periode ${periodLabel}.`}
                        </div>
                    ) : (
                        <div className="space-y-3">
                            <div
                                aria-live="polite"
                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-surface-low px-3 py-2 text-xs tabular-nums"
                            >
                                {hoveredTopItem ? (
                                    <>
                                        <span className="min-w-0 truncate font-semibold text-ink">
                                            {`${hoveredTopItem.name} (${hoveredTopItem.unit})`}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-1.5 text-muted">
                                            <span>{`${formatDecimal(hoveredTopItem.total_qty, 1)} ${hoveredTopItem.unit}`}</span>
                                            <span>·</span>
                                            <span>{`Omzet ${formatRupiah(hoveredTopItem.total_revenue)}`}</span>
                                            <span>·</span>
                                            <span className="font-semibold text-mas-green-dark">
                                                {`Est. Laba ${
                                                    hoveredTopItem.total_margin != null
                                                        ? formatRupiah(hoveredTopItem.total_margin)
                                                        : 'Belum lengkap'
                                                }`}
                                            </span>
                                        </span>
                                    </>
                                ) : (
                                    <span className="text-muted">
                                        Pilih atau fokus baris untuk melihat volume, omzet, dan estimasi laba
                                    </span>
                                )}
                            </div>

                            <div className="relative space-y-1.5" onMouseLeave={() => setHoveredTopItemKey(null)}>
                                <div
                                    aria-hidden="true"
                                    className="pointer-events-none absolute inset-y-0 left-[42%] right-[20%] hidden grid-cols-4 border-l border-dashed border-line sm:grid"
                                >
                                    <div className="border-r border-dashed border-line/70" />
                                    <div className="border-r border-dashed border-line/70" />
                                    <div className="border-r border-dashed border-line/70" />
                                    <div className="border-r border-dashed border-line/70" />
                                </div>
                                {visibleTopItems.map((item) => {
                                    const itemKey = `${item.name}-${item.unit}`;
                                    const val = getTopVal(item);
                                    const widthPct =
                                        val > 0 ? Math.max(4, Math.round((val / maxTopVal) * 100)) : 0;
                                    const formattedVal =
                                        topItemMetric === 'qty'
                                            ? `${formatDecimal(val, 1)} ${item.unit}`
                                            : formatCompactRp(val);
                                    const isPinned = pinnedTopItemKey === itemKey;
                                    const isActive = displayedTopItemKey === itemKey;

                                    return (
                                        <button
                                            key={itemKey}
                                            type="button"
                                            aria-pressed={isPinned}
                                            aria-label={`${item.name} (${item.unit}): ${formattedVal}`}
                                            onMouseEnter={() => setHoveredTopItemKey(itemKey)}
                                            onFocus={() => setHoveredTopItemKey(itemKey)}
                                            onBlur={() =>
                                                setHoveredTopItemKey((prev) => (prev === itemKey ? null : prev))
                                            }
                                            onClick={() =>
                                                setPinnedTopItemKey((prev) => (prev === itemKey ? null : itemKey))
                                            }
                                            className={`relative z-10 flex w-full flex-col gap-1 rounded-lg px-2.5 py-2 text-left text-xs transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 sm:grid sm:grid-cols-12 sm:items-center sm:gap-3 ${
                                                isActive ? 'bg-surface-low' : 'hover:bg-surface-low/65'
                                            }`}
                                        >
                                            <div className="flex min-w-0 items-center justify-between gap-2 sm:col-span-5 sm:block sm:text-right">
                                                <span className="min-w-0 truncate font-medium text-ink">
                                                    {`${item.name} (${item.unit})`}
                                                </span>
                                                <span className="shrink-0 font-medium text-muted tabular-nums sm:hidden">
                                                    {formattedVal}
                                                </span>
                                            </div>
                                            <div className="h-2.5 overflow-hidden rounded-full bg-surface-low sm:col-span-5">
                                                <div
                                                    className="h-full rounded-full bg-primary transition-[width] duration-200"
                                                    style={{ width: `${widthPct}%` }}
                                                />
                                            </div>
                                            <span className="hidden text-right font-semibold text-ink tabular-nums sm:col-span-2 sm:block">
                                                {formattedVal}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>

                            {allTopItems.length > 6 && (
                                <div className="flex items-center justify-between border-t border-line pt-2.5 text-xs text-muted">
                                    <span className="tabular-nums">
                                        {`Menampilkan ${visibleTopItems.length} dari ${allTopItems.length} komoditas`}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => setShowAllTopItems((prev) => !prev)}
                                        className="font-semibold text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                    >
                                        {showAllTopItems ? 'Ringkas' : 'Lihat semua'}
                                    </button>
                                </div>
                            )}
                        </div>
                    )}
                </div>

                {/* Rasio Akurasi & Retur */}
                <div className="bento-card flex min-w-0 max-w-full flex-col p-5 lg:col-span-5">
                    <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                        <div className="min-w-0">
                            <h2 className="text-sm font-semibold text-ink">Rasio Akurasi &amp; Retur</h2>
                            <p className="text-xs text-muted">
                                Perbandingan jumlah PO dibanding aktual diterima RS.
                            </p>
                        </div>
                        {discrepancies.length > 0 && (
                            <select
                                aria-label="Filter status selisih"
                                value={discrepancyFilter}
                                onChange={(e) =>
                                    setDiscrepancyFilter(e.target.value as 'all' | 'short_return' | 'over_weight')
                                }
                                className="h-8 max-w-full rounded-full border border-outline bg-white px-3 py-1 text-xs font-medium text-ink focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary/20"
                            >
                                <option value="all">Semua Status</option>
                                <option value="short_return">Retur / Kurang</option>
                                <option value="over_weight">Lebih Timbang</option>
                            </select>
                        )}
                    </div>

                    {!fulfillmentAnalytics || fulfillmentAnalytics.delivered_lines_count === 0 ? (
                        <div className="flex h-[220px] items-center justify-center rounded-xl border border-dashed border-line text-xs text-muted">
                            {`Belum ada nota berstatus terkirim pada periode ${periodLabel}.`}
                        </div>
                    ) : (
                        <FulfillmentRatioChart
                            exactCount={fulfillmentAnalytics.exact_count}
                            shortCount={fulfillmentAnalytics.short_return_count}
                            overCount={fulfillmentAnalytics.over_count}
                        />
                    )}

                    {discrepancies.length > 0 && (
                        <div className="mt-4 space-y-2 border-t border-line pt-3">
                            <div className="flex items-center justify-between text-xs text-muted">
                                <span className="font-semibold text-ink">
                                    {`Catatan Selisih & Retur (${filteredDiscrepancies.length})`}
                                </span>
                                {filteredDiscrepancies.length > 4 && (
                                    <span className="tabular-nums">
                                        {`Menampilkan 4 dari ${filteredDiscrepancies.length}`}
                                    </span>
                                )}
                            </div>
                            {filteredDiscrepancies.slice(0, 4).map((d, idx) => {
                                const isShort = d.type === 'short_return';
                                return (
                                    <div
                                        key={`${d.order_id}-${d.item_name}-${idx}`}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-surface-low/75 px-3.5 py-2.5 text-xs"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                                <span
                                                    className={`h-2 w-2 shrink-0 rounded-full ${
                                                        isShort ? 'bg-mas-red' : 'bg-amber-500'
                                                    }`}
                                                />
                                                <span className="truncate font-semibold text-ink">{d.item_name}</span>
                                                <span
                                                    className={`shrink-0 font-medium ${
                                                        isShort ? 'text-danger-text' : 'text-amber-700'
                                                    }`}
                                                >
                                                    {isShort ? '· Retur / Kurang' : '· Lebih Timbang'}
                                                </span>
                                            </div>
                                            <p className="mt-0.5 truncate pl-4 text-xs text-muted">
                                                {`${d.customer_name} · ${d.nota_number}`}
                                            </p>
                                        </div>
                                        <div className="shrink-0 text-right tabular-nums">
                                            <div
                                                className={`font-semibold ${
                                                    isShort ? 'text-danger-text' : 'text-amber-700'
                                                }`}
                                            >
                                                {`${d.diff_qty > 0 ? '+' : ''}${formatDecimal(d.diff_qty, 1)} ${d.unit}`}
                                            </div>
                                            <div className="text-xs text-muted">
                                                {`${formatDecimal(d.ordered_qty, 1)} → ${formatDecimal(d.delivered_qty, 1)}`}
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}

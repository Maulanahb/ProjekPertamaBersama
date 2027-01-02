import type { ChartConfiguration } from 'chart.js';
import { useMemo, useState } from 'react';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import FulfillmentRatioChart from '@/Components/Charts/FulfillmentRatioChart';
import { DateInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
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

type ComparisonMode = 'critical' | 'revenue' | 'latest';

const COMPARISON_MODES: ReadonlyArray<{ id: ComparisonMode; label: string; subtitle: string }> = [
    { id: 'critical', label: 'Kritis', subtitle: 'paling kritis' },
    { id: 'revenue', label: 'Omzet', subtitle: 'omzet tertinggi' },
    { id: 'latest', label: 'Terbaru', subtitle: 'harga beli terbaru' },
];

const REVISION_STATUS_META: Record<string, { label: string; variant: BadgeVariant }> = {
    approved: { label: 'Disetujui', variant: 'success' },
    pending: { label: 'Menunggu', variant: 'warning' },
    rejected: { label: 'Ditolak', variant: 'danger' },
};

const ALERT_META: Record<MarginAlertCode, { label: string; variant: BadgeVariant }> = {
    ambiguous_price: { label: 'Urutan harga beli belum pasti', variant: 'warning' },
    missing_sell_price: { label: 'Harga belum tersedia', variant: 'info' },
    zero_sell_price: { label: 'Harga kontrak nol', variant: 'warning' },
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
    onOpenRiskTab?: () => void;
}

export default function DashboardChartsSection({
    period,
    marketTrendAnalytics,
    priceComparisonChart,
    ownerReport,
    topItems,
    topItemsByMetric,
    fulfillmentAnalytics,
    onOpenRiskTab,
}: DashboardChartsSectionProps) {
    const periodLabel = formatPeriodMonth(period);
    const [selectedCommodityId, setSelectedCommodityId] = useState<number>(
        marketTrendAnalytics[0]?.ingredient_id ?? 0,
    );
    const [trendDateFrom, setTrendDateFrom] = useState('');
    const [trendDateTo, setTrendDateTo] = useState('');
    const [comparisonMode, setComparisonMode] = useState<ComparisonMode>('critical');
    const [compDateFrom, setCompDateFrom] = useState('');
    const [compDateTo, setCompDateTo] = useState('');
    const [topItemMetric, setTopItemMetric] = useState<TopItemMetric>('revenue');
    const [showAllTopItems, setShowAllTopItems] = useState(false);
    const [pinnedPriceIdx, setPinnedPriceIdx] = useState<number | null>(null);
    const [hoveredPriceIdx, setHoveredPriceIdx] = useState<number | null>(null);
    const [pinnedTopItemKey, setPinnedTopItemKey] = useState<string | null>(null);
    const [hoveredTopItemKey, setHoveredTopItemKey] = useState<string | null>(null);
    const [discrepancyFilter, setDiscrepancyFilter] = useState<'all' | 'short_return' | 'over_weight'>('all');

    const commodityOptions = useMemo<ComboboxOption[]>(
        () =>
            marketTrendAnalytics.map((item) => ({
                value: String(item.ingredient_id),
                label: `${item.name} (${item.unit})`,
                keywords: `${item.name} ${item.unit}`,
            })),
        [marketTrendAnalytics],
    );

    const activeTrend = useMemo(
        () =>
            selectedCommodityId > 0
                ? (marketTrendAnalytics.find((item) => item.ingredient_id === selectedCommodityId) ??
                  marketTrendAnalytics[0] ??
                  null)
                : null,
        [marketTrendAnalytics, selectedCommodityId],
    );
    const alertMeta = activeTrend ? ALERT_META[activeTrend.margin_alert] : null;

    const filteredTrendPoints = useMemo(() => {
        if (!activeTrend) {
            return [];
        }
        const sourcePoints =
            Array.isArray(activeTrend.history_points) && activeTrend.history_points.length > 0
                ? activeTrend.history_points
                : Array.isArray(activeTrend.points)
                  ? activeTrend.points
                  : [];

        return sourcePoints.filter((pt) => {
            if (!pt.date) {
                return true;
            }
            if (trendDateFrom && pt.date < trendDateFrom) {
                return false;
            }
            if (trendDateTo && pt.date > trendDateTo) {
                return false;
            }
            return true;
        });
    }, [activeTrend, trendDateFrom, trendDateTo]);

    const trendLineConfig = useMemo<ChartConfiguration<'line'>>(() => {
        const points = filteredTrendPoints;
        const firstBuy = points[0]?.buy_price ?? null;
        const lastBuy = points[points.length - 1]?.buy_price ?? null;
        const isRisingDanger =
            firstBuy !== null && lastBuy !== null
                ? lastBuy > firstBuy
                : (activeTrend?.buy_change_pct ?? 0) > 0;
        const buyColor = isRisingDanger ? '#DC2626' : '#EA580C';
        const buyFill = isRisingDanger ? 'rgba(220, 38, 38, 0.12)' : 'rgba(234, 88, 12, 0.12)';

        return {
            type: 'line',
            data: {
                labels: points.map((p) => p.label),
                datasets: [
                    {
                        label: 'Harga Kontrak RS',
                        data: points.map((p) => p.contract_price),
                        borderColor: '#1D4ED8',
                        backgroundColor: 'rgba(29, 78, 216, 0.08)',
                        borderWidth: 2.5,
                        borderDash: [6, 4],
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#1D4ED8',
                        pointBorderColor: '#FFFFFF',
                        pointBorderWidth: 1.5,
                        tension: 0,
                        fill: false,
                    },
                    {
                        label: 'Harga Beli Aktual',
                        data: points.map((p) => p.buy_price),
                        borderColor: buyColor,
                        backgroundColor: buyFill,
                        borderWidth: 2.5,
                        pointRadius: 4.5,
                        pointHoverRadius: 6.5,
                        pointBackgroundColor: buyColor,
                        pointBorderColor: '#FFFFFF',
                        pointBorderWidth: 1.5,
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
                            pointStyle: 'circle',
                            boxWidth: 10,
                            boxHeight: 10,
                            padding: 16,
                            color: '#0F172A',
                            font: { weight: 'bold', size: 11 },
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
                            text: 'Tanggal Pencatatan Harga',
                            color: '#475569',
                            font: { size: 11, weight: 'bold' },
                        },
                        ticks: { color: '#334155', maxRotation: 0, autoSkip: true, font: { size: 11 } },
                        grid: { color: 'rgba(230, 232, 235, 0.9)' },
                    },
                    y: {
                        beginAtZero: false,
                        title: {
                            display: true,
                            text: activeTrend ? `Harga per ${activeTrend.unit} (Rp)` : 'Harga per Satuan (Rp)',
                            color: '#475569',
                            font: { size: 11, weight: 'bold' },
                        },
                        ticks: {
                            color: '#334155',
                            font: { size: 11 },
                            callback: (val) => formatCompactRp(Number(val)),
                        },
                        grid: { color: 'rgba(230, 232, 235, 0.9)' },
                    },
                },
            },
        };
    }, [activeTrend, filteredTrendPoints]);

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

    const topFiveComparisonRows = useMemo(() => {
        const hasDateFilter = Boolean(compDateFrom || compDateTo);
        if (marketTrendAnalytics.length > 0) {
            const rows: Array<{
                key: string;
                label: string;
                sell: number | null;
                buy: number | null;
                spreadPct: number | null;
                revenue: number;
                date: string | null;
            }> = [];

            for (const series of marketTrendAnalytics) {
                const label = `${series.name} (${series.unit})`;
                const sourcePoints =
                    Array.isArray(series.history_points) && series.history_points.length > 0
                        ? series.history_points
                        : series.points;

                let sell = series.contract_price;
                let buy = series.current_buy_price;
                let date = series.latest_price_date ?? null;
                let spreadPct = series.spread_pct;

                if (hasDateFilter) {
                    const rangedPoints = sourcePoints.filter((pt) => {
                        if (!pt.date) return false;
                        if (compDateFrom && pt.date < compDateFrom) return false;
                        if (compDateTo && pt.date > compDateTo) return false;
                        return true;
                    });
                    if (rangedPoints.length === 0) continue;
                    const latestPoint = rangedPoints[rangedPoints.length - 1];
                    buy = latestPoint.buy_price;
                    sell = latestPoint.contract_price ?? series.contract_price;
                    date = latestPoint.date ?? null;
                    spreadPct =
                        sell !== null && sell > 0 && buy !== null
                            ? Math.round(((sell - buy) / sell) * 10000) / 100
                            : null;
                }

                rows.push({
                    key: String(series.ingredient_id),
                    label,
                    sell,
                    buy,
                    spreadPct,
                    revenue: series.revenue ?? 0,
                    date,
                });
            }

            rows.sort((a, b) => {
                if (comparisonMode === 'revenue') {
                    if (b.revenue !== a.revenue) return b.revenue - a.revenue;
                    const aSpread = a.spreadPct ?? Number.POSITIVE_INFINITY;
                    const bSpread = b.spreadPct ?? Number.POSITIVE_INFINITY;
                    if (aSpread !== bSpread) return aSpread - bSpread;
                    return a.label.localeCompare(b.label, 'id-ID');
                }
                if (comparisonMode === 'latest') {
                    const aDate = a.date ?? '';
                    const bDate = b.date ?? '';
                    if (aDate !== bDate) return bDate.localeCompare(aDate);
                    const aSpread = a.spreadPct ?? Number.POSITIVE_INFINITY;
                    const bSpread = b.spreadPct ?? Number.POSITIVE_INFINITY;
                    if (aSpread !== bSpread) return aSpread - bSpread;
                    return a.label.localeCompare(b.label, 'id-ID');
                }
                const aHasSpread = a.spreadPct !== null ? 0 : 1;
                const bHasSpread = b.spreadPct !== null ? 0 : 1;
                if (aHasSpread !== bHasSpread) return aHasSpread - bHasSpread;
                if (a.spreadPct !== null && b.spreadPct !== null && a.spreadPct !== b.spreadPct) {
                    return a.spreadPct - b.spreadPct;
                }
                if (b.revenue !== a.revenue) return b.revenue - a.revenue;
                return a.label.localeCompare(b.label, 'id-ID');
            });

            return rows.slice(0, 5);
        }

        return priceComparisonChart.labels
            .map((label, idx) => {
                const sell = priceComparisonChart.sellPrices[idx] ?? null;
                const buy = priceComparisonChart.buyPrices[idx] ?? null;
                const date = priceComparisonChart.dates?.[idx] ?? null;
                const spreadPct =
                    sell !== null && sell > 0 && buy !== null
                        ? Math.round(((sell - buy) / sell) * 10000) / 100
                        : null;
                return {
                    key: `${label}-${idx}`,
                    label,
                    sell,
                    buy,
                    spreadPct,
                    revenue: 0,
                    date,
                };
            })
            .filter((row) => {
                if (!hasDateFilter) return true;
                if (!row.date) return false;
                if (compDateFrom && row.date < compDateFrom) return false;
                if (compDateTo && row.date > compDateTo) return false;
                return true;
            })
            .slice(0, 5);
    }, [marketTrendAnalytics, priceComparisonChart, comparisonMode, compDateFrom, compDateTo]);

    const activeComparisonModeMeta =
        COMPARISON_MODES.find((m) => m.id === comparisonMode) ?? COMPARISON_MODES[0];
    const comparisonSubtitle =
        compDateFrom || compDateTo
            ? `Top 5 ${activeComparisonModeMeta.subtitle} · ${compDateFrom ? formatCompactDate(compDateFrom) : 'awal'} s.d. ${compDateTo ? formatCompactDate(compDateTo) : 'akhir'}`
            : `Top 5 ${activeComparisonModeMeta.subtitle} · hingga ${periodLabel}`;

    const maxPrice = Math.max(
        1,
        ...topFiveComparisonRows.map((r) => r.sell ?? 0),
        ...topFiveComparisonRows.map((r) => r.buy ?? 0),
    );
    const displayedPriceIdx = hoveredPriceIdx ?? pinnedPriceIdx;
    const shownPriceIdx =
        displayedPriceIdx !== null && displayedPriceIdx < topFiveComparisonRows.length ? displayedPriceIdx : null;
    const activeComparisonRow = shownPriceIdx !== null ? topFiveComparisonRows[shownPriceIdx] : null;
    const activeSell = activeComparisonRow?.sell ?? null;
    const activeBuy = activeComparisonRow?.buy ?? null;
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
    const revisionEntries = Array.isArray(fulfillmentAnalytics?.revision_entries)
        ? fulfillmentAnalytics.revision_entries
        : [];
    const revisionsCount = fulfillmentAnalytics?.revisions_count ?? 0;

    return (
        <div className="space-y-6">
            {/* Baris 1: Tren Harga Beli vs Harga Kontrak + Top 5 Harga Kontrak vs Beli */}
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="bento-card flex min-w-0 flex-col justify-between p-5 lg:col-span-7">
                    <div className="mb-3 space-y-3">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div className="min-w-0 flex-1">
                                <h2 className="text-sm font-semibold text-ink">
                                    Tren Harga Beli vs Harga Kontrak
                                </h2>
                                <p className="mt-0.5 text-xs text-muted">
                                    {`Perbandingan harga beli aktual terhadap kontrak hingga ${periodLabel}.`}
                                </p>
                            </div>
                            <div className="flex min-w-0 flex-col items-stretch gap-2 sm:shrink-0 sm:items-end">
                                {activeTrend && (
                                    <div className="text-left sm:text-right">
                                        <p className="text-[11px] font-semibold uppercase tracking-wider text-muted">
                                            Selisih Kontrak - Beli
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
                            </div>
                        </div>

                        <div className="grid gap-2 sm:grid-cols-[minmax(0,1fr)_9.5rem_9.5rem]">
                            <Combobox
                                aria-label="Pilih komoditas tren harga"
                                value={selectedCommodityId > 0 ? String(selectedCommodityId) : ''}
                                options={commodityOptions}
                                clearable
                                onValueChange={(val) => setSelectedCommodityId(val ? Number(val) : 0)}
                                placeholder="Cari & pilih bahan baku..."
                                emptyText="Komoditas tidak ditemukan."
                                className="h-9 rounded-lg py-1.5 text-xs"
                            />
                            <DateInput
                                aria-label="Filter tanggal awal tren"
                                value={trendDateFrom}
                                max={trendDateTo || undefined}
                                onChange={setTrendDateFrom}
                                className="h-9 rounded-lg px-2.5 py-1 text-xs"
                            />
                            <DateInput
                                aria-label="Filter tanggal akhir tren"
                                value={trendDateTo}
                                min={trendDateFrom || undefined}
                                onChange={setTrendDateTo}
                                className="h-9 rounded-lg px-2.5 py-1 text-xs"
                            />
                        </div>
                        {(trendDateFrom || trendDateTo) && (
                            <div className="flex items-center justify-between text-[11px] text-muted">
                                <span>{`Filter tanggal: ${trendDateFrom ? formatCompactDate(trendDateFrom) : 'awal'} s.d. ${trendDateTo ? formatCompactDate(trendDateTo) : 'akhir'}`}</span>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setTrendDateFrom('');
                                        setTrendDateTo('');
                                    }}
                                    className="font-semibold text-primary hover:underline"
                                >
                                    Reset tanggal
                                </button>
                            </div>
                        )}
                    </div>

                    {!activeTrend ? (
                        <div className="flex h-[240px] items-center justify-center rounded-xl border border-dashed border-line px-4 text-center text-xs text-muted">
                            Pilih komoditas di atas untuk menampilkan grafik tren harga beli terhadap kontrak.
                        </div>
                    ) : filteredTrendPoints.length === 0 ? (
                        <div className="flex h-[240px] items-center justify-center rounded-xl border border-dashed border-line px-4 text-center text-xs text-muted">
                            {`Belum ada pencatatan harga beli untuk ${activeTrend.name} pada rentang tanggal ini.`}
                        </div>
                    ) : (
                        <div className="relative h-[270px] w-full min-w-0 flex-1 overflow-hidden">
                            <ChartCanvas
                                config={trendLineConfig}
                                ariaLabel={`Grafik tren harga beli aktual dibanding harga kontrak untuk ${activeTrend.name}`}
                            />
                        </div>
                    )}
                </div>

                {/* Top 5 Harga Kontrak vs Harga Beli */}
                <div className="bento-card flex min-w-0 max-w-full flex-col p-5 lg:col-span-5">
                    <div className="mb-3 space-y-2.5">
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <div className="min-w-0">
                                <h2 className="text-sm font-semibold text-ink">Harga Kontrak vs Harga Beli</h2>
                                <p className="text-xs text-muted">{comparisonSubtitle}</p>
                            </div>
                            <div
                                role="group"
                                aria-label="Urutan Top 5 perbandingan harga"
                                className="inline-flex rounded-full border border-line bg-surface-low p-0.5 text-[11px]"
                            >
                                {COMPARISON_MODES.map((m) => (
                                    <button
                                        key={m.id}
                                        type="button"
                                        aria-pressed={comparisonMode === m.id}
                                        onClick={() => setComparisonMode(m.id)}
                                        className={`min-h-7 rounded-full px-2.5 py-0.5 font-semibold transition-colors ${
                                            comparisonMode === m.id
                                                ? 'bg-white text-ink shadow-xs'
                                                : 'text-muted hover:text-ink'
                                        }`}
                                    >
                                        {m.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-2">
                            <DateInput
                                aria-label="Tanggal awal perbandingan harga"
                                value={compDateFrom}
                                max={compDateTo || undefined}
                                onChange={setCompDateFrom}
                                className="h-8 rounded-lg px-2 py-1 text-xs"
                            />
                            <DateInput
                                aria-label="Tanggal akhir perbandingan harga"
                                value={compDateTo}
                                min={compDateFrom || undefined}
                                onChange={setCompDateTo}
                                className="h-8 rounded-lg px-2 py-1 text-xs"
                            />
                        </div>
                        {(compDateFrom || compDateTo) && (
                            <div className="flex justify-end">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setCompDateFrom('');
                                        setCompDateTo('');
                                    }}
                                    className="text-[11px] font-semibold text-primary hover:underline"
                                >
                                    Reset tanggal
                                </button>
                            </div>
                        )}
                    </div>

                    {topFiveComparisonRows.length === 0 ? (
                        <div className="flex h-[240px] items-center justify-center rounded-xl border border-dashed border-line px-4 text-center text-xs text-muted">
                            {`Belum ada data pembelian terverifikasi pada rentang ini.`}
                        </div>
                    ) : (
                        <div className="flex flex-1 flex-col justify-between gap-3">
                            <div
                                aria-live="polite"
                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-surface-low px-3 py-2 text-xs tabular-nums"
                            >
                                {activeComparisonRow ? (
                                    <>
                                        <span className="min-w-0 truncate font-semibold text-ink">
                                            {activeComparisonRow.label}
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
                                {topFiveComparisonRows.map((row, idx) => {
                                    const sellWidth =
                                        row.sell !== null && row.sell > 0
                                            ? Math.max(4, Math.round((row.sell / maxPrice) * 100))
                                            : 0;
                                    const buyWidth =
                                        row.buy !== null && row.buy > 0
                                            ? Math.max(4, Math.round((row.buy / maxPrice) * 100))
                                            : 0;
                                    const sellText = row.sell === null ? 'Belum tersedia' : formatCompactRp(row.sell);
                                    const buyText = row.buy === null ? 'Belum ada data' : formatCompactRp(row.buy);
                                    const isOverContract =
                                        row.sell !== null && row.buy !== null && row.buy >= row.sell;
                                    const isPinned = pinnedPriceIdx === idx;
                                    const isActive = shownPriceIdx === idx;

                                    return (
                                        <button
                                            key={row.key}
                                            type="button"
                                            aria-pressed={isPinned}
                                            aria-label={`${row.label}: Kontrak ${sellText}, Beli ${buyText}`}
                                            onMouseEnter={() => setHoveredPriceIdx(idx)}
                                            onFocus={() => setHoveredPriceIdx(idx)}
                                            onBlur={() => setHoveredPriceIdx((prev) => (prev === idx ? null : prev))}
                                            onClick={() => setPinnedPriceIdx((prev) => (prev === idx ? null : idx))}
                                            className={`relative z-10 flex w-full flex-col gap-1.5 rounded-lg p-2 text-left transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 ${
                                                isActive ? 'bg-surface-low' : 'hover:bg-surface-low/65'
                                            }`}
                                        >
                                            <div className="flex w-full min-w-0 flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-xs">
                                                <span className="min-w-0 truncate font-medium text-ink">{row.label}</span>
                                                <span className="tabular-nums">
                                                    <span className="font-semibold text-[#1D4ED8]">{sellText}</span>
                                                    <span className="mx-1 text-muted">vs</span>
                                                    <span className={`font-semibold ${isOverContract ? 'text-[#DC2626]' : 'text-[#EA580C]'}`}>
                                                        {buyText}
                                                    </span>
                                                </span>
                                            </div>
                                            <div className="w-full space-y-1">
                                                {row.sell !== null && (
                                                    <div className="h-2 w-full overflow-hidden rounded-full bg-surface-low">
                                                        <div
                                                            className="h-full rounded-full bg-[#1D4ED8] transition-[width] duration-200"
                                                            style={{ width: `${sellWidth}%` }}
                                                        />
                                                    </div>
                                                )}
                                                {row.buy !== null && (
                                                    <div className="h-2 w-full overflow-hidden rounded-full bg-surface-low">
                                                        <div
                                                            className={`h-full rounded-full transition-[width] duration-200 ${
                                                                isOverContract ? 'bg-[#DC2626]' : 'bg-[#EA580C]'
                                                            }`}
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
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span className="inline-flex items-center gap-1.5">
                                        <span className="h-2.5 w-2.5 rounded-full bg-[#1D4ED8]" />
                                        Harga Kontrak RS
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <span className="h-2.5 w-2.5 rounded-full bg-[#EA580C]" />
                                        Harga Beli Aktual
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <span className="h-2.5 w-2.5 rounded-full bg-[#DC2626]" />
                                        Beli &ge; Kontrak
                                    </span>
                                </div>
                                {onOpenRiskTab && (
                                    <button
                                        type="button"
                                        onClick={onOpenRiskTab}
                                        className="font-semibold text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                    >
                                        Lihat semua risiko -&gt;
                                    </button>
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

                    {fulfillmentAnalytics && fulfillmentAnalytics.revisions_count !== undefined && (
                        <>
                            <div className="mt-4 grid grid-cols-3 gap-2 rounded-xl border border-line bg-surface-low/60 p-3 text-center text-xs tabular-nums">
                                <div>
                                    <p className="text-[11px] text-muted">Revisi Pesanan</p>
                                    <p className="mt-0.5 font-bold text-ink">{revisionsCount}</p>
                                    <p className="text-[10px] text-muted">{`${fulfillmentAnalytics.revised_orders_count ?? 0} PO`}</p>
                                </div>
                                <div>
                                    <p className="text-[11px] text-muted">Disetujui / Menunggu</p>
                                    <p className="mt-0.5 font-bold text-ink">
                                        <span className="text-mas-green-dark">{fulfillmentAnalytics.approved_revisions_count ?? 0}</span>
                                        {' / '}
                                        <span className="text-warning-text">{fulfillmentAnalytics.pending_revisions_count ?? 0}</span>
                                    </p>
                                    <p className="text-[10px] text-muted">{`${fulfillmentAnalytics.rejected_revisions_count ?? 0} ditolak`}</p>
                                </div>
                                <div>
                                    <p className="text-[11px] text-muted">Dampak Revisi</p>
                                    <p
                                        className={`mt-0.5 font-bold ${
                                            (fulfillmentAnalytics.revision_net_value_rp ?? 0) < 0
                                                ? 'text-danger-text'
                                                : 'text-primary'
                                        }`}
                                    >
                                        {formatRupiah(fulfillmentAnalytics.revision_net_value_rp ?? 0, { signed: true })}
                                    </p>
                                    <p className="text-[10px] text-muted">{`${fulfillmentAnalytics.revised_lines_count ?? 0} baris`}</p>
                                </div>
                            </div>

                            {revisionEntries.length > 0 && (
                                <details className="mt-3 border-t border-line pt-3">
                                    <summary className="cursor-pointer select-none text-xs font-semibold text-primary hover:underline">
                                        {`Catatan revisi pesanan (${revisionsCount})`}
                                    </summary>
                                    <div className="mt-2.5 space-y-2">
                                        {revisionEntries.slice(0, 4).map((rev) => {
                                            const st = REVISION_STATUS_META[rev.status] ?? {
                                                label: rev.status,
                                                variant: 'neutral' as BadgeVariant,
                                            };
                                            return (
                                                <div key={rev.id} className="rounded-lg bg-surface-low/75 px-3 py-2.5 text-xs">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <AppLink
                                                            href={route('supply-orders.show', rev.order_id)}
                                                            routeName="supply-orders.show"
                                                            className="font-semibold text-primary hover:underline"
                                                        >
                                                            {`${rev.nota_number} (v${rev.version})`}
                                                        </AppLink>
                                                        <Badge variant={st.variant}>{st.label}</Badge>
                                                    </div>
                                                    <p className="mt-0.5 text-[11px] text-muted">
                                                        {`${rev.customer_name} · ${rev.created_at}`}
                                                    </p>
                                                    <p className="mt-1 text-ink">{rev.message}</p>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </details>
                            )}
                        </>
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

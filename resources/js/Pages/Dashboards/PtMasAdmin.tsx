import { router, useForm, usePage } from '@inertiajs/react';
import type { ChartConfiguration } from 'chart.js';
import { useEffect, useMemo, useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import OwnerFinancialReportPanel, { formatInvoiceAdjustment } from '@/Components/Analytics/OwnerFinancialReportPanel';
import PurchasePriceRiskPanel from '@/Components/Analytics/PurchasePriceRiskPanel';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { DateInput, MonthInput } from '@/Components/Forms/FormInputs';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatCompactDateTime, formatDecimal, formatPercent, formatPeriodMonth, formatRupiah } from '@/lib/units';
import type { OwnerFinancialReport, PurchasePriceAnalytics, TimeReconciliationSummary } from '@/types/ptmas';

interface MarketTrendPoint {
    label: string;
    date?: string;
    buy_price: number;
    contract_price: number | null;
    source?: 'market_log' | 'purchase_receipt';
    source_label?: string;
    receipt_number?: string | null;
    is_carry_over?: boolean;
}

interface MarketTrendSeries {
    ingredient_id: number;
    name: string;
    unit: string;
    contract_price: number | null;
    start_buy_price: number | null;
    current_buy_price: number | null;
    buy_change_pct: number | null;
    spread_rp: number | null;
    spread_pct: number | null;
    margin_alert: 'ambiguous_price' | 'missing_sell_price' | 'zero_sell_price' | 'missing_buy_data' | 'unit_mismatch' | 'loss' | 'zero_margin' | 'alert' | 'caution' | 'safe';
    price_source?: 'market_log' | 'purchase_receipt' | 'master_reference' | 'none';
    price_source_label?: string;
    latest_price_date?: string | null;
    is_carry_over?: boolean;
    points: MarketTrendPoint[];
}

interface TopItemRow {
    name: string;
    unit: string;
    total_qty: number;
    total_revenue: number;
    total_cost: number | null;
    total_margin: number | null;
    margin_pct: number | null;
    is_cost_complete?: boolean;
    orders_count: number;
}

interface FulfillmentDiscrepancy {
    order_id: number;
    nota_number: string;
    customer_name: string;
    delivery_date: string;
    item_name: string;
    unit: string;
    ordered_qty: number;
    delivered_qty: number;
    diff_qty: number;
    type: 'short_return' | 'over_weight';
    impact_rp: number;
    notes: string | null;
}

interface FulfillmentAnalytics {
    delivered_lines_count: number;
    exact_count: number;
    short_return_count: number;
    over_count: number;
    fulfillment_accuracy_pct: number | null;
    return_line_rate_pct: number | null;
    return_volume_rate_pct: number | null;
    total_short_qty: number;
    short_value_rp: number;
    discrepancies: FulfillmentDiscrepancy[];
}

interface Props {
    period: string;
    today?: string;
    timeReconciliation?: TimeReconciliationSummary;
    ownerReport?: OwnerFinancialReport;
    purchasePriceAnalytics?: PurchasePriceAnalytics;
    summary: {
        gross_revenue?: number;
        invoice_adjustment?: number;
        total_revenue: number;
        total_cogs: number | null;
        gross_profit: number | null;
        gross_margin_pct: number | null;
        total_expenses: number;
        net_profit: number | null;
        net_margin_pct: number | null;
        operating_profit?: number | null;
        operating_margin_pct?: number | null;
        is_cost_complete?: boolean;
        order_count: number;
        pipeline_order_count?: number;
        pipeline_revenue?: number;
        pending_intakes: number;
        unbilled_notas: number;
    };
    revenueByHospital: Array<{
        customer_id: number;
        customer_name: string;
        city: string;
        orders_count: number;
        gross_revenue?: number;
        invoice_adjustment?: number;
        revenue: number;
        is_cost_complete?: boolean;
        cogs: number | null;
        known_cogs?: number;
        margin: number | null;
        margin_pct: number | null;
    }>;
    priceComparisonChart: {
        labels: string[];
        sellPrices: (number | null)[];
        buyPrices: (number | null)[];
        sources?: string[];
        dates?: (string | null)[];
        isCarryOver?: boolean[];
    };
    marketTrendAnalytics: MarketTrendSeries[];
    topItems: TopItemRow[];
    topItemsByMetric?: {
        revenue: TopItemRow[];
        margin: TopItemRow[];
        qty: TopItemRow[];
    };
    fulfillmentAnalytics: FulfillmentAnalytics;
    recentPriceLogs: Array<{
        id: number;
        ingredient_name: string;
        unit: string;
        price_type: string;
        old_price: number;
        new_price: number;
        delta: number;
        changed_by: string;
        reason: string;
        recorded_at: string;
    }>;
    expenses: Array<{
        id: number;
        expense_date: string;
        category: string;
        description: string;
        amount: number;
        created_by_name?: string;
    }>;
    volatileOptions: Array<{
        id: number;
        name: string;
        unit: string;
        standard_price: number;
        selling_price: number | null;
    }>;
}

const EXPENSE_LABELS: Record<string, string> = {
    manpower: 'Tenaga Kerja / Sortir',
    waste: 'Susut / Bahan Rusak',
    transport: 'Armada / Pendingin',
    shipping: 'Ongkir / Pengiriman',
    other: 'Lainnya',
};

const ALERT_META = {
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
} satisfies Record<MarketTrendSeries['margin_alert'], { label: string; variant: BadgeVariant }>;

const SPREAD_COLORS = {
    info: 'text-info-text',
    warning: 'text-warning-text',
    neutral: 'text-muted',
    danger: 'text-danger-text',
    success: 'text-success-text',
};

function HospitalMarginBadge({ complete, pct }: { complete: boolean; pct: number | null }) {
    if (!complete) return <Badge variant="warning">Biaya belum lengkap</Badge>;
    if (pct === null) return <Badge variant="neutral">Tidak tersedia</Badge>;
    if (pct < 0) return <Badge variant="danger">{`Merugi (${formatPercent(pct)})`}</Badge>;
    if (pct === 0) return <Badge variant="warning">0%</Badge>;
    return <Badge variant={pct < 10 ? 'danger' : pct < 15 ? 'warning' : 'success'}>{formatPercent(pct)}</Badge>;
}

type TopItemMetric = 'revenue' | 'margin' | 'qty';
type DashboardSection = 'overview' | 'finance' | 'operations';

const DASHBOARD_TABS: ReadonlyArray<{ id: DashboardSection; label: string }> = [
    { id: 'overview', label: 'Ringkasan & Grafik' },
    { id: 'finance', label: 'Laporan Keuangan' },
    { id: 'operations', label: 'Harga & Operasional' },
];

const OPERATION_ERROR_KEYS = [
    'ingredient_id',
    'new_buy_price',
    'reason',
    'expense_date',
    'category',
    'description',
    'amount',
];

function formatCompactRp(value: number): string {
    const abs = Math.abs(value);
    if (abs >= 1_000_000) {
        return `${formatRupiah(value / 1_000_000, { decimals: 1 })} jt`;
    }
    if (abs >= 1_000) {
        return `${formatRupiah(value / 1_000, { decimals: 0 })} rb`;
    }
    return formatRupiah(value);
}

function shortHospitalLabel(name: string, city: string): string {
    if (name.length <= 22) return name;
    return city && city !== '-' ? `${name.slice(0, 14).trim()} (${city})` : name.slice(0, 22) + '...';
}

function formatLocalCalendarDate(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

export default function PtMasAdminDashboard({
    period,
    today,
    summary,
    timeReconciliation,
    ownerReport,
    purchasePriceAnalytics,
    revenueByHospital,
    priceComparisonChart,
    marketTrendAnalytics,
    topItems,
    topItemsByMetric,
    fulfillmentAnalytics,
    recentPriceLogs,
    expenses,
    volatileOptions,
}: Props) {
    const { errors } = usePage().props;
    const [activeSection, setActiveSection] = useState<DashboardSection>('overview');
    const tabRefs = useRef<Partial<Record<DashboardSection, HTMLButtonElement | null>>>({});
    const [selectedCommodityId, setSelectedCommodityId] = useState<number>(
        marketTrendAnalytics[0]?.ingredient_id ?? 0,
    );
    const [topItemMetric, setTopItemMetric] = useState<TopItemMetric>('revenue');

    const priceForm = useForm({
        ingredient_id: volatileOptions[0] ? String(volatileOptions[0].id) : '',
        new_buy_price: volatileOptions[0] ? String(volatileOptions[0].standard_price) : '',
        reason: '',
    });

    const expenseForm = useForm({
        expense_date: today ?? formatLocalCalendarDate(new Date()),
        category: 'manpower',
        description: '',
        amount: '',
    });

    const availableTabs = useMemo(
        () =>
            DASHBOARD_TABS.filter((tab) =>
                tab.id === 'finance' ? Boolean(ownerReport && timeReconciliation) : true,
            ),
        [ownerReport, timeReconciliation],
    );

    useEffect(() => {
        const hasOpError =
            priceForm.hasErrors ||
            expenseForm.hasErrors ||
            OPERATION_ERROR_KEYS.some((key) => Boolean((errors as Record<string, string | undefined>)[key]));
        if (hasOpError) {
            setActiveSection('operations');
        }
    }, [errors, priceForm.hasErrors, expenseForm.hasErrors]);

    const handleSectionKeyDown = (event: KeyboardEvent<HTMLButtonElement>, currentIndex: number) => {
        let nextIndex: number | null = null;
        if (event.key === 'ArrowRight') nextIndex = (currentIndex + 1) % availableTabs.length;
        else if (event.key === 'ArrowLeft') nextIndex = (currentIndex - 1 + availableTabs.length) % availableTabs.length;
        else if (event.key === 'Home') nextIndex = 0;
        else if (event.key === 'End') nextIndex = availableTabs.length - 1;

        if (nextIndex !== null) {
            event.preventDefault();
            const target = availableTabs[nextIndex];
            setActiveSection(target.id);
            tabRefs.current[target.id]?.focus();
        }
    };

    const activeTrend = useMemo(
        () =>
            marketTrendAnalytics.find((item) => item.ingredient_id === selectedCommodityId) ??
            marketTrendAnalytics[0] ??
            null,
        [marketTrendAnalytics, selectedCommodityId],
    );

    // BI Chart #1: Line Chart Time-Series Tren Harga Beli (Log Pasar / Nota Pembelian) vs Harga Kontrak
    const trendLineConfig = useMemo<ChartConfiguration<'line'>>(() => {
        const points = activeTrend?.points ?? [];
        const isRisingDanger = (activeTrend?.buy_change_pct ?? 0) > 0;
        const buyDatasetLabel =
            activeTrend?.price_source === 'purchase_receipt'
                ? 'Harga Beli Nota Penerimaan'
                : 'Harga Beli Pasar (Log)';

        return {
            type: 'line',
            data: {
                labels: points.map((p) => p.label),
                datasets: [
                    {
                        label: 'Harga Kontrak RS (Terkunci)',
                        data: points.map((p) => p.contract_price),
                        borderColor: '#1D4ED8',
                        backgroundColor: 'rgba(29, 78, 216, 0.06)',
                        borderWidth: 2,
                        borderDash: [6, 4],
                        pointRadius: 3,
                        pointBackgroundColor: '#1D4ED8',
                        tension: 0,
                        fill: false,
                    },
                    {
                        label: buyDatasetLabel,
                        data: points.map((p) => p.buy_price),
                        borderColor: isRisingDanger ? '#E11D48' : '#0891B2',
                        backgroundColor: isRisingDanger ? 'rgba(225, 29, 72, 0.12)' : 'rgba(8, 145, 178, 0.12)',
                        borderWidth: 2.5,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: isRisingDanger ? '#E11D48' : '#0891B2',
                        tension: 0.25,
                        fill: true,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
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
                    y: {
                        beginAtZero: false,
                        ticks: {
                            callback: (val) => formatCompactRp(Number(val)),
                        },
                    },
                },
            },
        };
    }, [activeTrend]);

    // BI Chart #1b: Snapshot Bar Dual-Pricing Komoditas Utama sesuai bulan terpilih
    const dualPricingBarConfig = useMemo<ChartConfiguration<'bar'>>(
        () => ({
            type: 'bar',
            data: {
                labels: priceComparisonChart.labels,
                datasets: [
                    {
                        label: 'Harga Kontrak RS',
                        data: priceComparisonChart.sellPrices,
                        backgroundColor: 'rgba(29, 78, 216, 0.86)',
                        borderRadius: 5,
                    },
                    {
                        label: 'Harga Beli (Log / Nota)',
                        data: priceComparisonChart.buyPrices,
                        backgroundColor: 'rgba(6, 182, 212, 0.65)',
                        borderRadius: 5,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                if (ctx.raw === null || ctx.raw === undefined) {
                                    return `${ctx.dataset.label}: Belum tersedia`;
                                }
                                const base = `${ctx.dataset.label}: ${formatRupiah(Number(ctx.parsed.y ?? 0))}`;
                                if (ctx.datasetIndex === 1) {
                                    const source = priceComparisonChart.sources?.[ctx.dataIndex];
                                    const rawDate = priceComparisonChart.dates?.[ctx.dataIndex];
                                    const carry = priceComparisonChart.isCarryOver?.[ctx.dataIndex];
                                    const extras = [
                                        source,
                                        rawDate ? formatCompactDate(rawDate) : null,
                                        carry ? 'harga terakhir sebelum periode' : null,
                                    ].filter(Boolean);
                                    return extras.length > 0 ? `${base} (${extras.join(', ')})` : base;
                                }
                                return base;
                            },
                        },
                    },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { callback: (val) => formatCompactRp(Number(val)) },
                    },
                },
            },
        }),
        [priceComparisonChart],
    );

    // BI Chart #2: Grouped Bar Perbandingan Omzet, Modal HPP & Margin per Rumah Sakit
    const hospitalMarginBarConfig = useMemo<ChartConfiguration<'bar'>>(
        () => ({
            type: 'bar',
            data: {
                labels: revenueByHospital.map((rs) => shortHospitalLabel(rs.customer_name, rs.city)),
                datasets: [
                    {
                        label: 'Omzet Kontrak',
                        data: revenueByHospital.map((rs) => rs.revenue),
                        backgroundColor: 'rgba(37, 99, 235, 0.86)',
                        borderRadius: 6,
                    },
                    {
                        label: 'Estimasi HPP',
                        data: revenueByHospital.map((rs) => rs.is_cost_complete === false ? null : rs.cogs),
                        backgroundColor: 'rgba(148, 163, 184, 0.72)',
                        borderRadius: 6,
                    },
                    {
                        label: 'Estimasi Laba Kotor',
                        data: revenueByHospital.map((rs) => rs.is_cost_complete === false ? null : rs.margin),
                        backgroundColor: 'rgba(5, 150, 105, 0.88)',
                        borderRadius: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => `${ctx.dataset.label}: ${formatRupiah(Number(ctx.parsed.y ?? 0))}`,
                        },
                    },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { callback: (val) => formatCompactRp(Number(val)) },
                    },
                },
            },
        }),
        [revenueByHospital],
    );

    // BI Chart #3: Gunakan estimasi per barang agar biaya parsial tidak masuk peringkat margin.
    const sortedTopItems = useMemo(() => {
        if (!ownerReport && topItemsByMetric) return topItemsByMetric[topItemMetric] ?? topItems;

        const rows = ownerReport ? ownerReport.by_item.map((item) => ({
            name: item.name,
            unit: item.unit,
            orders_count: item.orders_count,
            total_qty: item.qty,
            total_revenue: item.revenue,
            total_margin: item.is_cost_complete ? item.estimated_gross_profit : null,
            margin_pct: item.is_cost_complete ? item.estimated_gross_margin_pct : null,
        })) : [...topItems];

        if (topItemMetric === 'margin') {
            return rows.filter((item) => item.total_margin !== null)
                .sort((a, b) => (b.total_margin ?? 0) - (a.total_margin ?? 0)).slice(0, 8);
        }
        const metric = topItemMetric === 'qty' ? 'total_qty' : 'total_revenue';
        return rows.sort((a, b) => b[metric] - a[metric]).slice(0, 8);
    }, [ownerReport, topItems, topItemsByMetric, topItemMetric]);

    const topItemsBarConfig = useMemo<ChartConfiguration<'bar'>>(() => {
        const meta =
            topItemMetric === 'margin'
                ? { label: 'Estimasi Margin Kotor (Rp)', color: 'rgba(5, 150, 105, 0.86)' }
                : topItemMetric === 'qty'
                  ? { label: 'Volume Kirim (Unit)', color: 'rgba(8, 145, 178, 0.86)' }
                  : { label: 'Omzet Kontrak (Rp)', color: 'rgba(29, 78, 216, 0.86)' };

        return {
            type: 'bar',
            data: {
                labels: sortedTopItems.map((it) => `${it.name} (${it.unit})`),
                datasets: [
                    {
                        label: meta.label,
                        data: sortedTopItems.map((it) =>
                            topItemMetric === 'margin'
                                ? it.total_margin
                                : topItemMetric === 'qty'
                                  ? it.total_qty
                                  : it.total_revenue,
                        ),
                        backgroundColor: meta.color,
                        borderRadius: 6,
                    },
                ],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const val = Number(ctx.parsed.x ?? 0);
                                if (topItemMetric === 'qty') {
                                    const row = sortedTopItems[ctx.dataIndex];
                                    return `${formatDecimal(val, 3)} ${row?.unit ?? ''}`;
                                }
                                return `${meta.label}: ${formatRupiah(val)}`;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: {
                            callback: (val) =>
                                topItemMetric === 'qty' ? formatDecimal(Number(val), 3) : formatCompactRp(Number(val)),
                        },
                    },
                },
            },
        };
    }, [sortedTopItems, topItemMetric]);

    // BI Chart #4: Doughnut Rasio Retur & Akurasi Timbang Aktual vs PO
    const returnDoughnutConfig = useMemo<ChartConfiguration<'doughnut'>>(
        () => ({
            type: 'doughnut',
            data: {
                labels: ['Sesuai PO (Tepat)', 'Kurang / Retur / Susut', 'Lebih Timbang (Segar)'],
                datasets: [
                    {
                        data: [
                            fulfillmentAnalytics.exact_count,
                            fulfillmentAnalytics.short_return_count,
                            fulfillmentAnalytics.over_count,
                        ],
                        backgroundColor: ['#059669', '#E11D48', '#0284C7'],
                        borderColor: '#FFFFFF',
                        borderWidth: 2,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '64%',
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => `${ctx.label}: ${ctx.parsed} baris item`,
                        },
                    },
                },
            },
        }),
        [fulfillmentAnalytics],
    );

    const submitMarketPrice = (e: FormEvent) => {
        e.preventDefault();
        priceForm.post('/admin/market-prices', {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => priceForm.setData('reason', ''),
        });
    };

    const submitExpense = (e: FormEvent) => {
        e.preventDefault();
        expenseForm.post('/admin/expenses', {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                expenseForm.setData((prev) => ({ ...prev, description: '', amount: '' }));
            },
        });
    };

    const complete = summary.is_cost_complete !== false && ownerReport?.business.is_cost_complete !== false;
    const correction = formatInvoiceAdjustment(summary.invoice_adjustment);
    const operatingProfit = summary.operating_profit === undefined ? summary.net_profit : summary.operating_profit;
    const operatingMargin = summary.operating_margin_pct === undefined ? summary.net_margin_pct : summary.operating_margin_pct;
    const profitStyle = !complete || operatingProfit === null
        ? 'border-amber-200 bg-amber-50/50 text-amber-900'
        : operatingProfit < 0
            ? 'border-danger-border bg-danger-bg text-danger-text'
            : 'border-emerald-200 bg-emerald-50/50 text-emerald-800';
    const alertMeta = activeTrend ? ALERT_META[activeTrend.margin_alert] : null;

    return (
        <ErpLayout title="Beranda Margin & Analitik PT MAS">
            <PageHeader
                eyebrow={`Analitik & Audit Pemilik · Periode ${formatPeriodMonth(period)}`}
                title="Beranda Margin & Analitik PT MAS"
                subtitle="Pantau omzet, estimasi laba operasional, risiko harga beli, dan akurasi kirim."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <search aria-label="Periode laporan">
                            <form
                                action="/admin/margin"
                                method="get"
                                aria-labelledby="period-label"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    const period = String(new FormData(event.currentTarget).get('period'));
                                    router.get('/admin/margin', { period });
                                }}
                                className="flex flex-wrap items-center gap-2"
                            >
                                <label id="period-label" htmlFor="report-period" className="text-xs font-semibold text-ink">Bulan laporan</label>
                                <MonthInput
                                    key={period}
                                    id="report-period"
                                    name="period"
                                    defaultValue={period}
                                    required
                                    aria-labelledby="period-label"
                                />
                                <Button type="submit">Terapkan</Button>
                            </form>
                        </search>
                    </div>
                }
            />

            <div className="mb-4">
                <ErrorSummary errors={{ ...errors, ...priceForm.errors, ...expenseForm.errors }} />
            </div>

            {/* Baris 1: 4 KPI Finansial Utama */}
            <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-xl border border-line bg-white p-5">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Omzet Realisasi</p>
                    <p className="mt-1.5 text-xl font-bold text-blue-700 tabular-nums">{formatRupiah(summary.total_revenue)}</p>
                    <p className="mt-1 text-xs text-muted">
                        {`${summary.order_count} nota terkirim${correction ? ` · Koreksi ${correction}` : ''}`}
                    </p>
                </div>
                <div className="rounded-xl border border-line bg-white p-5">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted" title="HPP: Harga Pokok Penjualan">
                        Estimasi HPP (Pilot)
                    </p>
                    <p className="mt-1.5 text-xl font-bold text-ink tabular-nums">{complete && summary.total_cogs !== null ? formatRupiah(summary.total_cogs) : 'Belum lengkap'}</p>
                    <p className="mt-1 text-xs text-muted">
                        {`Margin kotor: ${!complete ? 'Belum lengkap' : summary.gross_margin_pct !== null ? formatPercent(summary.gross_margin_pct) : 'Tidak tersedia'}`}
                    </p>
                </div>
                <div className="rounded-xl border border-line bg-white p-5">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Biaya Operasional</p>
                    <p className="mt-1.5 text-xl font-bold text-amber-700 tabular-nums">{formatRupiah(summary.total_expenses)}</p>
                    <p className="mt-1 text-xs text-muted">{`${expenses.length} pos beban tercatat`}</p>
                </div>
                <div className={`rounded-xl border p-5 ${profitStyle}`}>
                    <p className="text-xs font-semibold uppercase tracking-wider">Estimasi Laba Operasional</p>
                    <p className="mt-1.5 text-xl font-bold tabular-nums">{complete && operatingProfit !== null ? formatRupiah(operatingProfit) : 'Belum lengkap'}</p>
                    <p className="mt-1 text-xs">
                        {`Margin: ${!complete ? 'Belum lengkap' : operatingMargin !== null ? formatPercent(operatingMargin) : 'Tidak tersedia'} · Akurasi: ${fulfillmentAnalytics.fulfillment_accuracy_pct === null ? 'Belum tersedia' : formatPercent(fulfillmentAnalytics.fulfillment_accuracy_pct)}`}
                    </p>
                </div>
            </div>

            {/* Navigasi 3 Kelompok Tampilan Beranda + Pintasan Cepat */}
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-line pb-2">
                <div
                    role="tablist"
                    aria-label="Bagian beranda margin dan analitik"
                    className="-mb-[9px] flex flex-wrap gap-1.5"
                >
                    {availableTabs.map((tab, index) => {
                        const selected = activeSection === tab.id;
                        return (
                            <button
                                key={tab.id}
                                ref={(el) => {
                                    tabRefs.current[tab.id] = el;
                                }}
                                id={`dashboard-tab-${tab.id}`}
                                role="tab"
                                type="button"
                                aria-selected={selected}
                                aria-controls={`dashboard-panel-${tab.id}`}
                                tabIndex={selected ? 0 : -1}
                                onClick={() => setActiveSection(tab.id)}
                                onKeyDown={(e) => handleSectionKeyDown(e, index)}
                                className={`min-h-10 rounded-t-lg border-b-2 px-4 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                    selected
                                        ? 'border-primary bg-white text-primary'
                                        : 'border-transparent text-muted hover:border-slate-300 hover:text-ink'
                                }`}
                            >
                                {tab.label}
                            </button>
                        );
                    })}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <Button variant="outline" size="sm" href="/admin/price-periods">Periode Harga</Button>
                    <Button variant="outline" size="sm" href="/order-intakes" routeName="order-intakes.index">
                        <Icon name="inbox" className="h-3.5 w-3.5" />
                        <span>{`Intake PO (${summary.pending_intakes})`}</span>
                    </Button>
                    <Button variant="outline" size="sm" href={`/monthly-invoices?billing_period=${period}`} routeName="monthly-invoices.index">
                        <Icon name="file" className="h-3.5 w-3.5" />
                        <span>{`Rekap Invoice ${formatPeriodMonth(period)} (${summary.unbilled_notas})`}</span>
                    </Button>
                </div>
            </div>

            {activeSection === 'finance' && ownerReport && timeReconciliation && (
                <section
                    id="dashboard-panel-finance"
                    role="tabpanel"
                    aria-labelledby="dashboard-tab-finance"
                >
                    <OwnerFinancialReportPanel period={period} report={ownerReport} reconciliation={timeReconciliation} />
                </section>
            )}

            {activeSection === 'overview' && (
                <section
                    id="dashboard-panel-overview"
                    role="tabpanel"
                    aria-labelledby="dashboard-tab-overview"
                >
            {/* Baris 2: BI #1 — Tren Kenaikan Harga Pasar vs Harga Kontrak + Perbandingan Kontrak vs Pasar */}
            <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="rounded-xl border border-line bg-white p-5 lg:col-span-7">
                    <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h2 className="text-sm font-bold text-ink">Tren Harga Beli vs Harga Kontrak RS</h2>
                            <p className="text-xs text-muted">
                                {`Harga pasar atau nota pembelian hingga ${formatPeriodMonth(period)}.`}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-1.5">
                            {activeTrend?.price_source_label && (
                                <Badge variant={activeTrend.price_source === 'purchase_receipt' ? 'info' : activeTrend.price_source === 'market_log' ? 'neutral' : 'warning'}>
                                    {activeTrend.price_source_label}
                                </Badge>
                            )}
                            {alertMeta && <Badge variant={alertMeta.variant}>{alertMeta.label}</Badge>}
                        </div>
                    </div>

                    {marketTrendAnalytics.length > 0 && (
                        <div className="mb-3 flex flex-wrap gap-1.5">
                            {marketTrendAnalytics.map((item) => {
                                const isActive = activeTrend?.ingredient_id === item.ingredient_id;
                                return (
                                    <button
                                        key={item.ingredient_id}
                                        type="button"
                                        onClick={() => setSelectedCommodityId(item.ingredient_id)}
                                        className={`min-h-8 focus-visible:ring-2 focus-visible:ring-primary rounded-full border px-3 py-1 text-xs font-semibold transition ${
                                            isActive
                                                ? 'border-blue-600 bg-blue-600 text-white shadow-sm'
                                                : 'border-line bg-slate-50 text-ink hover:border-blue-300 hover:bg-blue-50/60'
                                        }`}
                                    >
                                        {item.name}
                                        {item.buy_change_pct !== null && (
                                            <span
                                                className={`ml-1.5 font-mono text-[10px] ${
                                                    isActive
                                                        ? 'text-blue-100'
                                                        : item.buy_change_pct > 0
                                                          ? 'text-red-600'
                                                          : 'text-emerald-700'
                                                }`}
                                            >
                                                {item.buy_change_pct > 0 ? '+' : ''}{formatPercent(item.buy_change_pct)}
                                            </span>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    )}

                    {activeTrend && (
                        <div className="mb-3 grid gap-2 rounded-lg border border-line bg-slate-50/70 p-2.5 text-xs sm:grid-cols-3">
                            <div>
                                <p className="text-[10px] font-semibold uppercase text-muted">Harga Kontrak</p>
                                <p className="font-mono font-bold text-blue-700 tabular-nums">
                                    {activeTrend.contract_price === null ? 'Belum tersedia' : `${formatRupiah(activeTrend.contract_price)}/${activeTrend.unit}`}
                                </p>
                            </div>
                            <div>
                                <p className="text-[10px] font-semibold uppercase text-muted">
                                    {activeTrend.price_source === 'purchase_receipt'
                                        ? 'Harga Beli Nota'
                                        : activeTrend.price_source === 'master_reference'
                                          ? 'Acuan Master'
                                          : 'Harga Beli Terakhir'}
                                </p>
                                <p className="font-mono font-bold text-ink tabular-nums">
                                    {activeTrend.current_buy_price === null ? (
                                        activeTrend.margin_alert === 'ambiguous_price' ? 'Beberapa harga pada hari yang sama' : 'Belum tersedia'
                                    ) : (
                                        <>
                                            {formatRupiah(activeTrend.current_buy_price)}{' '}
                                            {activeTrend.buy_change_pct !== null && activeTrend.points.length > 0 && (
                                                <span className={activeTrend.buy_change_pct > 0 ? 'text-red-600' : 'text-emerald-700'}>
                                                    ({activeTrend.buy_change_pct > 0 ? '+' : ''}
                                                    {formatPercent(activeTrend.buy_change_pct)})
                                                </span>
                                            )}
                                        </>
                                    )}
                                </p>
                                {activeTrend.latest_price_date && (
                                    <p className="mt-0.5 text-[11px] text-muted">
                                        {`Tercatat ${formatCompactDate(activeTrend.latest_price_date)}${activeTrend.is_carry_over ? ` · harga terakhir sebelum ${formatPeriodMonth(period)}` : ''}`}
                                    </p>
                                )}
                                {activeTrend.points.length === 1 &&
                                    activeTrend.start_buy_price !== null &&
                                    activeTrend.current_buy_price !== null &&
                                    activeTrend.start_buy_price !== activeTrend.current_buy_price && (
                                        <p className="mt-0.5 text-[11px] text-muted">
                                            {`Sebelumnya ${formatRupiah(activeTrend.start_buy_price)}`}
                                        </p>
                                    )}
                            </div>
                            <div>
                                <p className="text-[10px] font-semibold uppercase text-muted">Sisa Selisih Margin</p>
                                <p className={`font-mono font-bold tabular-nums ${alertMeta ? SPREAD_COLORS[alertMeta.variant] : 'text-muted'}`}>
                                    {activeTrend.spread_rp === null
                                        ? '—'
                                        : activeTrend.spread_pct !== null
                                          ? `${formatRupiah(activeTrend.spread_rp)} (${formatPercent(activeTrend.spread_pct)})`
                                          : formatRupiah(activeTrend.spread_rp)}
                                </p>
                            </div>
                        </div>
                    )}

                    {!activeTrend || activeTrend.points.length === 0 ? (
                        <div className="flex h-[235px] items-center justify-center rounded-lg border border-dashed border-line px-4 text-center text-xs text-muted">
                            {activeTrend?.price_source === 'master_reference'
                                ? `Belum ada riwayat harga hingga ${formatPeriodMonth(period)}. Harga master hanya digunakan sebagai acuan.`
                                : `Belum ada catatan harga pasar atau nota pembelian hingga ${formatPeriodMonth(period)}.`}
                        </div>
                    ) : (
                        <div className="h-[235px]">
                            <ChartCanvas
                                config={trendLineConfig}
                                ariaLabel={`Grafik tren ${activeTrend.price_source_label ?? 'harga beli'} dibanding harga kontrak untuk ${activeTrend.name}`}
                            />
                        </div>
                    )}
                </div>

                <div className="rounded-xl border border-line bg-white p-5 lg:col-span-5">
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <div>
                            <h2 className="text-sm font-bold text-ink">Perbandingan Kontrak vs Pasar / Nota</h2>
                            <p className="text-xs text-muted">
                                {`Harga terakhir hingga ${formatPeriodMonth(period)} dari log pasar atau nota penerimaan.`}
                            </p>
                        </div>
                        <Badge variant="info">Kontrak vs Beli</Badge>
                    </div>
                    {priceComparisonChart.labels.length === 0 ||
                    (priceComparisonChart.buyPrices.every((p) => p === null) &&
                        priceComparisonChart.sellPrices.every((p) => p === null)) ? (
                        <div className="flex h-[310px] items-center justify-center rounded-lg border border-dashed border-line px-4 text-center text-xs text-muted">
                            {`Belum ada catatan harga pasar atau nota pembelian hingga ${formatPeriodMonth(period)}.`}
                        </div>
                    ) : (
                        <div className="h-[310px]">
                            <ChartCanvas
                                config={dualPricingBarConfig}
                                ariaLabel="Grafik batang perbandingan harga kontrak jual dengan harga beli log pasar atau nota penerimaan lintas komoditas"
                            />
                        </div>
                    )}
                </div>
            </div>

            {/* Baris 3: BI #2 — Perbandingan Margin per Rumah Sakit */}
            <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="rounded-xl border border-line bg-white p-5 lg:col-span-7">
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <div>
                            <h2 className="text-sm font-bold text-ink">Perbandingan Omzet, Estimasi HPP &amp; Estimasi Margin per Rumah Sakit</h2>
                            <p className="text-xs text-muted">
                                Bandingkan performa penjualan dan estimasi margin kotor (metode pilot) tiap rumah sakit pada periode {formatPeriodMonth(period)}.
                            </p>
                        </div>
                        <Badge variant="success">{`${revenueByHospital.length} RS Aktif`}</Badge>
                    </div>
                    {revenueByHospital.length === 0 ? (
                        <div className="flex h-[260px] items-center justify-center rounded-lg border border-dashed border-line text-xs text-muted">
                            Belum ada transaksi pengiriman rumah sakit pada periode {formatPeriodMonth(period)}.
                        </div>
                    ) : (
                        <div className="h-[260px]">
                            <ChartCanvas
                                config={hospitalMarginBarConfig}
                                ariaLabel="Grafik batang perbandingan omzet, HPP, dan margin per rumah sakit"
                            />
                        </div>
                    )}
                </div>

                <div className="rounded-xl border border-line bg-white p-5 lg:col-span-5">
                    <h2 className="mb-3 text-sm font-bold text-ink">Rincian Estimasi Kontribusi Margin per RS</h2>
                    <div className="max-h-[260px] space-y-2.5 overflow-y-auto pr-1">
                        {revenueByHospital.length === 0 ? (
                            <p className="py-10 text-center text-xs text-muted">Belum ada transaksi pada periode {formatPeriodMonth(period)}.</p>
                        ) : (
                            revenueByHospital.map((rs) => {
                                const hasCompleteCost = rs.is_cost_complete !== false;
                                const barWidth = Math.max(4, Math.min(100, (rs.margin_pct ?? 0) * 2.5));
                                return (
                                    <div key={rs.customer_id} className="rounded-lg border border-line bg-slate-50/70 p-3">
                                        <div className="flex items-center justify-between gap-2">
                                            <div>
                                                <p className="text-xs font-bold text-ink">{rs.customer_name}</p>
                                                <p className="text-[11px] text-muted">
                                                    {rs.city} · {rs.orders_count} pengiriman
                                                </p>
                                            </div>
                                            <HospitalMarginBadge complete={hasCompleteCost} pct={rs.margin_pct} />
                                        </div>
                                        {hasCompleteCost && (rs.margin_pct ?? 0) > 0 && (
                                            <div className="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-200">
                                                <div
                                                    className="h-full rounded-full bg-emerald-600 transition-all"
                                                    style={{ width: `${barWidth}%` }}
                                                />
                                            </div>
                                        )}
                                        <div className="mt-1.5 flex items-center justify-between font-mono text-[11px]">
                                            <span className="text-muted">Omzet: {formatRupiah(rs.revenue)}</span>
                                            <span className="font-bold text-ink">Est. Margin: {!hasCompleteCost ? 'Belum lengkap' : rs.margin === null ? 'Tidak tersedia' : formatRupiah(rs.margin)}</span>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>
            </div>

            {/* Baris 4: BI #3 (Top Item) & BI #4 (Rasio Retur & Akurasi Kirim) */}
            <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="rounded-xl border border-line bg-white p-5 lg:col-span-7">
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 id="top-items-title" className="text-sm font-bold text-ink">Barang Terlaris &amp; Estimasi Penyumbang Margin</h2>
                            <p className="text-xs text-muted">
                                Peringkat bahan makanan berdasarkan omzet kontrak, estimasi margin kotor (metode pilot), atau volume kirim.
                            </p>
                        </div>
                        <div className="inline-flex rounded-lg border border-line bg-slate-50 p-0.5 text-xs">
                            {(
                                [
                                    ['revenue', 'Omzet'],
                                    ['margin', 'Margin'],
                                    ['qty', 'Volume'],
                                ] as const
                            ).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => setTopItemMetric(key)}
                                    className={`min-h-8 focus-visible:ring-2 focus-visible:ring-primary rounded-md px-2.5 py-1 font-semibold transition ${
                                        topItemMetric === key
                                            ? 'bg-blue-600 text-white shadow-sm'
                                            : 'text-muted hover:text-ink'
                                    }`}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                    </div>

                    {sortedTopItems.length === 0 ? (
                        <div className="flex h-[260px] items-center justify-center rounded-lg border border-dashed border-line text-xs text-muted">
                            {topItemMetric === 'margin'
                                ? 'Belum ada barang dengan biaya lengkap pada periode ini.'
                                : `Belum ada barang terkirim pada periode ${formatPeriodMonth(period)}.`}
                        </div>
                    ) : (
                        <>
                            <div className="h-[250px]">
                                <ChartCanvas
                                    config={topItemsBarConfig}
                                    ariaLabel="Grafik horizontal barang terlaris dan penyumbang margin"
                                />
                            </div>
                            <details className="mt-4 border-t border-line pt-3">
                                <summary className="cursor-pointer select-none text-xs font-semibold text-primary hover:underline">
                                    {`Lihat rincian tabel ${Math.min(5, sortedTopItems.length)} barang teratas`}
                                </summary>
                                <div role="region" tabIndex={0} aria-labelledby="top-items-title" className="mt-3 max-h-96 overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead className="sticky top-0 z-10 bg-canvas text-[10px] font-semibold uppercase tracking-wider text-muted">
                                            <tr>
                                                <th scope="col" className="py-1.5 pr-2">Barang</th>
                                                <th scope="col" className="px-2 py-1.5 text-right">Jumlah</th>
                                                <th scope="col" className="px-2 py-1.5 text-right">Omzet</th>
                                                <th scope="col" className="pl-2 py-1.5 text-right">Est. Margin</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-line">
                                            {sortedTopItems.slice(0, 5).map((item) => (
                                                <tr key={`${item.name}-${item.unit}`}>
                                                    <td className="py-1.5 pr-2 font-medium text-ink">
                                                        {item.name}{' '}
                                                        <span className="font-mono text-[10px] text-muted">{`(${item.orders_count}x pesanan)`}</span>
                                                    </td>
                                                    <td className="px-2 py-1.5 text-right font-mono tabular-nums text-muted">
                                                        {`${formatDecimal(item.total_qty, 3)} ${item.unit}`}
                                                    </td>
                                                    <td className="px-2 py-1.5 text-right font-mono tabular-nums text-ink">
                                                        {formatRupiah(item.total_revenue)}
                                                    </td>
                                                    <td className="py-1.5 pl-2 text-right font-mono font-semibold tabular-nums text-emerald-700">
                                                        {item.total_margin === null
                                                            ? 'Belum lengkap'
                                                            : item.margin_pct === null
                                                              ? formatRupiah(item.total_margin)
                                                              : `${formatRupiah(item.total_margin)} (${formatPercent(item.margin_pct)})`}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        </>
                    )}
                </div>

                <div className="rounded-xl border border-line bg-white p-5 lg:col-span-5">
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <div>
                            <h2 className="text-sm font-bold text-ink">Rasio Retur &amp; Akurasi Timbang Kirim</h2>
                            <p className="text-xs text-muted">
                                Perbandingan jumlah PO dibanding aktual diterima RS pada nota terselesaikan.
                            </p>
                        </div>
                        <Badge
                            variant={
                                fulfillmentAnalytics.delivered_lines_count === 0 || fulfillmentAnalytics.return_line_rate_pct === null
                                    ? 'neutral'
                                    : fulfillmentAnalytics.return_line_rate_pct > 15
                                      ? 'danger'
                                      : fulfillmentAnalytics.return_line_rate_pct > 5
                                        ? 'warning'
                                        : 'success'
                            }
                        >
                            {fulfillmentAnalytics.delivered_lines_count === 0 || fulfillmentAnalytics.return_line_rate_pct === null
                                ? 'Belum tersedia'
                                : `Retur ${formatPercent(fulfillmentAnalytics.return_line_rate_pct)}`}
                        </Badge>
                    </div>

                    <div className="mb-3 grid grid-cols-3 gap-2 rounded-lg border border-line bg-slate-50/70 p-2.5 text-center text-xs">
                        <div>
                            <p className="text-[10px] font-semibold uppercase text-muted">Akurasi Kirim</p>
                            <p
                                className={`font-mono text-sm font-bold tabular-nums ${
                                    fulfillmentAnalytics.fulfillment_accuracy_pct === null ? 'text-muted' : 'text-emerald-700'
                                }`}
                            >
                                {fulfillmentAnalytics.fulfillment_accuracy_pct === null
                                    ? 'Belum tersedia'
                                    : formatPercent(fulfillmentAnalytics.fulfillment_accuracy_pct)}
                            </p>
                        </div>
                        <div>
                            <p className="text-[10px] font-semibold uppercase text-muted">Baris Retur</p>
                            <p
                                className={`font-mono text-sm font-bold tabular-nums ${
                                    fulfillmentAnalytics.delivered_lines_count === 0 || fulfillmentAnalytics.return_line_rate_pct === null
                                        ? 'text-muted'
                                        : 'text-red-600'
                                }`}
                            >
                                {fulfillmentAnalytics.delivered_lines_count === 0 || fulfillmentAnalytics.return_line_rate_pct === null
                                    ? 'Belum tersedia'
                                    : formatPercent(fulfillmentAnalytics.return_line_rate_pct)}
                            </p>
                        </div>
                        <div>
                            <p className="text-[10px] font-semibold uppercase text-muted">Dampak Retur</p>
                            <p
                                className={`font-mono text-sm font-bold tabular-nums ${
                                    fulfillmentAnalytics.delivered_lines_count === 0 ? 'text-muted' : 'text-amber-700'
                                }`}
                            >
                                {fulfillmentAnalytics.delivered_lines_count === 0
                                    ? 'Belum tersedia'
                                    : formatCompactRp(fulfillmentAnalytics.short_value_rp)}
                            </p>
                        </div>
                    </div>

                    {fulfillmentAnalytics.delivered_lines_count === 0 ? (
                        <div className="flex h-[200px] items-center justify-center rounded-lg border border-dashed border-line text-xs text-muted">
                            Belum ada nota berstatus terkirim pada periode {formatPeriodMonth(period)}.
                        </div>
                    ) : (
                        <div className="h-[205px]">
                            <ChartCanvas
                                config={returnDoughnutConfig}
                                ariaLabel="Grafik donat rasio pengiriman tepat, retur atau kurang kirim, dan lebih timbang"
                            />
                        </div>
                    )}

                    <details className="mt-4 border-t border-line pt-3">
                        <summary className="cursor-pointer select-none text-xs font-semibold text-primary hover:underline">
                            {`Lihat catatan selisih & retur terbaru (${fulfillmentAnalytics.discrepancies.length})`}
                        </summary>
                        <div className="mt-3">
                            {fulfillmentAnalytics.delivered_lines_count === 0 ? (
                                <p className="rounded-lg bg-slate-50 px-3 py-2 text-xs text-muted">
                                    Belum ada pengiriman terselesaikan pada periode ini sehingga belum ada catatan selisih.
                                </p>
                            ) : fulfillmentAnalytics.discrepancies.length === 0 ? (
                                <p className="rounded-lg bg-emerald-50/70 px-3 py-2 text-xs text-emerald-800">
                                    Seluruh baris pengiriman pada periode ini diterima 100% sesuai jumlah PO.
                                </p>
                            ) : (
                                <div className="space-y-1.5">
                                    {fulfillmentAnalytics.discrepancies.slice(0, 4).map((d, idx) => (
                                        <div
                                            key={`${d.order_id}-${d.item_name}-${idx}`}
                                            className="flex items-center justify-between gap-2 rounded-lg border border-line bg-slate-50/60 px-2.5 py-2 text-xs"
                                        >
                                            <div className="min-w-0">
                                                <div className="flex items-center gap-1.5">
                                                    <span className="truncate font-semibold text-ink">{d.item_name}</span>
                                                    <Badge variant={d.type === 'short_return' ? 'danger' : 'info'} className="!px-1.5 !py-0 text-[10px]">
                                                        {d.type === 'short_return' ? 'Retur/Kurang' : 'Lebih Timbang'}
                                                    </Badge>
                                                </div>
                                                <p className="truncate text-[11px] text-muted">
                                                    {`${d.customer_name} · ${d.nota_number}`}
                                                </p>
                                            </div>
                                            <div className="shrink-0 text-right font-mono">
                                                <div className={d.type === 'short_return' ? 'font-bold text-red-600' : 'font-bold text-sky-700'}>
                                                    {`${d.diff_qty > 0 ? '+' : ''}${formatDecimal(d.diff_qty, 3)} ${d.unit}`}
                                                </div>
                                                <div className="text-[10px] text-muted">
                                                    {`${formatDecimal(d.ordered_qty, 3)} -> ${formatDecimal(d.delivered_qty, 3)}`}
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </details>
                </div>
            </div>
                </section>
            )}

            {activeSection === 'operations' && (
                <section
                    id="dashboard-panel-operations"
                    role="tabpanel"
                    aria-labelledby="dashboard-tab-operations"
                >
            {purchasePriceAnalytics && <PurchasePriceRiskPanel analytics={purchasePriceAnalytics} />}

            {/* Baris 5: Panel Aksi Admin/Pemilik (Disclosure agar tab tetap ringkas) */}
            <div className="mb-6 grid gap-4 lg:grid-cols-2">
                <details
                    open={
                        priceForm.hasErrors ||
                        ['ingredient_id', 'new_buy_price', 'reason'].some((k) =>
                            Boolean((errors as Record<string, string | undefined>)[k]),
                        )
                    }
                    className="rounded-xl border border-line bg-white"
                >
                    <summary className="flex cursor-pointer list-none items-center justify-between gap-2 px-5 py-4 text-sm font-bold text-ink hover:bg-slate-50/70">
                        <span className="flex items-center gap-2">
                            <Icon name="lock" className="h-4 w-4 text-primary" />
                            <span>Perbarui Harga Beli Pasar Harian</span>
                        </span>
                        <Badge variant="warning">Terkunci dari Gudang</Badge>
                    </summary>
                    <form
                        aria-label="Perbarui Harga Beli Pasar Harian"
                        method="post"
                        action="/admin/market-prices"
                        onSubmit={submitMarketPrice}
                        className="space-y-3 border-t border-line p-5"
                    >
                        <p className="text-xs text-muted">
                            Setiap perubahan harga beli pasar langsung memperbarui grafik tren BI, dicatat pada Riwayat Audit, dan tidak mengubah harga kontrak Nota yang sudah terbit.
                        </p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label htmlFor="admin-ingredient_id" className="mb-1 block text-xs font-semibold text-ink">Komoditas / Bahan</label>
                                <select
                                    id="admin-ingredient_id"
                                    name="ingredient_id"
                                    value={priceForm.data.ingredient_id}
                                    onChange={(e) => {
                                        const id = e.target.value;
                                        const found = volatileOptions.find((v) => String(v.id) === id);
                                        priceForm.setData((prev) => ({
                                            ...prev,
                                            ingredient_id: id,
                                            new_buy_price: found ? String(found.standard_price) : prev.new_buy_price,
                                        }));
                                    }}
                                    className="w-full rounded-lg border border-line focus-visible:ring-2 focus-visible:ring-primary bg-white px-3 py-2 text-xs"
                                    required
                                >
                                    {volatileOptions.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name} ({item.unit}) — Beli: {formatRupiah(item.standard_price)}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label htmlFor="admin-new_buy_price" className="mb-1 block text-xs font-semibold text-ink">Harga Beli Pasar Baru (Rp)</label>
                                <input
                                    id="admin-new_buy_price"
                                    name="new_buy_price"
                                    type="number"
                                    min="0"
                                    step="1"
                                    value={priceForm.data.new_buy_price}
                                    onChange={(e) => priceForm.setData('new_buy_price', e.target.value)}
                                    className="w-full rounded-lg border border-line focus-visible:ring-2 focus-visible:ring-primary px-3 py-2 font-mono text-xs"
                                    required
                                />
                            </div>
                        </div>
                        <div>
                            <label htmlFor="admin-reason" className="mb-1 block text-xs font-semibold text-ink">Alasan / Sumber Pasar</label>
                            <input
                                id="admin-reason"
                                name="reason"
                                type="text"
                                value={priceForm.data.reason}
                                onChange={(e) => priceForm.setData('reason', e.target.value)}
                                placeholder="Contoh: Harga ayam Pasar Gadang naik pagi ini"
                                className="w-full rounded-lg border border-line focus-visible:ring-2 focus-visible:ring-primary px-3 py-2 text-xs"
                            />
                        </div>
                        <Button type="submit" disabled={priceForm.processing}>
                            <Icon name="lock" className="h-3.5 w-3.5" />
                            <span>Simpan Harga Beli &amp; Catat Audit</span>
                        </Button>
                    </form>
                </details>

                <details
                    open={
                        expenseForm.hasErrors ||
                        ['expense_date', 'category', 'description', 'amount'].some((k) =>
                            Boolean((errors as Record<string, string | undefined>)[k]),
                        )
                    }
                    className="rounded-xl border border-line bg-white"
                >
                    <summary className="flex cursor-pointer list-none items-center justify-between gap-2 px-5 py-4 text-sm font-bold text-ink hover:bg-slate-50/70">
                        <span className="flex items-center gap-2">
                            <Icon name="plus" className="h-4 w-4 text-primary" />
                            <span>Catat Beban Operasional</span>
                        </span>
                        <span className="text-xs font-medium text-primary">Buka formulir</span>
                    </summary>
                    <form
                        aria-label="Catat Beban Operasional"
                        method="post"
                        action="/admin/expenses"
                        onSubmit={submitExpense}
                        className="space-y-3 border-t border-line p-5"
                    >
                        <p className="text-xs text-muted">
                            Jangan catat ulang biaya pembelian yang sudah masuk nilai persediaan. Biaya bersama dicatat di tingkat usaha.
                        </p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label htmlFor="admin-expense_date" className="mb-1 block text-xs font-semibold text-ink">Tanggal</label>
                                <DateInput
                                    id="admin-expense_date"
                                    name="expense_date"
                                    value={expenseForm.data.expense_date}
                                    onChange={(iso) => expenseForm.setData('expense_date', iso)}
                                    className="px-3 py-2 text-xs"
                                    required
                                />
                            </div>
                            <div>
                                <label htmlFor="admin-category" className="mb-1 block text-xs font-semibold text-ink">Kategori Beban</label>
                                <select
                                    id="admin-category"
                                    name="category"
                                    value={expenseForm.data.category}
                                    onChange={(e) => expenseForm.setData('category', e.target.value)}
                                    className="w-full rounded-lg border border-line focus-visible:ring-2 focus-visible:ring-primary bg-white px-3 py-2 text-xs"
                                >
                                    <option value="manpower">Tenaga Kerja / Sortir</option>
                                    <option value="waste">Susut / Bahan Rusak</option>
                                    <option value="transport">Armada / Pendingin</option>
                                    <option value="shipping">Ongkir / Pengiriman</option>
                                    <option value="other">Operasional Lainnya</option>
                                </select>
                            </div>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="sm:col-span-2">
                                <label htmlFor="admin-description" className="mb-1 block text-xs font-semibold text-ink">Keterangan</label>
                                <input
                                    id="admin-description"
                                    name="description"
                                    type="text"
                                    value={expenseForm.data.description}
                                    onChange={(e) => expenseForm.setData('description', e.target.value)}
                                    placeholder="Mis. Upah packing harian / BBM kirim Bali"
                                    className="w-full rounded-lg border border-line focus-visible:ring-2 focus-visible:ring-primary px-3 py-2 text-xs"
                                    required
                                />
                            </div>
                            <div>
                                <label htmlFor="admin-amount" className="mb-1 block text-xs font-semibold text-ink">Nominal (Rp)</label>
                                <input
                                    id="admin-amount"
                                    name="amount"
                                    type="number"
                                    min="1"
                                    step="1"
                                    value={expenseForm.data.amount}
                                    onChange={(e) => expenseForm.setData('amount', e.target.value)}
                                    className="w-full rounded-lg border border-line focus-visible:ring-2 focus-visible:ring-primary px-3 py-2 font-mono text-xs"
                                    required
                                />
                            </div>
                        </div>
                        <Button type="submit" disabled={expenseForm.processing}>
                            <Icon name="plus" className="h-3.5 w-3.5" />
                            <span>Simpan Beban Operasional</span>
                        </Button>
                    </form>
                </details>
            </div>

            {/* Baris 6: Tabel Riwayat Audit Perubahan Harga & Daftar Beban */}
            <div className="grid gap-6 lg:grid-cols-12">
                <div className="rounded-xl border border-line bg-white min-w-0 lg:col-span-7">
                    <div className="border-b border-line px-5 py-3.5">
                        <h2 id="audit-title" className="text-sm font-bold text-ink">Riwayat Audit Mutasi Harga Beli &amp; Kontrak</h2>
                    </div>
                    <div role="region" tabIndex={0} aria-labelledby="audit-title" className="max-h-96 overflow-x-auto">
                        <table className="w-full min-w-[540px] text-left text-xs tabular-nums">
                            <thead className="sticky top-0 z-10 border-b border-line bg-canvas font-semibold uppercase tracking-wider text-muted">
                                <tr>
                                    <th scope="col" className="px-4 py-2.5">Waktu</th>
                                    <th scope="col" className="px-4 py-2.5">Barang</th>
                                    <th scope="col" className="px-4 py-2.5 text-right">Lama -&gt; Baru</th>
                                    <th scope="col" className="px-4 py-2.5">Pelaku &amp; Alasan</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {recentPriceLogs.map((log) => (
                                    <tr key={log.id}>
                                        <td className="px-4 py-2.5 text-muted whitespace-nowrap">{formatCompactDateTime(log.recorded_at)}</td>
                                        <td className="px-4 py-2.5 font-semibold text-ink">
                                            {log.ingredient_name}{' '}
                                            <span className="font-mono text-[10px] text-muted">({log.unit})</span>
                                        </td>
                                        <td className="px-4 py-2.5 text-right font-mono whitespace-nowrap">
                                            {formatRupiah(log.old_price)} -&gt;{' '}
                                            <span className={log.delta > 0 ? 'font-bold text-red-600' : 'font-bold text-emerald-700'}>
                                                {formatRupiah(log.new_price)}
                                            </span>
                                        </td>
                                        <td className="px-4 py-2.5">
                                            <div className="font-medium text-ink">{log.changed_by}</div>
                                            <div className="text-[11px] text-muted">{log.reason}</div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="rounded-xl border border-line bg-white min-w-0 lg:col-span-5">
                    <div className="border-b border-line px-5 py-3.5">
                        <h2 id="expense-detail-title" className="text-sm font-bold text-ink">Rincian Beban Operasional Periode {formatPeriodMonth(period)}</h2>
                    </div>
                    <div role="region" tabIndex={0} aria-labelledby="expense-detail-title" className="max-h-96 overflow-x-auto">
                        <table className="w-full min-w-[460px] text-left text-xs tabular-nums">
                            <thead className="sticky top-0 z-10 border-b border-line bg-canvas font-semibold uppercase tracking-wider text-muted">
                                <tr>
                                    <th scope="col" className="px-4 py-2.5">Tgl &amp; Kategori</th>
                                    <th scope="col" className="px-4 py-2.5">Keterangan</th>
                                    <th scope="col" className="px-4 py-2.5 text-right">Nominal</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {expenses.map((exp) => (
                                    <tr key={exp.id}>
                                        <td className="px-4 py-2.5">
                                            <div className="font-mono text-[11px] text-muted">{formatCompactDate(exp.expense_date)}</div>
                                            <Badge variant="neutral">{EXPENSE_LABELS[exp.category] ?? exp.category}</Badge>
                                        </td>
                                        <td className="px-4 py-2.5 text-ink">
                                            {exp.description}
                                            {exp.created_by_name && <p className="mt-1 text-muted">Dicatat oleh {exp.created_by_name}</p>}
                                        </td>
                                        <td className="px-4 py-2.5 text-right font-mono font-semibold text-amber-800 whitespace-nowrap">
                                            {formatRupiah(exp.amount)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
                </section>
            )}
        </ErpLayout>
    );
}

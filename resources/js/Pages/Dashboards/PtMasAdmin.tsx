import { router, useForm, usePage } from '@inertiajs/react';
import type { ChartConfiguration } from 'chart.js';
import { useEffect, useMemo, useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import OwnerFinancialReportPanel, {
    ReportDetails,
    TAX_STATUS_NOTICE,
    formatInvoiceAdjustment,
    getHospitalAllocations,
} from '@/Components/Analytics/OwnerFinancialReportPanel';
import PurchasePriceRiskPanel from '@/Components/Analytics/PurchasePriceRiskPanel';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import FulfillmentRatioChart from '@/Components/Charts/FulfillmentRatioChart';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { DateInput, MonthInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatCompactDateTime, formatDecimal, formatPercent, formatPeriodMonth, formatRupiah } from '@/lib/units';
import type { OwnerFinancialReport, OwnerReportHospitalRow, PurchasePriceAnalytics, TimeReconciliationSummary } from '@/types/ptmas';

interface MarketTrendPoint {
    label: string;
    date?: string;
    buy_price: number;
    contract_price: number | null;
    source?: 'purchase_receipt';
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
    price_source?: 'purchase_receipt' | 'none';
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

interface ContractComparisonMeta {
    customer_id: number | null;
    customer_name: string | null;
    source: 'customer' | 'global' | 'unavailable';
    period_id: number | null;
    starts_on: string | null;
    ends_on: string | null;
    as_of: string;
    is_fallback: boolean;
}

interface ReviewQueueItem {
    id: number;
    po_number: string;
    external_po_number: string | null;
    customer_name: string;
    nota_category: string | null;
    created_at: string | null;
    delivery_date: string | null;
    is_new: boolean;
    review_url: string;
}

interface Props {
    period: string;
    today?: string;
    timeReconciliation?: TimeReconciliationSummary;
    ownerReport?: OwnerFinancialReport;
    purchasePriceAnalytics?: PurchasePriceAnalytics;
    contractComparison?: ContractComparisonMeta;
    comparisonCustomers?: Array<{ id: number; name: string }>;
    reviewQueue?: ReviewQueueItem[];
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
        active_customers_count?: number;
        transacting_customers_count?: number;
        new_intakes_today?: number;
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
    contractComparison,
    comparisonCustomers = [],
    reviewQueue = [],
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
    const { errors, adminFlowCounts } = usePage().props;
    const comparisonCustomerId = contractComparison?.customer_id ? String(contractComparison.customer_id) : '';
    const applyDashboardFilters = (nextPeriod: string, nextComparisonCustomerId: string) => {
        const params: Record<string, string> = { period: nextPeriod };
        if (nextComparisonCustomerId) {
            params.comparison_customer_id = nextComparisonCustomerId;
        }
        router.get('/admin/margin', params, { preserveScroll: true });
    };
    const comparisonBadge = (() => {
        if (!contractComparison) return null;
        if (contractComparison.source === 'customer') {
            return { label: 'Kontrak RS', variant: 'success' as BadgeVariant };
        }
        if (contractComparison.source === 'global') {
            return contractComparison.is_fallback
                ? { label: 'Fallback Umum', variant: 'warning' as BadgeVariant }
                : { label: 'Harga Umum', variant: 'info' as BadgeVariant };
        }
        return { label: 'Belum Ada Kontrak', variant: 'danger' as BadgeVariant };
    })();
    const renderContractComparisonBar = (selectId: string) => (
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-[20px] border border-line bg-white px-5 py-3.5">
            <div className="flex flex-wrap items-center gap-2.5">
                <span className="text-xs font-bold text-ink">Pembanding Harga Kontrak</span>
                {comparisonBadge && <Badge variant={comparisonBadge.variant}>{comparisonBadge.label}</Badge>}
                {contractComparison?.starts_on && contractComparison?.ends_on ? (
                    <span className="text-xs text-muted tabular-nums">
                        {`Periode ${formatCompactDate(contractComparison.starts_on)} s.d. ${formatCompactDate(contractComparison.ends_on)}`}
                    </span>
                ) : (
                    <span className="text-xs text-muted">
                        Belum ada periode harga kontrak terbit untuk pembanding ini.
                    </span>
                )}
            </div>
            <div className="flex items-center gap-2">
                <label htmlFor={selectId} className="text-xs font-semibold text-muted">
                    Pilih RS Pembanding
                </label>
                <select
                    id={selectId}
                    value={comparisonCustomerId}
                    onChange={(e) => applyDashboardFilters(period, e.target.value)}
                    className="h-9 rounded-full border border-line bg-white px-3.5 py-1 text-xs font-medium text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">Harga Umum (Global)</option>
                    {comparisonCustomers.map((rs) => (
                        <option key={rs.id} value={String(rs.id)}>
                            {rs.name}
                        </option>
                    ))}
                </select>
            </div>
        </div>
    );
    const [activeSection, setActiveSection] = useState<DashboardSection>('overview');
    const [selectedHospital, setSelectedHospital] = useState<OwnerReportHospitalRow | null>(null);
    const tabRefs = useRef<Partial<Record<DashboardSection, HTMLButtonElement | null>>>({});
    const [selectedCommodityId, setSelectedCommodityId] = useState<number>(
        marketTrendAnalytics[0]?.ingredient_id ?? 0,
    );
    const [topItemMetric, setTopItemMetric] = useState<TopItemMetric>('revenue');
    const [discrepancyFilter, setDiscrepancyFilter] = useState<'all' | 'short_return' | 'over'>('all');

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

    // BI Chart #1: Line Chart Time-Series Tren Harga Beli (Nota Pembelian) vs Harga Kontrak
    const trendLineConfig = useMemo<ChartConfiguration<'line'>>(() => {
        const points = activeTrend?.points ?? [];
        const isRisingDanger = (activeTrend?.buy_change_pct ?? 0) > 0;
        const buyDatasetLabel = 'Harga Beli Nota Penerimaan';

        return {
            type: 'line',
            data: {
                labels: points.map((p) => p.label),
                datasets: [
                    {
                        label: 'Harga Kontrak RS (Terkunci)',
                        data: points.map((p) => p.contract_price),
                        borderColor: '#3E68A8',
                        backgroundColor: 'rgba(62, 104, 168, 0.06)',
                        borderWidth: 2,
                        borderDash: [4, 4],
                        pointRadius: 3.5,
                        pointBackgroundColor: '#3E68A8',
                        tension: 0,
                        fill: false,
                    },
                    {
                        label: buyDatasetLabel,
                        data: points.map((p) => p.buy_price),
                        borderColor: isRisingDanger ? '#A64446' : '#276C55',
                        backgroundColor: isRisingDanger ? 'rgba(166, 68, 70, 0.08)' : 'rgba(39, 108, 85, 0.08)',
                        borderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#FFFFFF',
                        pointBorderColor: isRisingDanger ? '#A64446' : '#276C55',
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
                plugins: {
                    legend: {
                        position: 'bottom',
                        align: 'start',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'line',
                            boxWidth: 22,
                            padding: 16,
                            color: '#526074',
                        },
                    },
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
                        backgroundColor: '#3E68A8',
                        borderRadius: 6,
                    },
                    {
                        label: 'Estimasi HPP',
                        data: revenueByHospital.map((rs) => rs.is_cost_complete === false ? null : rs.cogs),
                        backgroundColor: '#9AA8BC',
                        borderRadius: 6,
                    },
                    {
                        label: 'Estimasi Laba Kotor',
                        data: revenueByHospital.map((rs) => rs.is_cost_complete === false ? null : rs.margin),
                        backgroundColor: '#276C55',
                        borderRadius: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        align: 'start',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            boxHeight: 8,
                            padding: 16,
                            color: '#526074',
                        },
                    },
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
    const alertMeta = activeTrend ? ALERT_META[activeTrend.margin_alert] : null;

    return (
        <ErpLayout title="Beranda Margin & Analitik PT MAS">
            <PageHeader
                eyebrow={`Analitik & Audit Pemilik · Periode ${formatPeriodMonth(period)}`}
                title="Beranda Margin & Analitik PT MAS"
                subtitle="Pantau omzet, estimasi laba operasional, risiko harga beli, dan akurasi kirim."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink href="/gudang/dashboard" routeName="gudang.dashboard" className="rounded-lg border border-line bg-white px-3 py-2 font-semibold text-primary hover:bg-blue-50">
                            Dashboard Gudang
                        </AppLink>
                        <search aria-label="Periode laporan">
                            <form
                                action="/admin/margin"
                                method="get"
                                aria-labelledby="period-label"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    const nextPeriod = String(new FormData(event.currentTarget).get('period'));
                                    applyDashboardFilters(nextPeriod, comparisonCustomerId);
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
                                    className="[&_select]:h-9 [&_select]:rounded-[20px] [&_select]:py-1 [&_select]:text-xs [&_select]:leading-tight"
                                />
                                <Button type="submit" className="h-9 rounded-[20px] px-5">Terapkan</Button>
                            </form>
                        </search>
                    </div>
                }
            />

            <div className="mb-4">
                <ErrorSummary errors={{ ...errors, ...priceForm.errors, ...expenseForm.errors }} />
            </div>

            {(() => {
                const poBaruCount = adminFlowCounts?.po_masuk ?? summary.pending_intakes;
                const pesananPeriksaCount = adminFlowCounts?.timbang ?? summary.pipeline_order_count ?? 0;
                const hospitalRows = ownerReport?.by_hospital ?? [];
                const hospitalCount = hospitalRows.length || revenueByHospital.length;
                const periodLabel = formatPeriodMonth(period);
                const selectedAllocations = selectedHospital && ownerReport
                    ? getHospitalAllocations(selectedHospital, ownerReport.by_item)
                    : [];
                const selectedHospitalCorrection = selectedHospital
                    ? formatInvoiceAdjustment(selectedHospital.invoice_adjustment)
                    : null;

                return (
                    <>
                        {/* 1. PO Baru dan Pesanan yang Perlu Diperiksa (Paling Menonjol) */}
                        <section
                            aria-label="PO baru dan pesanan perlu diperiksa"
                            className="mb-5 rounded-[20px] border-2 border-primary/25 bg-gradient-to-br from-[#F4F8FF] to-white p-5 shadow-sm"
                        >
                            <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                                <div className="space-y-2">
                                    <div className="inline-flex items-center gap-2 rounded-full bg-primary/10 px-3 py-1 text-xs font-bold text-primary">
                                        <Icon name="inbox" className="h-3.5 w-3.5" />
                                        <span>Prioritas Hari Ini</span>
                                    </div>
                                    <h2 className="text-lg font-bold text-ink">
                                        PO Baru &amp; Pesanan Perlu Diperiksa
                                    </h2>
                                    <div className="flex flex-wrap items-center gap-4 text-sm">
                                        <div className="flex items-baseline gap-1.5">
                                            <span className="text-2xl font-bold text-amber-600 tabular-nums">{poBaruCount}</span>
                                            <span className="font-medium text-ink">PO baru perlu ditinjau</span>
                                        </div>
                                        <span className="text-line">|</span>
                                        <div className="flex items-baseline gap-1.5">
                                            <span className="text-2xl font-bold text-primary tabular-nums">{pesananPeriksaCount}</span>
                                            <span className="font-medium text-ink">pesanan perlu diperiksa &amp; ditimbang</span>
                                        </div>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center gap-2.5">
                                    <Button href="/order-intakes" routeName="order-intakes.index">
                                        <Icon name="inbox" className="h-4 w-4" />
                                        <span>{`Daftar PO Masuk (${poBaruCount})`}</span>
                                    </Button>
                                    <Button variant="outline" href="/supply-orders?tab=timbang" routeName="supply-orders.index">
                                        <Icon name="package" className="h-4 w-4" />
                                        <span>{`Daftar Pesanan (${pesananPeriksaCount})`}</span>
                                    </Button>
                                    <Button variant="outline" href="/supply-orders?tab=nota" routeName="supply-orders.index">
                                        <Icon name="file" className="h-4 w-4" />
                                        <span>Daftar Nota</span>
                                    </Button>
                                </div>
                            </div>
                        </section>

                        {/* 2. Ringkasan: Jumlah RS dan Total Omzet */}
                        <section
                            aria-label="Ringkasan rumah sakit dan total omzet"
                            className="mb-5 grid gap-4 sm:grid-cols-2"
                        >
                            <div className="rounded-[20px] border border-line bg-white p-5">
                                <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                                    {`Jumlah Rumah Sakit · ${periodLabel}`}
                                </p>
                                <p className="mt-1.5 text-2xl font-bold text-ink tabular-nums">
                                    {`${hospitalCount} RS`}
                                </p>
                                <p className="mt-1 text-xs text-muted">
                                    Rumah sakit dengan nota terkirim pada periode ini
                                </p>
                            </div>
                            <div className="rounded-[20px] border border-line bg-white p-5">
                                <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                                    {`Total Omzet · ${periodLabel}`}
                                </p>
                                <p className="mt-1.5 text-2xl font-bold text-[#3E68A8] tabular-nums">
                                    {formatRupiah(summary.total_revenue)}
                                </p>
                                <p className="mt-1 text-xs text-muted">
                                    {`${summary.order_count} nota terkirim${correction ? ` · Koreksi ${correction}` : ''}`}
                                </p>
                            </div>
                        </section>

                        {/* 3. Omzet, Estimasi HPP, dan Estimasi Laba Kotor dalam Kartu Terpisah */}
                        <section
                            aria-label="Omzet, estimasi HPP, dan estimasi laba kotor"
                            className="mb-3 grid gap-4 sm:grid-cols-3"
                        >
                            <div className="rounded-[20px] border border-line bg-white p-5">
                                <div className="flex items-center justify-between gap-2">
                                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Omzet</p>
                                    <span className="rounded-full bg-[#F5F7FA] px-2.5 py-0.5 text-[11px] font-medium text-muted">
                                        {periodLabel}
                                    </span>
                                </div>
                                <p className="mt-2 text-xl font-bold text-[#3E68A8] tabular-nums">
                                    {formatRupiah(summary.total_revenue)}
                                </p>
                                <p className="mt-1 text-xs text-muted tabular-nums">
                                    {correction
                                        ? `${summary.order_count} nota terkirim · Bruto ${formatRupiah(summary.gross_revenue ?? summary.total_revenue - (summary.invoice_adjustment ?? 0))} · Koreksi ${correction}`
                                        : `${summary.order_count} nota terkirim`}
                                </p>
                            </div>

                            <div className="rounded-[20px] border border-line bg-white p-5">
                                <div className="flex items-center justify-between gap-2">
                                    <p className="text-xs font-semibold uppercase tracking-wider text-muted" title="HPP: Harga Pokok Penjualan">
                                        Estimasi HPP
                                    </p>
                                    <span className="rounded-full bg-[#F5F7FA] px-2.5 py-0.5 text-[11px] font-medium text-muted">
                                        {periodLabel}
                                    </span>
                                </div>
                                <p className="mt-2 text-xl font-bold text-ink tabular-nums">
                                    {complete && summary.total_cogs !== null ? formatRupiah(summary.total_cogs) : 'Belum lengkap'}
                                </p>
                                <p className="mt-1 text-xs text-muted">
                                    Estimasi biaya pokok berdasarkan penerimaan terverifikasi
                                </p>
                            </div>

                            <div className="rounded-[20px] border border-line bg-white p-5">
                                <div className="flex items-center justify-between gap-2">
                                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                                        Estimasi Laba Kotor
                                    </p>
                                    <span className="rounded-full bg-[#F5F7FA] px-2.5 py-0.5 text-[11px] font-medium text-muted">
                                        {periodLabel}
                                    </span>
                                </div>
                                <p className={`mt-2 text-xl font-bold tabular-nums ${summary.gross_profit !== null && summary.gross_profit < 0 ? 'text-[#A64446]' : 'text-[#276C55]'}`}>
                                    {complete && summary.gross_profit !== null ? formatRupiah(summary.gross_profit) : 'Belum lengkap'}
                                </p>
                                <p className="mt-1 text-xs text-muted tabular-nums">
                                    {`Margin kotor: ${!complete ? 'Belum lengkap' : summary.gross_margin_pct !== null ? formatPercent(summary.gross_margin_pct) : 'Tidak tersedia'} · Est. Laba Op: ${complete && operatingProfit !== null ? formatRupiah(operatingProfit) : 'Belum lengkap'}${complete && operatingMargin !== null ? ` (${formatPercent(operatingMargin)})` : ''}`}
                                </p>
                            </div>
                        </section>
                        <p className="mb-6 text-xs font-medium text-muted">{TAX_STATUS_NOTICE}</p>

                        {/* 4. Omzet per RS (Klik untuk Lihat PO, Penjualan, Nota, dan Pembelian Sumbernya) */}
                        <section
                            aria-label="Omzet per Rumah Sakit"
                            className="mb-6 rounded-[20px] border border-line bg-white p-5"
                        >
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 className="text-base font-bold text-ink">
                                        {`Omzet per RS · ${periodLabel}`}
                                    </h2>
                                    <p className="text-xs text-muted">
                                        Klik nama rumah sakit untuk melihat rincian PO, penjualan barang, nota, dan pembelian sumbernya.
                                    </p>
                                </div>
                                <span className="text-xs font-semibold text-muted tabular-nums">
                                    {`${hospitalCount} RS`}
                                </span>
                            </div>

                            {hospitalRows.length === 0 ? (
                                <p className="rounded-xl border border-dashed border-line p-6 text-center text-xs text-muted">
                                    {`Belum ada pengiriman rumah sakit pada periode ${periodLabel}.`}
                                </p>
                            ) : (
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                    {hospitalRows.map((rs) => (
                                        <button
                                            key={rs.customer_id}
                                            type="button"
                                            onClick={() => setSelectedHospital(rs)}
                                            className="flex flex-col justify-between rounded-2xl border border-line bg-[#F8FAFC] p-4 text-left transition-colors hover:border-primary/40 hover:bg-[#F0F4F9] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                        >
                                            <div className="flex w-full items-start justify-between gap-2">
                                                <div className="min-w-0">
                                                    <p className="truncate text-sm font-bold text-ink">{rs.customer_name}</p>
                                                    <p className="mt-0.5 text-xs text-muted">
                                                        {`${rs.city || '-'} · ${rs.orders_count} pengiriman`}
                                                    </p>
                                                </div>
                                                <HospitalMarginBadge complete={rs.is_cost_complete} pct={rs.estimated_gross_margin_pct} />
                                            </div>

                                            <div className="mt-3 flex w-full items-baseline justify-between gap-2 border-t border-line pt-2.5 text-xs tabular-nums">
                                                <div className="min-w-0">
                                                    <span className="block text-[11px] text-muted">
                                                        {formatInvoiceAdjustment(rs.invoice_adjustment) ? 'Omzet Terkoreksi' : 'Omzet'}
                                                    </span>
                                                    <span className="text-sm font-bold text-[#3E68A8]">{formatRupiah(rs.revenue)}</span>
                                                    {formatInvoiceAdjustment(rs.invoice_adjustment) && (
                                                        <span className="block text-[11px] text-muted">
                                                            {`Bruto ${formatRupiah(rs.gross_revenue ?? rs.revenue - (rs.invoice_adjustment ?? 0))} · Koreksi ${formatInvoiceAdjustment(rs.invoice_adjustment)}`}
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="shrink-0 text-right">
                                                    <span className="block text-[11px] text-muted">Est. Laba Kotor</span>
                                                    <span className="font-semibold text-ink">
                                                        {!rs.is_cost_complete
                                                            ? 'Belum lengkap'
                                                            : rs.estimated_gross_profit === null
                                                              ? 'Tidak tersedia'
                                                              : formatRupiah(rs.estimated_gross_profit)}
                                                    </span>
                                                </div>
                                            </div>
                                        </button>
                                    ))}
                                </div>
                            )}
                        </section>

                        <Dialog open={selectedHospital !== null} onOpenChange={(open) => { if (!open) setSelectedHospital(null); }}>
                            <DialogContent className="max-h-[90vh] max-w-6xl overflow-y-auto text-left">
                                {selectedHospital && (
                                    <>
                                        <div className="flex items-start justify-between gap-3">
                                            <DialogTitle>{selectedHospital.customer_name}</DialogTitle>
                                            <DialogClose asChild>
                                                <Button type="button" size="sm" variant="outline">Tutup</Button>
                                            </DialogClose>
                                        </div>
                                        <DialogDescription>
                                            {`${selectedHospital.orders_count} pengiriman pada ${periodLabel} dengan `}
                                            {selectedHospitalCorrection
                                                ? `omzet terkoreksi ${formatRupiah(selectedHospital.revenue)} (bruto ${formatRupiah(selectedHospital.gross_revenue ?? selectedHospital.revenue - (selectedHospital.invoice_adjustment ?? 0))}, koreksi ${selectedHospitalCorrection}).`
                                                : `omzet ${formatRupiah(selectedHospital.revenue)}.`}
                                            {!selectedHospital.is_cost_complete && ` Biaya belum lengkap untuk ${selectedHospital.incomplete_lines_count} baris.`}
                                            {` ${TAX_STATUS_NOTICE}`}
                                        </DialogDescription>
                                        <ReportDetails row={selectedHospital} hospitalAllocations={selectedAllocations} />
                                    </>
                                )}
                            </DialogContent>
                        </Dialog>
                    </>
                );
            })()}

            {/* Baris KPI Mitra RS */}
            <div className="mb-6 grid gap-4 sm:grid-cols-2">
                <div className="flex items-center justify-between rounded-[20px] border border-line bg-white px-5 py-4">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">RS Aktif</p>
                        <p className="mt-1 text-xl font-bold text-ink tabular-nums">{summary.active_customers_count ?? 0}</p>
                    </div>
                    <p className="text-xs text-muted">Total rumah sakit mitra berstatus aktif</p>
                </div>
                <div className="flex items-center justify-between rounded-[20px] border border-line bg-white px-5 py-4">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">RS Bertransaksi</p>
                        <p className="mt-1 text-xl font-bold text-primary tabular-nums">{summary.transacting_customers_count ?? 0}</p>
                    </div>
                    <p className="text-xs text-muted">{`RS dengan pengiriman selesai periode ${formatPeriodMonth(period)}`}</p>
                </div>
            </div>

            {/* Antrean PO Perlu Ditinjau */}
            <section className="mb-6 overflow-hidden rounded-[20px] border border-line bg-white">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3.5">
                    <div>
                        <h2 id="review-queue-heading" className="text-sm font-bold text-ink">
                            {`Antrean PO Perlu Ditinjau (${summary.pending_intakes})`}
                        </h2>
                        <p className="text-xs text-muted">
                            Menampilkan hingga 10 PO prioritas (terlewat, jadwal hari ini, PO baru hari ini, lalu jadwal terdekat).
                        </p>
                    </div>
                    <Button variant="outline" size="sm" href="/order-intakes?status=needs_review" routeName="order-intakes.index">
                        <span>Lihat Semua Antrean</span>
                    </Button>
                </div>
                <div
                    role="region"
                    aria-labelledby="review-queue-heading"
                    tabIndex={0}
                    className="overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                >
                    <table className="w-full min-w-[680px] text-left text-xs">
                        <thead className="border-b border-line bg-[#F8FAFC] font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th scope="col" className="px-4 py-2.5">RS</th>
                                <th scope="col" className="px-4 py-2.5">Nomor PO</th>
                                <th scope="col" className="px-4 py-2.5">Peruntukan</th>
                                <th scope="col" className="px-4 py-2.5">Jadwal Kirim</th>
                                <th scope="col" className="px-4 py-2.5 text-right">Aksi Tinjau</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {reviewQueue.length === 0 ? (
                                <tr>
                                    <td colSpan={5} className="px-4 py-6 text-center text-muted">
                                        Tidak ada PO yang menunggu ditinjau saat ini.
                                    </td>
                                </tr>
                            ) : (
                                reviewQueue.map((item) => {
                                    const isOverdue = Boolean(item.delivery_date && today && item.delivery_date < today);
                                    const isToday = Boolean(item.delivery_date && today && item.delivery_date === today);
                                    return (
                                        <tr key={item.id} className="hover:bg-[#F8FAFC]">
                                            <td className="px-4 py-2.5 font-semibold text-ink">{item.customer_name}</td>
                                            <td className="px-4 py-2.5">
                                                <div className="flex flex-wrap items-center gap-1.5 font-mono text-ink">
                                                    <span>{item.po_number}</span>
                                                    {item.is_new && <Badge variant="info">Baru Hari Ini</Badge>}
                                                </div>
                                                {item.external_po_number && item.external_po_number !== item.po_number && (
                                                    <p className="text-[11px] text-muted">{`Ref: ${item.external_po_number}`}</p>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5">
                                                {item.nota_category ? (
                                                    <Badge variant="neutral">{item.nota_category}</Badge>
                                                ) : (
                                                    <span className="text-muted">Umum</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5 whitespace-nowrap tabular-nums">
                                                {item.delivery_date ? (
                                                    <span className="inline-flex items-center gap-1.5">
                                                        <span>{formatCompactDate(item.delivery_date)}</span>
                                                        {isOverdue && <Badge variant="danger">Terlewat</Badge>}
                                                        {isToday && <Badge variant="warning">Hari Ini</Badge>}
                                                    </span>
                                                ) : (
                                                    <span className="text-muted">Belum dijadwalkan</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5 text-right">
                                                <AppLink
                                                    href={item.review_url}
                                                    routeName="order-intakes.review"
                                                    className="inline-flex min-h-8 items-center rounded-lg border border-line bg-white px-3 py-1 font-semibold text-primary hover:bg-blue-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                                >
                                                    Tinjau PO
                                                </AppLink>
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>
            </section>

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
            {renderContractComparisonBar('comparison-rs-overview')}
            {/* Baris 2: BI #1 — Tren Kenaikan Harga Beli vs Harga Jual */}
            <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="flex flex-col justify-between rounded-[20px] border border-line bg-white p-5 lg:col-span-7">
                    <div className="mb-4 flex items-start justify-between gap-3">
                        <div className="min-w-0 flex-1">
                            <h2 className="text-sm font-bold text-ink">Tren Harga Beli vs Kontrak</h2>
                            <p className="mt-0.5 text-xs text-muted">
                                {`Harga beli dari nota terverifikasi hingga ${formatPeriodMonth(period)}.`}
                                {activeTrend?.latest_price_date && (
                                    <span>
                                        {` · Tercatat ${formatCompactDate(activeTrend.latest_price_date)}`}
                                        {activeTrend.is_carry_over ? ` (harga terakhir sebelum ${formatPeriodMonth(period)})` : ''}
                                    </span>
                                )}
                                {activeTrend?.margin_alert === 'ambiguous_price' && ' · Beberapa harga pada hari yang sama'}
                            </p>
                        </div>
                        <div className="flex shrink-0 flex-col items-end gap-2">
                            <div className="flex items-center gap-3">
                                {activeTrend && (
                                    <div className="text-right">
                                        <p className="text-[10px] font-semibold uppercase tracking-wider text-muted">Sisa Selisih Margin</p>
                                        <p className={`text-xs font-bold tabular-nums ${alertMeta ? SPREAD_COLORS[alertMeta.variant] : 'text-muted'}`}>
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
                                        className="rounded-full border border-line bg-white px-3.5 py-1.5 text-xs font-medium text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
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
                                <div className="flex flex-wrap items-center justify-end gap-1.5">
                                    {alertMeta && <Badge variant={alertMeta.variant}>{alertMeta.label}</Badge>}
                                    {activeTrend?.price_source_label && (
                                        <Badge variant={activeTrend.price_source === 'purchase_receipt' ? 'info' : 'warning'}>
                                            {activeTrend.price_source_label}
                                        </Badge>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>

                    {!activeTrend || activeTrend.points.length === 0 ? (
                        <div className="flex h-[235px] items-center justify-center rounded-lg border border-dashed border-line px-4 text-center text-xs text-muted">
                            {`Belum ada data pembelian terverifikasi hingga ${formatPeriodMonth(period)}.`}
                        </div>
                    ) : (
                        <div className="h-[270px] flex-1">
                            <ChartCanvas
                                config={trendLineConfig}
                                ariaLabel={`Grafik tren ${activeTrend.price_source_label ?? 'harga beli'} dibanding harga kontrak untuk ${activeTrend.name}`}
                            />
                        </div>
                    )}
                </div>

                <div className="rounded-[20px] border border-line bg-white p-5 lg:col-span-5">
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <div>
                            <h2 className="text-sm font-bold text-ink">Harga Jual vs Beli</h2>
                            <p className="text-xs text-muted">
                                {`Harga terakhir hingga ${formatPeriodMonth(period)} dari nota terverifikasi.`}
                            </p>
                        </div>
                    </div>
                    {priceComparisonChart.labels.length === 0 ||
                    (priceComparisonChart.buyPrices.every((p) => p === null) &&
                        priceComparisonChart.sellPrices.every((p) => p === null)) ? (
                        <div className="flex h-[310px] items-center justify-center rounded-lg border border-dashed border-line px-4 text-center text-xs text-muted">
                            {`Belum ada data pembelian terverifikasi hingga ${formatPeriodMonth(period)}.`}
                        </div>
                    ) : (() => {
                        const maxPrice = Math.max(
                            1,
                            ...priceComparisonChart.sellPrices.map((v) => v ?? 0),
                            ...priceComparisonChart.buyPrices.map((v) => v ?? 0),
                        );

                        return (
                            <div className="flex flex-col justify-between gap-4">
                                <div className="space-y-3.5">
                                    {priceComparisonChart.labels.slice(0, 6).map((label, idx) => {
                                        const sell = priceComparisonChart.sellPrices[idx];
                                        const buy = priceComparisonChart.buyPrices[idx];
                                        const sellWidth = sell !== null && sell > 0 ? Math.max(4, Math.round((sell / maxPrice) * 100)) : 0;
                                        const buyWidth = buy !== null && buy > 0 ? Math.max(4, Math.round((buy / maxPrice) * 100)) : 0;
                                        const sellText = sell === null ? 'Belum tersedia' : formatCompactRp(sell);
                                        const buyText = buy === null ? 'Belum ada data' : formatCompactRp(buy);

                                        return (
                                            <div
                                                key={label}
                                                title={`${label} — Kontrak: ${sell === null ? 'Belum tersedia' : formatRupiah(sell)} | Beli Nota: ${buy === null ? 'Belum ada data' : formatRupiah(buy)}`}
                                                className="group space-y-1.5 rounded-lg p-1 transition-colors hover:bg-[#F5F7FA]"
                                            >
                                                <div className="flex items-center justify-between gap-2 text-xs">
                                                    <span className="truncate font-medium text-ink">{label}</span>
                                                    <span className="shrink-0 text-muted tabular-nums">
                                                        {`${sellText} vs ${buyText}`}
                                                    </span>
                                                </div>
                                                <div className="space-y-1">
                                                    {sell !== null && (
                                                        <div className="h-2 w-full overflow-hidden rounded-full bg-transparent">
                                                            <div
                                                                className="h-full rounded-full bg-[#3E68A8] transition-all"
                                                                style={{ width: `${sellWidth}%` }}
                                                            />
                                                        </div>
                                                    )}
                                                    {buy !== null && (
                                                        <div className="h-2 w-full overflow-hidden rounded-full bg-transparent">
                                                            <div
                                                                className="h-full rounded-full bg-[#E4EDF9] transition-all"
                                                                style={{ width: `${buyWidth}%` }}
                                                            />
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>

                                <div className="flex items-center justify-start gap-5 border-t border-line pt-3 text-xs text-muted">
                                    <span className="inline-flex items-center gap-2">
                                        <span className="h-2.5 w-2.5 rounded-full bg-[#3E68A8]" />
                                        Harga Kontrak RS
                                    </span>
                                    <span className="inline-flex items-center gap-2">
                                        <span className="h-2.5 w-2.5 rounded-full bg-[#E4EDF9]" />
                                        Harga Beli Nota
                                    </span>
                                </div>
                            </div>
                        );
                    })()}
                </div>
            </div>

            {/* Baris 3: BI #2 — Perbandingan Margin per Rumah Sakit */}
            <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="flex flex-col justify-between rounded-[20px] border border-line bg-white p-5 lg:col-span-7">
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <div>
                            <h2 className="text-sm font-bold text-ink">Omzet, HPP &amp; Laba Kotor per RS</h2>
                            <p className="text-xs text-muted">
                                Performa penjualan dan estimasi laba kotor (Rp) tiap rumah sakit periode {formatPeriodMonth(period)}.
                            </p>
                        </div>
                    </div>
                    {revenueByHospital.length === 0 ? (
                        <div className="flex h-[260px] items-center justify-center rounded-lg border border-dashed border-line text-xs text-muted">
                            Belum ada transaksi pengiriman rumah sakit pada periode {formatPeriodMonth(period)}.
                        </div>
                    ) : (
                        <div className="h-[310px] flex-1">
                            <ChartCanvas
                                config={hospitalMarginBarConfig}
                                ariaLabel="Grafik batang perbandingan omzet, HPP, dan estimasi laba kotor per rumah sakit"
                            />
                        </div>
                    )}
                </div>

                <div className="rounded-[20px] border border-line bg-white p-5 lg:col-span-5">
                    <h2 className="mb-4 text-sm font-bold text-ink">Kontribusi Laba Kotor &amp; Margin per RS</h2>
                    <div className="max-h-[300px] space-y-3 overflow-y-auto pr-1">
                        {revenueByHospital.length === 0 ? (
                            <p className="py-10 text-center text-xs text-muted">Belum ada transaksi pada periode {formatPeriodMonth(period)}.</p>
                        ) : (
                            revenueByHospital.map((rs) => {
                                const hasCompleteCost = rs.is_cost_complete !== false;
                                const barWidth = Math.max(4, Math.min(100, (rs.margin_pct ?? 0) * 2.5));
                                const rsCorrection = formatInvoiceAdjustment(rs.invoice_adjustment);
                                return (
                                    <div key={rs.customer_id} className="rounded-[20px] bg-[#F5F7FA] p-3.5">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <p className="text-xs font-bold text-ink">{rs.customer_name}</p>
                                                <p className="mt-0.5 text-[11px] text-muted">
                                                    {rs.city} · {rs.orders_count} pengiriman
                                                </p>
                                            </div>
                                            <HospitalMarginBadge complete={hasCompleteCost} pct={rs.margin_pct} />
                                        </div>
                                        {hasCompleteCost && (rs.margin_pct ?? 0) > 0 && (
                                            <div className="mt-2.5 h-1.5 w-full overflow-hidden rounded-full bg-[#E1E7F0]">
                                                <div
                                                    className="h-full rounded-full bg-[#276C55] transition-all"
                                                    style={{ width: `${barWidth}%` }}
                                                />
                                            </div>
                                        )}
                                        <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs tabular-nums">
                                            <span className="text-muted">Omzet: {formatRupiah(rs.revenue)}</span>
                                            <span className="font-semibold text-ink">Est. Laba Kotor: {!hasCompleteCost ? 'Belum lengkap' : rs.margin === null ? 'Tidak tersedia' : formatRupiah(rs.margin)}</span>
                                        </div>
                                        {rsCorrection && (
                                            <p className="mt-1 text-[11px] text-muted tabular-nums">
                                                {`Bruto ${formatRupiah(rs.gross_revenue ?? rs.revenue - (rs.invoice_adjustment ?? 0))} · Koreksi ${rsCorrection}`}
                                            </p>
                                        )}
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>
            </div>

            {/* Baris 4: BI #3 (Top Item) & BI #4 (Rasio Retur & Akurasi Kirim) */}
            <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="flex flex-col justify-between rounded-[20px] border border-line bg-white p-5 lg:col-span-7">
                    <div className="mb-3 flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0">
                            <h2 id="top-items-title" className="text-sm font-bold text-ink">Komoditas Terlaris &amp; Laba Kotor</h2>
                            <p className="text-xs text-muted">
                                Peringkat bahan makanan berdasarkan omzet kontrak, estimasi laba kotor (Rp, metode pilot), atau volume kirim.
                            </p>
                        </div>
                        <div className="inline-flex shrink-0 rounded-full border border-line bg-[#F0F4F9] p-1 text-xs">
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
                                    onClick={() => setTopItemMetric(key)}
                                    className={`min-h-8 focus-visible:ring-2 focus-visible:ring-primary rounded-full px-3 py-1 font-semibold transition ${
                                        topItemMetric === key
                                            ? 'bg-[#3E68A8] text-white shadow-sm'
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
                            {(() => {
                                const items = sortedTopItems.slice(0, 8);
                                const getVal = (item: (typeof items)[number]) =>
                                    topItemMetric === 'margin'
                                        ? item.total_margin ?? 0
                                        : topItemMetric === 'qty'
                                          ? item.total_qty
                                          : item.total_revenue;
                                const maxVal = Math.max(1, ...items.map(getVal));

                                return (
                                    <div className="flex flex-col gap-3 py-1">
                                        {items.map((item) => {
                                            const val = getVal(item);
                                            const widthPct = val > 0 ? Math.max(4, Math.round((val / maxVal) * 100)) : 0;
                                            const formattedVal =
                                                topItemMetric === 'qty'
                                                    ? `${formatDecimal(val, 1)} ${item.unit}`
                                                    : formatCompactRp(val);

                                            return (
                                                <div
                                                    key={`${item.name}-${item.unit}`}
                                                    title={`${item.name} (${item.unit}): ${formattedVal}`}
                                                    className="grid grid-cols-12 items-center gap-3 text-xs"
                                                >
                                                    <span className="col-span-5 truncate text-right text-ink">{`${item.name} (${item.unit})`}</span>
                                                    <div className="col-span-5 h-2.5 overflow-hidden rounded-full bg-[#F0F4F9]">
                                                        <div
                                                            className="h-full rounded-full bg-[#3E68A8] transition-all"
                                                            style={{ width: `${widthPct}%` }}
                                                        />
                                                    </div>
                                                    <span className="col-span-2 text-right font-medium text-muted tabular-nums">
                                                        {formattedVal}
                                                    </span>
                                                </div>
                                            );
                                        })}
                                    </div>
                                );
                            })()}
                            <details className="mt-4 border-t border-line pt-3">
                                <summary className="cursor-pointer select-none text-xs font-semibold text-[#3E68A8] hover:underline">
                                    Lihat rincian tabel barang teratas
                                </summary>
                                <div role="region" tabIndex={0} aria-labelledby="top-items-title" className="mt-3 max-h-96 overflow-x-auto rounded-[16px] border border-line bg-white">
                                    <table className="w-full text-left text-xs">
                                        <thead className="sticky top-0 z-10 bg-[#F5F7FA] text-xs font-semibold text-muted">
                                            <tr>
                                                <th scope="col" className="px-4 py-2.5">Komoditas</th>
                                                <th scope="col" className="px-4 py-2.5 text-right">Volume</th>
                                                <th scope="col" className="px-4 py-2.5 text-right">Omzet</th>
                                                <th scope="col" className="px-4 py-2.5 text-right">Est. Laba Kotor</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-line">
                                            {sortedTopItems.slice(0, 5).map((item) => (
                                                <tr key={`${item.name}-${item.unit}`} className="hover:bg-[#F5F7FA]/60">
                                                    <td className="px-4 py-2.5 font-medium text-ink">
                                                        {item.name}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right text-muted tabular-nums">
                                                        {`${formatDecimal(item.total_qty, 0)} ${item.unit}`}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right font-medium text-ink tabular-nums">
                                                        {formatRupiah(item.total_revenue)}
                                                    </td>
                                                    <td className={`px-4 py-2.5 text-right font-semibold tabular-nums ${
                                                        item.total_margin === null
                                                            ? 'text-muted'
                                                            : item.total_margin < 0
                                                              ? 'text-[#A64446]'
                                                              : 'text-[#276C55]'
                                                    }`}>
                                                        {item.total_margin === null
                                                            ? 'Belum lengkap'
                                                            : formatRupiah(item.total_margin)}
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

                <div className="rounded-[20px] border border-line bg-white p-5 lg:col-span-5">
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <div>
                            <h2 className="text-sm font-bold text-ink">Rasio Akurasi &amp; Retur</h2>
                            <p className="text-xs text-muted">
                                Perbandingan jumlah PO dibanding aktual diterima RS.
                            </p>
                        </div>
                    </div>

                    {fulfillmentAnalytics.delivered_lines_count === 0 ? (
                        <div className="flex h-[240px] items-center justify-center rounded-lg border border-dashed border-line text-xs text-muted">
                            Belum ada nota berstatus terkirim pada periode {formatPeriodMonth(period)}.
                        </div>
                    ) : (
                        <FulfillmentRatioChart
                            exactCount={fulfillmentAnalytics.exact_count}
                            shortCount={fulfillmentAnalytics.short_return_count}
                            overCount={fulfillmentAnalytics.over_count}
                        />
                    )}

                    <details className="mt-4 border-t border-line pt-3">
                        <summary className="flex cursor-pointer select-none items-center justify-between text-xs font-semibold text-[#3E68A8] hover:underline">
                            <span>{`Catatan selisih & retur (${fulfillmentAnalytics.discrepancies.length})`}</span>
                        </summary>
                        <div className="mt-3">
                            {fulfillmentAnalytics.delivered_lines_count === 0 ? (
                                <p className="rounded-[16px] bg-[#F5F7FA] px-4 py-3 text-xs text-muted">
                                    Belum ada pengiriman terselesaikan pada periode ini sehingga belum ada catatan selisih.
                                </p>
                            ) : fulfillmentAnalytics.discrepancies.length === 0 ? (
                                <p className="rounded-[16px] bg-[#E8F6F0] px-4 py-3 text-xs text-[#1C5442]">
                                    Seluruh baris pengiriman pada periode ini diterima 100% sesuai jumlah PO.
                                </p>
                            ) : (
                                <>
                                    <div className="mb-2.5 flex justify-end">
                                        <select
                                            aria-label="Filter status selisih"
                                            value={discrepancyFilter}
                                            onChange={(e) => setDiscrepancyFilter(e.target.value as 'all' | 'short_return' | 'over')}
                                            className="h-8 rounded-full border border-line bg-white px-3 py-1 text-xs font-medium text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                        >
                                            <option value="all">Semua Status</option>
                                            <option value="short_return">Retur / Kurang</option>
                                            <option value="over">Lebih Timbang</option>
                                        </select>
                                    </div>
                                    <div className="space-y-2">
                                        {fulfillmentAnalytics.discrepancies
                                            .filter((d) => discrepancyFilter === 'all' || d.type === discrepancyFilter)
                                            .slice(0, 4)
                                            .map((d, idx) => {
                                                const isShort = d.type === 'short_return';
                                                return (
                                                    <div
                                                        key={`${d.order_id}-${d.item_name}-${idx}`}
                                                        className="flex items-center justify-between gap-3 rounded-[16px] bg-[#F5F7FA] px-4 py-3 text-xs"
                                                    >
                                                        <div className="min-w-0">
                                                            <div className="flex items-center gap-2">
                                                                <span
                                                                    className={`h-2 w-2 shrink-0 rounded-full ${
                                                                        isShort ? 'bg-[#A64446]' : 'bg-[#3E68A8]'
                                                                    }`}
                                                                />
                                                                <span className="truncate font-semibold text-ink">{d.item_name}</span>
                                                                <span className={`shrink-0 text-[11px] font-medium ${isShort ? 'text-[#A64446]' : 'text-[#3E68A8]'}`}>
                                                                    {isShort ? '· Retur / Kurang' : '· Lebih Timbang'}
                                                                </span>
                                                            </div>
                                                            <p className="mt-0.5 truncate pl-4 text-[11px] text-muted">
                                                                {`${d.customer_name} · ${d.nota_number}`}
                                                            </p>
                                                        </div>
                                                        <div className="shrink-0 text-right tabular-nums">
                                                            <div className={`font-semibold ${isShort ? 'text-[#A64446]' : 'text-[#3E68A8]'}`}>
                                                                {`${d.diff_qty > 0 ? '+' : ''}${formatDecimal(d.diff_qty, 1)} ${d.unit}`}
                                                            </div>
                                                            <div className="mt-0.5 text-[11px] text-muted">
                                                                {`${formatDecimal(d.ordered_qty, 1)} → ${formatDecimal(d.delivered_qty, 1)}`}
                                                            </div>
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                    </div>
                                </>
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
            {renderContractComparisonBar('comparison-rs-operations')}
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
                            <span>Catat Harga Pasar (Opsional)</span>
                        </span>
                        <Badge variant="warning">Terkunci dari Gudang</Badge>
                    </summary>
                    <form
                        aria-label="Catat Harga Pasar (Opsional)"
                        method="post"
                        action="/admin/market-prices"
                        onSubmit={submitMarketPrice}
                        className="space-y-3 border-t border-line p-5"
                    >
                        <p className="text-xs text-muted">
                            Catatan pasar bersifat opsional dan tersimpan di riwayat audit. Grafik harga beli menggunakan nota terverifikasi.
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

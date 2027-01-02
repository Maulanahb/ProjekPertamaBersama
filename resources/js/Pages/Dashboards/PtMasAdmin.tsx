import { router, useForm, usePage } from '@inertiajs/react';
import type { ChartConfiguration } from 'chart.js';
import { useEffect, useMemo, useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import OwnerFinancialReportPanel, { formatInvoiceAdjustment } from '@/Components/Analytics/OwnerFinancialReportPanel';
import PurchasePriceRiskPanel from '@/Components/Analytics/PurchasePriceRiskPanel';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import FulfillmentRatioChart from '@/Components/Charts/FulfillmentRatioChart';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { DateInput, MonthInput, RupiahInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatDecimal, formatPercent, formatPeriodMonth, formatRupiah } from '@/lib/units';
import type { ExpenseCategorySubtotal, OwnerFinancialReport, PurchasePriceAnalytics, TimeReconciliationSummary } from '@/types/ptmas';

interface MarketTrendPoint {
    label: string;
    date?: string;
    buy_price: number;
    contract_price: number | null;
    source?: 'purchase_receipt' | 'market_note';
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
    price_source?: 'purchase_receipt' | 'market_note' | 'none';
    price_source_label?: string;
    latest_price_date?: string | null;
    is_carry_over?: boolean;
    revenue?: number;
    points: MarketTrendPoint[];
    history_points?: MarketTrendPoint[];
}

interface TopItemRow {
    name: string;
    unit: string;
    total_qty: number;
    total_revenue: number;
    total_cost?: number | null;
    total_margin?: number | null;
    margin_pct?: number | null;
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

interface RevisionChangeSummary {
    name: string;
    unit: string;
    action: string;
    old: number;
    after: number;
    delta: number;
    difference: number;
}

interface FulfillmentRevisionEntry {
    id: number;
    order_id: number;
    order_number: string;
    nota_number: string;
    customer_name: string;
    delivery_date: string;
    version: number;
    status: 'approved' | 'pending' | 'rejected' | string;
    source: string;
    message: string;
    reason: string | null;
    changes_count: number;
    net_difference_rp: number;
    created_at: string;
    changes: RevisionChangeSummary[];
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
    revisions_count?: number;
    approved_revisions_count?: number;
    pending_revisions_count?: number;
    rejected_revisions_count?: number;
    revised_orders_count?: number;
    revised_lines_count?: number;
    revision_net_value_rp?: number;
    revision_entries?: FulfillmentRevisionEntry[];
}

interface HospitalFilterOption {
    id: number;
    name: string;
    city?: string | null;
}

interface Props {
    period: string;
    today?: string;
    selectedCustomerId?: number | null;
    customers?: HospitalFilterOption[];
    expensesByCategory?: ExpenseCategorySubtotal[];
    canViewProfit?: boolean;
    timeReconciliation?: TimeReconciliationSummary;
    ownerReport?: OwnerFinancialReport | null;
    purchasePriceAnalytics?: PurchasePriceAnalytics | null;
    summary: {
        gross_revenue?: number;
        invoice_adjustment?: number;
        total_revenue: number;
        total_cogs?: number | null;
        gross_profit?: number | null;
        gross_margin_pct?: number | null;
        total_expenses?: number;
        net_profit?: number | null;
        net_margin_pct?: number | null;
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
        cogs?: number | null;
        known_cogs?: number;
        margin?: number | null;
        margin_pct?: number | null;
    }>;
    priceComparisonChart?: {
        labels: string[];
        sellPrices: (number | null)[];
        buyPrices: (number | null)[];
        sources?: string[];
        dates?: (string | null)[];
        isCarryOver?: boolean[];
    } | null;
    marketTrendAnalytics?: MarketTrendSeries[];
    topItems: TopItemRow[];
    topItemsByMetric?: {
        revenue: TopItemRow[];
        margin?: TopItemRow[];
        qty: TopItemRow[];
    };
    fulfillmentAnalytics: FulfillmentAnalytics;
    recentPriceLogs?: Array<{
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
    expenses?: Array<{
        id: number;
        expense_date: string;
        category: string;
        description: string;
        amount: number;
        created_by_name?: string;
    }>;
    volatileOptions?: Array<{
        id: number;
        name: string;
        unit: string;
        standard_price: number;
        selling_price: number | null;
    }>;
}

const EXPENSE_LABELS: Record<string, string> = {
    salary: 'Gaji Karyawan',
    tax: 'Pajak',
    manpower: 'Tenaga Kerja / Sortir',
    shipping: 'Ongkir / Pengiriman',
    transport: 'Armada / Pendingin',
    waste: 'Susut / Bahan Rusak',
    other: 'Operasional Lainnya',
};

const EXPENSE_CATEGORY_OPTIONS: ComboboxOption[] = [
    { value: 'salary', label: 'Gaji Karyawan', keywords: 'gaji karyawan upah staf salary' },
    { value: 'tax', label: 'Pajak', keywords: 'pajak pph ppn tax' },
    { value: 'manpower', label: 'Tenaga Kerja / Sortir', keywords: 'tenaga kerja sortir packing manpower' },
    { value: 'shipping', label: 'Ongkir / Pengiriman', keywords: 'ongkir pengiriman ekspedisi shipping' },
    { value: 'transport', label: 'Armada / Pendingin', keywords: 'armada bbm solar pendingin transport' },
    { value: 'waste', label: 'Susut / Bahan Rusak', keywords: 'susut rusak busuk waste' },
    { value: 'other', label: 'Operasional Lainnya', keywords: 'lainnya listrik sewa operasional other' },
];

const REVISION_STATUS_META: Record<string, { label: string; variant: BadgeVariant }> = {
    approved: { label: 'Disetujui', variant: 'success' },
    pending: { label: 'Menunggu', variant: 'warning' },
    rejected: { label: 'Ditolak', variant: 'danger' },
};

const ALERT_META = {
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
type DashboardSection = 'overview' | 'risk' | 'finance';
type ComparisonMode = 'critical' | 'revenue' | 'latest';

const DASHBOARD_TABS: ReadonlyArray<{ id: DashboardSection; label: string }> = [
    { id: 'overview', label: 'Ringkasan & Grafik' },
    { id: 'risk', label: 'Analisis Risiko' },
    { id: 'finance', label: 'Laporan Keuangan & Biaya' },
];

const COMPARISON_MODES: ReadonlyArray<{ id: ComparisonMode; label: string; subtitle: string }> = [
    { id: 'critical', label: 'Kritis', subtitle: 'paling kritis' },
    { id: 'revenue', label: 'Omzet', subtitle: 'omzet tertinggi' },
    { id: 'latest', label: 'Terbaru', subtitle: 'harga beli terbaru' },
];

const EXPENSE_ERROR_KEYS = [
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
    selectedCustomerId = null,
    customers = [],
    canViewProfit,
    summary,
    timeReconciliation,
    ownerReport,
    purchasePriceAnalytics,
    revenueByHospital,
    priceComparisonChart,
    marketTrendAnalytics = [],
    topItems,
    topItemsByMetric,
    fulfillmentAnalytics,
    expenses = [],
}: Props) {
    const { props: pageProps, url: pageUrl } = usePage();
    const { auth, errors } = pageProps;
    const showProfit = canViewProfit ?? Boolean(auth.permissions['ptmas.margin.view']);
    const periodAction = showProfit ? '/admin/margin' : '/admin/dashboard';
    const hasExplicitPeriodQuery = useMemo(() => {
        const qIndex = pageUrl.indexOf('?');
        if (qIndex === -1) return false;
        return new URLSearchParams(pageUrl.slice(qIndex + 1)).has('period');
    }, [pageUrl]);

    const [activeSection, setActiveSection] = useState<DashboardSection>('overview');
    const tabRefs = useRef<Partial<Record<DashboardSection, HTMLButtonElement | null>>>({});
    const [draftPeriod, setDraftPeriod] = useState<string>(() => (hasExplicitPeriodQuery ? period : ''));
    const [draftCustomerId, setDraftCustomerId] = useState<string>(
        selectedCustomerId ? String(selectedCustomerId) : '',
    );
    const [selectedCommodityId, setSelectedCommodityId] = useState<number>(0);
    const [trendDateFrom, setTrendDateFrom] = useState<string>('');
    const [trendDateTo, setTrendDateTo] = useState<string>('');
    const [comparisonMode, setComparisonMode] = useState<ComparisonMode>('critical');
    const [compDateFrom, setCompDateFrom] = useState<string>('');
    const [compDateTo, setCompDateTo] = useState<string>('');
    const [topItemMetric, setTopItemMetric] = useState<TopItemMetric>('revenue');
    const [discrepancyFilter, setDiscrepancyFilter] = useState<'' | 'short_return' | 'over_weight'>('');
    const [deletingExpenseId, setDeletingExpenseId] = useState<number | null>(null);

    useEffect(() => {
        setDraftPeriod(hasExplicitPeriodQuery ? period : '');
    }, [period, hasExplicitPeriodQuery]);

    useEffect(() => {
        setDraftCustomerId(selectedCustomerId ? String(selectedCustomerId) : '');
    }, [selectedCustomerId]);

    const selectedCustomer = useMemo(
        () => customers.find((c) => c.id === selectedCustomerId) ?? null,
        [customers, selectedCustomerId],
    );

    const hospitalFilterOptions = useMemo<ComboboxOption[]>(
        () => [
            { value: '', label: 'Semua Rumah Sakit', keywords: 'semua all seluruh rumah sakit rs' },
            ...customers.map((c) => ({
                value: String(c.id),
                label: c.name,
                description: c.city ?? undefined,
                keywords: `${c.name} ${c.city ?? ''}`,
            })),
        ],
        [customers],
    );

    const commodityOptions = useMemo<ComboboxOption[]>(
        () =>
            marketTrendAnalytics.map((item) => ({
                value: String(item.ingredient_id),
                label: `${item.name} (${item.unit})`,
                keywords: `${item.name} ${item.unit}`,
            })),
        [marketTrendAnalytics],
    );

    const discrepancyFilterOptions = useMemo<ComboboxOption[]>(
        () => [
            { value: '', label: 'Semua Status', keywords: 'semua status' },
            { value: 'short_return', label: 'Retur / Kurang Kirim', keywords: 'retur kurang' },
            { value: 'over_weight', label: 'Lebih Timbang', keywords: 'lebih timbang over' },
        ],
        [],
    );

    const applyFilters = (nextPeriod: string, nextCustomerId: string) => {
        const params: Record<string, string> = {};
        if (nextPeriod) {
            params.period = nextPeriod;
        }
        if (nextCustomerId) {
            params.customer_id = nextCustomerId;
        }
        router.get(periodAction, params);
    };

    const expenseForm = useForm({
        expense_date: today ?? formatLocalCalendarDate(new Date()),
        category: '',
        description: '',
        amount: '',
    });
    const [expenseCategoryError, setExpenseCategoryError] = useState('');

    const availableTabs = useMemo(
        () =>
            showProfit
                ? DASHBOARD_TABS.filter((tab) => {
                      if (tab.id === 'finance') {
                          return Boolean(ownerReport && timeReconciliation);
                      }
                      if (tab.id === 'risk') {
                          return Boolean(purchasePriceAnalytics);
                      }
                      return true;
                  })
                : [],
        [showProfit, ownerReport, timeReconciliation, purchasePriceAnalytics],
    );
    const effectiveSection: DashboardSection = showProfit ? activeSection : 'overview';
    const effectiveTopItemMetric: TopItemMetric =
        !showProfit && topItemMetric === 'margin' ? 'revenue' : topItemMetric;

    useEffect(() => {
        if (!showProfit) {
            return;
        }
        const hasExpenseError =
            expenseForm.hasErrors ||
            EXPENSE_ERROR_KEYS.some((key) => Boolean((errors as Record<string, string | undefined>)[key]));
        if (hasExpenseError) {
            setActiveSection('finance');
        }
    }, [showProfit, errors, expenseForm.hasErrors]);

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
            selectedCommodityId > 0
                ? (marketTrendAnalytics.find((item) => item.ingredient_id === selectedCommodityId) ?? null)
                : null,
        [marketTrendAnalytics, selectedCommodityId],
    );

    const filteredTrendPoints = useMemo(() => {
        if (!activeTrend) {
            return [];
        }
        const sourcePoints =
            activeTrend.history_points && activeTrend.history_points.length > 0
                ? activeTrend.history_points
                : activeTrend.points;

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

    // BI Chart #1: Line Chart Time-Series Tren Harga Beli (Nota & Harian) vs Harga Kontrak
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
        const buyDatasetLabel = 'Harga Beli Aktual';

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
                        label: buyDatasetLabel,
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
                        ticks: { color: '#334155' },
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
                            callback: (val) => formatCompactRp(Number(val)),
                        },
                    },
                },
            },
        };
    }, [activeTrend, filteredTrendPoints]);

    // BI Chart #2: Grouped Bar Perbandingan Omzet, HPP (Modal Barang) & Laba Kotor per Rumah Sakit
    const hospitalMarginBarConfig = useMemo<ChartConfiguration<'bar'>>(
        () => ({
            type: 'bar',
            data: {
                labels: revenueByHospital.map((rs) => shortHospitalLabel(rs.customer_name, rs.city)),
                datasets: showProfit
                    ? [
                          {
                              label: 'Omzet (Harga Kontrak)',
                              data: revenueByHospital.map((rs) => rs.revenue),
                              backgroundColor: '#1D4ED8',
                              borderRadius: 6,
                          },
                          {
                              label: 'HPP (Modal Barang)',
                              data: revenueByHospital.map((rs) => (rs.is_cost_complete === false ? null : (rs.cogs ?? null))),
                              backgroundColor: '#EA580C',
                              borderRadius: 6,
                          },
                          {
                              label: 'Laba Kotor',
                              data: revenueByHospital.map((rs) => (rs.is_cost_complete === false ? null : (rs.margin ?? null))),
                              backgroundColor: '#15803D',
                              borderRadius: 6,
                          },
                      ]
                    : [
                          {
                              label: 'Omzet (Harga Kontrak)',
                              data: revenueByHospital.map((rs) => rs.revenue),
                              backgroundColor: '#1D4ED8',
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
                            boxWidth: 10,
                            boxHeight: 10,
                            padding: 16,
                            color: '#0F172A',
                            font: { weight: 'bold', size: 11 },
                        },
                    },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => `${ctx.dataset.label}: ${formatRupiah(Number(ctx.parsed.y ?? 0))}`,
                        },
                    },
                },
                scales: {
                    x: {
                        title: {
                            display: true,
                            text: 'Rumah Sakit (Klien)',
                            color: '#475569',
                            font: { size: 11, weight: 'bold' },
                        },
                        ticks: { color: '#334155' },
                    },
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Nilai Rupiah (Rp)',
                            color: '#475569',
                            font: { size: 11, weight: 'bold' },
                        },
                        ticks: {
                            color: '#334155',
                            callback: (val) => formatCompactRp(Number(val)),
                        },
                    },
                },
            },
        }),
        [revenueByHospital, showProfit],
    );

    // BI Chart #3: Gunakan estimasi per barang agar biaya parsial tidak masuk peringkat margin.
    const sortedTopItems = useMemo(() => {
        if (!showProfit) {
            const rows = topItemsByMetric?.[effectiveTopItemMetric] ?? [...topItems];
            const metric = effectiveTopItemMetric === 'qty' ? 'total_qty' : 'total_revenue';
            return [...rows].sort((a, b) => b[metric] - a[metric]).slice(0, 8);
        }

        if (!ownerReport && topItemsByMetric) {
            return topItemsByMetric[effectiveTopItemMetric] ?? topItems;
        }

        const rows = ownerReport
            ? ownerReport.by_item.map((item) => ({
                  name: item.name,
                  unit: item.unit,
                  orders_count: item.orders_count,
                  total_qty: item.qty,
                  total_revenue: item.revenue,
                  total_margin: item.is_cost_complete ? item.estimated_gross_profit : null,
                  margin_pct: item.is_cost_complete ? item.estimated_gross_margin_pct : null,
              }))
            : [...topItems];

        if (effectiveTopItemMetric === 'margin') {
            return rows
                .filter((item) => item.total_margin !== null && item.total_margin !== undefined)
                .sort((a, b) => (b.total_margin ?? 0) - (a.total_margin ?? 0))
                .slice(0, 8);
        }
        const metric = effectiveTopItemMetric === 'qty' ? 'total_qty' : 'total_revenue';
        return rows.sort((a, b) => b[metric] - a[metric]).slice(0, 8);
    }, [showProfit, ownerReport, topItems, topItemsByMetric, effectiveTopItemMetric]);

    const submitExpense = (e: FormEvent) => {
        e.preventDefault();
        if (!expenseForm.data.category) {
            setExpenseCategoryError('Pilih kategori biaya terlebih dahulu.');
            document.getElementById('admin-category')?.focus();
            return;
        }
        setExpenseCategoryError('');
        expenseForm.post('/admin/expenses', {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                expenseForm.setData((prev) => ({
                    ...prev,
                    category: '',
                    description: '',
                    amount: '',
                }));
            },
        });
    };

    const deleteExpense = (expenseId: number) => {
        setDeletingExpenseId(expenseId);
        router.delete(route('admin.expenses.destroy', expenseId), {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => setDeletingExpenseId(null),
        });
    };

    const complete = summary.is_cost_complete !== false && ownerReport?.business.is_cost_complete !== false;
    const correction = formatInvoiceAdjustment(summary.invoice_adjustment);
    const operatingProfit =
        summary.operating_profit === undefined ? (summary.net_profit ?? null) : summary.operating_profit;
    const operatingMargin =
        summary.operating_margin_pct === undefined ? (summary.net_margin_pct ?? null) : summary.operating_margin_pct;
    const alertMeta = activeTrend ? ALERT_META[activeTrend.margin_alert] : null;
    const safePriceComparisonChart = priceComparisonChart ?? { labels: [], sellPrices: [], buyPrices: [] };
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
                sourceLabel: string;
            }> = [];

            for (const series of marketTrendAnalytics) {
                const label = `${series.name} (${series.unit})`;
                const sourcePoints =
                    series.history_points && series.history_points.length > 0
                        ? series.history_points
                        : series.points;

                let sell = series.contract_price;
                let buy = series.current_buy_price;
                let date = series.latest_price_date ?? null;
                let sourceLabel = series.price_source_label ?? 'Harga Beli';
                let spreadPct = series.spread_pct;

                if (hasDateFilter) {
                    const rangedPoints = sourcePoints.filter((pt) => {
                        if (!pt.date) {
                            return false;
                        }
                        if (compDateFrom && pt.date < compDateFrom) {
                            return false;
                        }
                        if (compDateTo && pt.date > compDateTo) {
                            return false;
                        }
                        return true;
                    });
                    if (rangedPoints.length === 0) {
                        continue;
                    }
                    const latestPoint = rangedPoints[rangedPoints.length - 1];
                    buy = latestPoint.buy_price;
                    sell = latestPoint.contract_price ?? series.contract_price;
                    date = latestPoint.date ?? null;
                    sourceLabel = latestPoint.source_label ?? sourceLabel;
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
                    sourceLabel,
                });
            }

            rows.sort((a, b) => {
                if (comparisonMode === 'revenue') {
                    if (b.revenue !== a.revenue) return b.revenue - a.revenue;
                    const aHasBuy = a.buy !== null ? 0 : 1;
                    const bHasBuy = b.buy !== null ? 0 : 1;
                    if (aHasBuy !== bHasBuy) return aHasBuy - bHasBuy;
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
                const aHasBuy = a.buy !== null ? 0 : 1;
                const bHasBuy = b.buy !== null ? 0 : 1;
                if (aHasBuy !== bHasBuy) return aHasBuy - bHasBuy;
                if (b.revenue !== a.revenue) return b.revenue - a.revenue;
                return a.label.localeCompare(b.label, 'id-ID');
            });

            return rows.slice(0, 5);
        }

        return safePriceComparisonChart.labels
            .map((label, idx) => {
                const sell = safePriceComparisonChart.sellPrices[idx] ?? null;
                const buy = safePriceComparisonChart.buyPrices[idx] ?? null;
                const date = safePriceComparisonChart.dates?.[idx] ?? null;
                const sourceLabel = safePriceComparisonChart.sources?.[idx] ?? 'Harga Beli';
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
                    sourceLabel,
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
    }, [marketTrendAnalytics, safePriceComparisonChart, comparisonMode, compDateFrom, compDateTo]);

    const activeComparisonModeMeta =
        COMPARISON_MODES.find((m) => m.id === comparisonMode) ?? COMPARISON_MODES[0];
    const comparisonSubtitle =
        compDateFrom || compDateTo
            ? `Top 5 ${activeComparisonModeMeta.subtitle} · ${compDateFrom ? formatCompactDate(compDateFrom) : 'awal'} s.d. ${compDateTo ? formatCompactDate(compDateTo) : 'akhir'}`
            : `Top 5 ${activeComparisonModeMeta.subtitle} · hingga ${formatPeriodMonth(period)}`;
    const totalHospitalRevenue = revenueByHospital.reduce((sum, rs) => sum + rs.revenue, 0);
    const isHospitalFiltered = selectedCustomer !== null;
    const revisionEntries = fulfillmentAnalytics.revision_entries ?? [];
    const revisionsCount = fulfillmentAnalytics.revisions_count ?? 0;

    return (
        <ErpLayout title={showProfit ? 'Margin & Analitik' : 'Beranda Operasional PT MAS'}>
            <div className="mb-4 flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                <div className="min-w-0">
                    <div className="text-label uppercase text-primary">
                        {showProfit
                            ? `Ringkasan Keuangan · ${formatPeriodMonth(period)}${selectedCustomer ? ` · ${selectedCustomer.name}` : ''}`
                            : `Ringkasan Operasional · ${formatPeriodMonth(period)}${selectedCustomer ? ` · ${selectedCustomer.name}` : ''}`}
                    </div>
                    <h1 className="text-h1 text-ink">
                        {showProfit ? 'Margin & Analitik' : 'Beranda Operasional PT MAS'}
                    </h1>
                    <p className="mt-0.5 text-xs text-muted">
                        {showProfit
                            ? 'Omzet, modal barang (HPP), biaya operasional, laba bersih, harga beli vs kontrak, serta akurasi & revisi pesanan.'
                            : 'Omzet kontrak, performa rumah sakit, komoditas terlaris, serta akurasi & revisi pesanan.'}
                    </p>
                </div>

                <search aria-label="Filter periode dan rumah sakit" className="xl:ml-auto xl:shrink-0">
                    <form
                        action={periodAction}
                        method="get"
                        aria-labelledby="period-label"
                        onSubmit={(event) => {
                            event.preventDefault();
                            applyFilters(draftPeriod, draftCustomerId);
                        }}
                        className="flex flex-wrap items-center justify-end gap-2"
                    >
                        <span id="period-label" className="sr-only">Bulan laporan</span>
                        <MonthInput
                            key={hasExplicitPeriodQuery ? period : 'default-period'}
                            id="report-period"
                            name="period"
                            value={draftPeriod}
                            fallbackYear={period.slice(0, 4)}
                            clearable
                            onChange={(nextPeriod) => {
                                setDraftPeriod(nextPeriod);
                                if (nextPeriod || hasExplicitPeriodQuery) {
                                    applyFilters(nextPeriod, draftCustomerId);
                                }
                            }}
                            aria-labelledby="period-label"
                            className="[&>span:first-child]:w-36 [&>span:nth-child(2)]:w-28"
                        />
                        {customers.length > 0 && (
                            <div className="w-48 min-w-0 sm:w-52">
                                <Combobox
                                    id="report-customer"
                                    name="customer_id"
                                    value={draftCustomerId}
                                    options={hospitalFilterOptions}
                                    clearable
                                    onValueChange={(nextId) => {
                                        setDraftCustomerId(nextId);
                                        applyFilters(draftPeriod, nextId);
                                    }}
                                    placeholder="Cari Rumah Sakit..."
                                    emptyText="Rumah sakit tidak ditemukan."
                                    aria-label="Filter Rumah Sakit"
                                    className="h-9 rounded-[20px] py-1 text-xs leading-tight"
                                />
                            </div>
                        )}
                        <Button type="submit" className="h-9 rounded-[20px] px-4 text-xs">Terapkan</Button>
                        {(hasExplicitPeriodQuery || isHospitalFiltered) && (
                            <Button
                                type="button"
                                variant="outline"
                                className="h-9 rounded-[20px] px-3 text-xs"
                                onClick={() => {
                                    setDraftPeriod('');
                                    setDraftCustomerId('');
                                    router.get(periodAction);
                                }}
                            >
                                Reset
                            </Button>
                        )}
                    </form>
                </search>
            </div>

            <div className="mb-3">
                <ErrorSummary errors={showProfit ? { ...errors, ...expenseForm.errors } : errors} />
            </div>

            {/* Baris 1: KPI Utama */}
            {showProfit ? (
                <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-[20px] border border-line bg-white p-5">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">Omzet</p>
                        <p className="mt-1.5 text-xl font-bold text-[#1D4ED8] tabular-nums">{formatRupiah(summary.total_revenue)}</p>
                        <p className="mt-1 text-xs text-muted">
                            {`${summary.order_count} nota terkirim${correction ? ` · Koreksi ${correction}` : ''}`}
                        </p>
                        <p className="mt-0.5 text-[11px] text-muted">
                            {selectedCustomer ? `Khusus ${selectedCustomer.name}` : 'Total penjualan (Harga Kontrak RS)'}
                        </p>
                    </div>
                    <div className="rounded-[20px] border border-line bg-white p-5">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted" title="HPP: Harga Pokok Penjualan (Modal Barang)">
                            HPP (Modal Barang)
                        </p>
                        <p className="mt-1.5 text-xl font-bold text-ink tabular-nums">
                            {complete && summary.total_cogs !== null && summary.total_cogs !== undefined
                                ? formatRupiah(summary.total_cogs)
                                : 'Belum lengkap'}
                        </p>
                        <p className="mt-1 text-xs text-muted tabular-nums">
                            {`Laba Kotor: ${!complete ? 'Belum lengkap' : summary.gross_profit !== null && summary.gross_profit !== undefined ? formatRupiah(summary.gross_profit) : 'Tidak tersedia'}`}
                        </p>
                        <p className="mt-0.5 text-[11px] text-muted tabular-nums">
                            {`Margin Kotor: ${!complete ? 'Belum lengkap' : summary.gross_margin_pct !== null && summary.gross_margin_pct !== undefined ? formatPercent(summary.gross_margin_pct) : 'Tidak tersedia'}`}
                        </p>
                    </div>
                    <div className="rounded-[20px] border border-line bg-white p-5">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">Biaya Operasional</p>
                        <p className="mt-1.5 text-xl font-bold text-[#B45309] tabular-nums">{formatRupiah(summary.total_expenses ?? 0)}</p>
                        <p className="mt-1 text-xs text-muted">{`${expenses.length} pos tercatat (gaji, pajak, dll)`}</p>
                        <p className="mt-0.5 text-[11px] text-muted">
                            {isHospitalFiltered ? 'Dicatat pada skala seluruh usaha' : 'Mengurangi laba bersih usaha'}
                        </p>
                    </div>
                    <div className="rounded-[20px] border border-line bg-white p-5">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                            Margin Keuntungan
                        </p>
                        {(() => {
                            const activeMarginPct = isHospitalFiltered
                                ? (summary.gross_margin_pct ?? null)
                                : operatingMargin;
                            const activeProfitRp = isHospitalFiltered
                                ? (summary.gross_profit ?? null)
                                : operatingProfit;
                            const marginColor =
                                activeMarginPct === null
                                    ? 'text-ink'
                                    : activeMarginPct < 0
                                      ? 'text-[#DC2626]'
                                      : activeMarginPct < 15
                                        ? 'text-[#B45309]'
                                        : 'text-[#15803D]';
                            return (
                                <>
                                    <p className={`mt-1.5 text-xl font-bold tabular-nums ${marginColor}`}>
                                        {!complete
                                            ? 'Belum lengkap'
                                            : activeMarginPct !== null
                                              ? formatPercent(activeMarginPct)
                                              : 'Tidak tersedia'}
                                    </p>
                                    <p className="mt-1 text-xs font-semibold text-ink tabular-nums">
                                        {isHospitalFiltered
                                            ? `Laba Kotor RS: ${!complete ? 'Belum lengkap' : activeProfitRp !== null ? formatRupiah(activeProfitRp) : 'Tidak tersedia'}`
                                            : `Laba Bersih: ${!complete ? 'Belum lengkap' : activeProfitRp !== null ? formatRupiah(activeProfitRp) : 'Tidak tersedia'}`}
                                    </p>
                                    <p className="mt-0.5 text-[11px] text-muted">
                                        {isHospitalFiltered
                                            ? 'Laba bersih dihitung di mode Semua RS'
                                            : 'Omzet - HPP - Biaya Operasional'}
                                    </p>
                                </>
                            );
                        })()}
                    </div>
                </div>
            ) : (
                <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div className="rounded-[20px] border border-line bg-white p-5">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">Omzet Realisasi</p>
                        <p className="mt-1.5 text-xl font-bold text-[#3E68A8] tabular-nums">{formatRupiah(summary.total_revenue)}</p>
                        <p className="mt-1 text-xs text-muted">
                            {`${summary.order_count} nota terkirim${correction ? ` · Koreksi ${correction}` : ''}`}
                        </p>
                    </div>
                    <div className="rounded-[20px] border border-line bg-white p-5">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">Akurasi Kirim</p>
                        <p className="mt-1.5 text-xl font-bold text-[#276C55] tabular-nums">
                            {fulfillmentAnalytics.fulfillment_accuracy_pct === null
                                ? 'Belum tersedia'
                                : formatPercent(fulfillmentAnalytics.fulfillment_accuracy_pct)}
                        </p>
                        <p className="mt-1 text-xs text-muted">
                            {`${fulfillmentAnalytics.delivered_lines_count} baris terkirim · ${fulfillmentAnalytics.short_return_count} retur/kurang`}
                        </p>
                    </div>
                    <div className="rounded-[20px] border border-line bg-white p-5">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">Pesanan &amp; RS Aktif</p>
                        <p className="mt-1.5 text-xl font-bold text-ink tabular-nums">{`${summary.order_count} nota`}</p>
                        <p className="mt-1 text-xs text-muted">
                            {`${revenueByHospital.length} RS · ${summary.pending_intakes} pesanan menunggu · ${summary.unbilled_notas} siap tagih`}
                        </p>
                    </div>
                </div>
            )}

            {/* Navigasi 3 Kelompok Tampilan Beranda + Pintasan Cepat */}
            <div className={`mb-6 flex flex-wrap items-center gap-3 border-b border-line pb-2 ${showProfit ? 'justify-between' : 'justify-end'}`}>
                {showProfit && (
                    <div
                        role="tablist"
                        aria-label="Bagian beranda margin dan analitik"
                        className="-mb-[9px] flex flex-wrap gap-1.5"
                    >
                        {availableTabs.map((tab, index) => {
                            const selected = effectiveSection === tab.id;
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
                )}

                <div className="flex flex-wrap items-center gap-2">
                    <Button variant="outline" size="sm" href="/admin/price-periods">Periode Harga</Button>
                    <Button variant="outline" size="sm" href="/order-intakes" routeName="order-intakes.index">
                        <Icon name="inbox" className="h-3.5 w-3.5" />
                        <span>{`Pesanan (PO) Masuk (${summary.pending_intakes})`}</span>
                    </Button>
                    <Button variant="outline" size="sm" href={`/monthly-invoices?billing_period=${period}`} routeName="monthly-invoices.index">
                        <Icon name="file" className="h-3.5 w-3.5" />
                        <span>{`Rekap Invoice ${formatPeriodMonth(period)} (${summary.unbilled_notas})`}</span>
                    </Button>
                </div>
            </div>

            {showProfit && effectiveSection === 'risk' && purchasePriceAnalytics && (
                <section
                    id="dashboard-panel-risk"
                    role="tabpanel"
                    aria-labelledby="dashboard-tab-risk"
                >
                    <PurchasePriceRiskPanel analytics={purchasePriceAnalytics} />
                </section>
            )}

            {showProfit && effectiveSection === 'finance' && (
                <section
                    id="dashboard-panel-finance"
                    role="tabpanel"
                    aria-labelledby="dashboard-tab-finance"
                >
                    {ownerReport && timeReconciliation && (
                        <OwnerFinancialReportPanel
                            period={period}
                            report={ownerReport}
                            reconciliation={timeReconciliation}
                            selectedCustomerName={selectedCustomer?.name ?? null}
                        />
                    )}

                    <div className="mb-6 space-y-4">
                        <details
                            open={
                                expenseForm.hasErrors ||
                                EXPENSE_ERROR_KEYS.some((k) =>
                                    Boolean((errors as Record<string, string | undefined>)[k]),
                                )
                            }
                            className="rounded-xl border border-line bg-white"
                        >
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-2 px-5 py-4 text-sm font-bold text-ink hover:bg-slate-50/70">
                                <span className="flex items-center gap-2">
                                    <Icon name="plus" className="h-4 w-4 text-primary" />
                                    <span>Catat Biaya Operasional (Gaji, Pajak, dll)</span>
                                </span>
                                <span className="text-xs font-medium text-primary">Buka formulir</span>
                            </summary>
                            <form
                                aria-label="Catat Biaya Operasional"
                                method="post"
                                action="/admin/expenses"
                                onSubmit={submitExpense}
                                className="space-y-3 border-t border-line p-5"
                            >
                                <p className="text-xs text-muted">
                                    Catat gaji karyawan, pajak, ongkir, armada, atau biaya rutin usaha. Nominal otomatis mengurangi Laba Bersih bulan berjalan.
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
                                        <label htmlFor="admin-category" className="mb-1 block text-xs font-semibold text-ink">
                                            Kategori Biaya <span aria-hidden="true" className="text-danger-text">*</span>
                                        </label>
                                        <Combobox
                                            id="admin-category"
                                            name="category"
                                            value={expenseForm.data.category}
                                            options={EXPENSE_CATEGORY_OPTIONS}
                                            clearable
                                            onValueChange={(val) => {
                                                expenseForm.setData('category', val);
                                                if (val) {
                                                    setExpenseCategoryError('');
                                                }
                                            }}
                                            placeholder="Cari kategori biaya..."
                                            emptyText="Kategori tidak ditemukan."
                                            aria-invalid={Boolean(expenseCategoryError || expenseForm.errors.category)}
                                            aria-describedby={expenseCategoryError || expenseForm.errors.category ? 'admin-category-error' : undefined}
                                            required
                                            className="py-2 text-xs"
                                        />
                                        {(expenseCategoryError || expenseForm.errors.category) && (
                                            <p id="admin-category-error" role="alert" className="mt-1 text-xs text-danger-text">
                                                {expenseCategoryError || expenseForm.errors.category}
                                            </p>
                                        )}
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
                                            placeholder="Mis. Gaji karyawan bulanan / PPh final / BBM kirim"
                                            className="w-full rounded-lg border border-line px-3 py-2 text-xs focus-visible:ring-2 focus-visible:ring-primary"
                                            required
                                        />
                                    </div>
                                    <div>
                                        <label htmlFor="admin-amount" className="mb-1 block text-xs font-semibold text-ink">Nominal (Rp)</label>
                                        <RupiahInput
                                            id="admin-amount"
                                            name="amount"
                                            value={expenseForm.data.amount}
                                            onValueChange={(raw) => expenseForm.setData('amount', raw)}
                                            placeholder="Contoh: 1.500.000"
                                            className="rounded-lg px-3 py-2 text-right font-mono text-xs"
                                            required
                                        />
                                        {expenseForm.errors.amount && (
                                            <p role="alert" className="mt-1 text-xs text-danger-text">
                                                {expenseForm.errors.amount}
                                            </p>
                                        )}
                                    </div>
                                </div>
                                <Button type="submit" disabled={expenseForm.processing}>
                                    <Icon name="plus" className="h-3.5 w-3.5" />
                                    <span>Simpan Biaya Operasional</span>
                                </Button>
                            </form>
                        </details>

                        <div className="min-w-0 rounded-xl border border-line bg-white">
                            <div className="border-b border-line px-5 py-3.5">
                                <h2 id="expense-detail-title" className="text-sm font-bold text-ink">
                                    {`Rincian Biaya Operasional Periode ${formatPeriodMonth(period)}`}
                                </h2>
                            </div>
                            <div role="region" tabIndex={0} aria-labelledby="expense-detail-title" className="max-h-96 overflow-x-auto">
                                <table className="w-full min-w-[520px] text-left text-xs tabular-nums">
                                    <thead className="sticky top-0 z-10 border-b border-line bg-canvas font-semibold uppercase tracking-wider text-muted">
                                        <tr>
                                            <th scope="col" className="px-4 py-2.5">Tgl &amp; Kategori</th>
                                            <th scope="col" className="px-4 py-2.5">Keterangan</th>
                                            <th scope="col" className="px-4 py-2.5 text-right">Nominal</th>
                                            <th scope="col" className="px-4 py-2.5 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line">
                                        {expenses.length === 0 ? (
                                            <tr>
                                                <td colSpan={4} className="px-4 py-8 text-center text-muted">
                                                    Belum ada biaya operasional tercatat pada periode ini.
                                                </td>
                                            </tr>
                                        ) : (
                                            expenses.map((exp) => (
                                                <tr key={exp.id}>
                                                    <td className="px-4 py-2.5">
                                                        <div className="font-mono text-[11px] text-muted">{formatCompactDate(exp.expense_date)}</div>
                                                        <Badge variant="neutral">{EXPENSE_LABELS[exp.category] ?? exp.category}</Badge>
                                                    </td>
                                                    <td className="px-4 py-2.5 text-ink">
                                                        {exp.description}
                                                        {exp.created_by_name && <p className="mt-1 text-muted">Dicatat oleh {exp.created_by_name}</p>}
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-2.5 text-right font-mono font-semibold text-amber-800">
                                                        {formatRupiah(exp.amount)}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right">
                                                        <button
                                                            type="button"
                                                            disabled={deletingExpenseId === exp.id}
                                                            onClick={() => deleteExpense(exp.id)}
                                                            aria-label={`Hapus biaya ${exp.description}`}
                                                            className="inline-flex min-h-8 items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-danger-text hover:bg-danger-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:opacity-50"
                                                        >
                                                            <Icon name="trash" className="h-3.5 w-3.5" />
                                                            <span>Hapus</span>
                                                        </button>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </section>
            )}

            {effectiveSection === 'overview' && (
                <section
                    id="dashboard-panel-overview"
                    role={showProfit ? 'tabpanel' : undefined}
                    aria-labelledby={showProfit ? 'dashboard-tab-overview' : undefined}
                >
            {/* Baris 2: BI #1 — Tren Kenaikan Harga Beli vs Harga Kontrak (Khusus Pemilik) */}
            {showProfit && (
            <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="flex flex-col justify-between rounded-[20px] border border-line bg-white p-5 lg:col-span-7">
                    <div className="mb-3 space-y-2.5">
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div className="min-w-0">
                                <h2 className="text-sm font-bold text-ink">Tren Harga Beli vs Harga Kontrak</h2>
                                <p className="mt-0.5 text-xs text-muted">
                                    Perbandingan harga beli aktual vs harga kontrak per tanggal.
                                </p>
                            </div>
                            <div className="flex shrink-0 flex-wrap items-center justify-end gap-3">
                                {activeTrend && (
                                    <div className="text-right">
                                        <p className="text-[10px] font-semibold uppercase tracking-wider text-muted">Selisih</p>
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
                                    <div className="w-52 min-w-0">
                                        <Combobox
                                            aria-label="Cari bahan untuk grafik tren harga"
                                            value={selectedCommodityId > 0 ? String(selectedCommodityId) : ''}
                                            options={commodityOptions}
                                            clearable
                                            onValueChange={(val) => setSelectedCommodityId(val ? Number(val) : 0)}
                                            placeholder="Cari bahan..."
                                            emptyText="Bahan tidak ditemukan."
                                            className="h-8 rounded-full py-1 text-xs"
                                        />
                                    </div>
                                )}
                            </div>
                        </div>

                        {marketTrendAnalytics.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2 border-t border-line/70 pt-2.5">
                                <span className="text-[11px] font-semibold text-muted">Filter tanggal:</span>
                                <div className="w-36">
                                    <DateInput
                                        aria-label="Tanggal mulai grafik tren"
                                        placeholder="Dari hh/bb/tttt"
                                        max={trendDateTo || today}
                                        value={trendDateFrom}
                                        onChange={setTrendDateFrom}
                                        className="h-8 py-1 text-xs"
                                    />
                                </div>
                                <span className="text-xs text-muted">s.d.</span>
                                <div className="w-36">
                                    <DateInput
                                        aria-label="Tanggal akhir grafik tren"
                                        placeholder="Sampai hh/bb/tttt"
                                        min={trendDateFrom || undefined}
                                        max={today}
                                        value={trendDateTo}
                                        onChange={setTrendDateTo}
                                        className="h-8 py-1 text-xs"
                                    />
                                </div>
                                {(trendDateFrom || trendDateTo) && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="h-8 rounded-full px-3 text-xs"
                                        onClick={() => {
                                            setTrendDateFrom('');
                                            setTrendDateTo('');
                                        }}
                                    >
                                        Reset
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>

                    {marketTrendAnalytics.length === 0 ? (
                        <div className="flex h-[235px] items-center justify-center rounded-lg border border-dashed border-line px-4 text-center text-xs text-muted">
                            {`Belum ada data harga beli hingga ${formatPeriodMonth(period)}.`}
                        </div>
                    ) : !activeTrend ? (
                        <div className="flex h-[235px] flex-col items-center justify-center gap-1.5 rounded-lg border border-dashed border-line bg-surface-low/40 px-4 text-center text-xs text-muted">
                            <Icon name="search" className="h-5 w-5 text-muted/70" />
                            <p className="font-semibold text-ink">Pilih bahan untuk menampilkan grafik tren</p>
                            <p>{`Ketik atau pilih dari ${marketTrendAnalytics.length} bahan pada kolom pencarian di atas.`}</p>
                        </div>
                    ) : filteredTrendPoints.length === 0 ? (
                        <div className="flex h-[235px] items-center justify-center rounded-lg border border-dashed border-line px-4 text-center text-xs text-muted">
                            {trendDateFrom || trendDateTo
                                ? `Tidak ada catatan harga beli untuk ${activeTrend.name} pada rentang tanggal yang dipilih.`
                                : `Belum ada riwayat harga beli untuk ${activeTrend.name}.`}
                        </div>
                    ) : (
                        <div className="h-[270px] flex-1">
                            <ChartCanvas
                                config={trendLineConfig}
                                ariaLabel={`Grafik tren harga beli dibanding Harga Kontrak untuk ${activeTrend.name}`}
                            />
                        </div>
                    )}
                </div>

                <div className="flex flex-col rounded-[20px] border border-line bg-white p-5 lg:col-span-5">
                    <div className="mb-3 space-y-2.5">
                        <div className="flex items-start justify-between gap-2">
                            <div className="min-w-0">
                                <h2 className="text-sm font-bold text-ink">Harga Kontrak vs Harga Beli</h2>
                                <p className="mt-0.5 text-xs text-muted">{comparisonSubtitle}</p>
                            </div>
                            {purchasePriceAnalytics && (
                                <button
                                    type="button"
                                    onClick={() => setActiveSection('risk')}
                                    className="shrink-0 whitespace-nowrap rounded-lg px-2 py-1 text-xs font-semibold text-primary hover:bg-primary-soft/60 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                >
                                    Lihat semua risiko &rarr;
                                </button>
                            )}
                        </div>

                        <div className="space-y-2 border-t border-line/70 pt-2.5">
                            <div
                                role="group"
                                aria-label="Urutan Top 5 perbandingan harga"
                                className="inline-flex rounded-full border border-line bg-[#F0F4F9] p-0.5 text-xs"
                            >
                                {COMPARISON_MODES.map((mode) => {
                                    const active = comparisonMode === mode.id;
                                    return (
                                        <button
                                            key={mode.id}
                                            type="button"
                                            aria-pressed={active}
                                            onClick={() => setComparisonMode(mode.id)}
                                            className={`min-h-8 rounded-full px-3 py-1 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                active
                                                    ? 'bg-[#1D4ED8] text-white shadow-sm'
                                                    : 'text-muted hover:text-ink'
                                            }`}
                                        >
                                            {mode.label}
                                        </button>
                                    );
                                })}
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-[11px] font-semibold text-muted">Filter tanggal:</span>
                                <div className="w-36">
                                    <DateInput
                                        aria-label="Tanggal mulai perbandingan harga"
                                        placeholder="Dari hh/bb/tttt"
                                        max={compDateTo || today}
                                        value={compDateFrom}
                                        onChange={setCompDateFrom}
                                        className="h-8 py-1 text-xs"
                                    />
                                </div>
                                <span className="text-xs text-muted">s.d.</span>
                                <div className="w-36">
                                    <DateInput
                                        aria-label="Tanggal akhir perbandingan harga"
                                        placeholder="Sampai hh/bb/tttt"
                                        min={compDateFrom || undefined}
                                        max={today}
                                        value={compDateTo}
                                        onChange={setCompDateTo}
                                        className="h-8 py-1 text-xs"
                                    />
                                </div>
                                {(compDateFrom || compDateTo) && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="h-8 rounded-full px-3 text-xs"
                                        onClick={() => {
                                            setCompDateFrom('');
                                            setCompDateTo('');
                                        }}
                                    >
                                        Reset
                                    </Button>
                                )}
                            </div>
                        </div>
                    </div>

                    {topFiveComparisonRows.length === 0 ||
                    (topFiveComparisonRows.every((r) => r.buy === null) &&
                        topFiveComparisonRows.every((r) => r.sell === null)) ? (
                        <div className="flex h-[240px] items-center justify-center rounded-lg border border-dashed border-line px-4 text-center text-xs text-muted">
                            {compDateFrom || compDateTo
                                ? 'Tidak ada catatan harga beli pada rentang tanggal yang dipilih.'
                                : `Belum ada data harga beli hingga ${formatPeriodMonth(period)}.`}
                        </div>
                    ) : (() => {
                        const maxPrice = Math.max(
                            1,
                            ...topFiveComparisonRows.map((r) => r.sell ?? 0),
                            ...topFiveComparisonRows.map((r) => r.buy ?? 0),
                        );

                        return (
                            <div className="flex flex-1 flex-col justify-between gap-4">
                                <div className="space-y-3">
                                    {topFiveComparisonRows.map((row) => {
                                        const sellWidth = row.sell !== null && row.sell > 0 ? Math.max(4, Math.round((row.sell / maxPrice) * 100)) : 0;
                                        const buyWidth = row.buy !== null && row.buy > 0 ? Math.max(4, Math.round((row.buy / maxPrice) * 100)) : 0;
                                        const isBuyHigher = row.sell !== null && row.buy !== null && row.buy >= row.sell;
                                        const sellText = row.sell === null ? 'Belum ada kontrak' : formatCompactRp(row.sell);
                                        const buyText = row.buy === null ? 'Belum ada beli' : formatCompactRp(row.buy);
                                        const metaHint =
                                            comparisonMode === 'revenue' && row.revenue > 0
                                                ? `Omzet ${formatCompactRp(row.revenue)}`
                                                : comparisonMode === 'latest' && row.date
                                                  ? formatCompactDate(row.date)
                                                  : null;

                                        return (
                                            <div
                                                key={row.key}
                                                title={`${row.label} — Harga Kontrak: ${row.sell === null ? 'Belum tersedia' : formatRupiah(row.sell)} | ${row.sourceLabel}: ${row.buy === null ? 'Belum ada data' : formatRupiah(row.buy)}${row.date ? ` (${formatCompactDate(row.date)})` : ''}${row.revenue > 0 ? ` | Omzet: ${formatRupiah(row.revenue)}` : ''}`}
                                                className="group space-y-1.5 rounded-lg p-1.5 transition-colors hover:bg-[#F5F7FA]"
                                            >
                                                <div className="flex items-center justify-between gap-2 text-xs">
                                                    <span className="min-w-0 truncate font-semibold text-ink">
                                                        {row.label}
                                                        {metaHint && (
                                                            <span className="ml-1.5 text-[10px] font-normal text-muted">
                                                                {metaHint}
                                                            </span>
                                                        )}
                                                    </span>
                                                    <span className="shrink-0 tabular-nums">
                                                        <span className="font-semibold text-[#1D4ED8]">{sellText}</span>
                                                        <span className="mx-1 text-muted">vs</span>
                                                        <span className={`font-semibold ${isBuyHigher ? 'text-[#DC2626]' : 'text-[#EA580C]'}`}>{buyText}</span>
                                                    </span>
                                                </div>
                                                <div className="space-y-1.5">
                                                    {row.sell !== null && (
                                                        <div className="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                                                            <div
                                                                className="h-full rounded-full bg-[#1D4ED8] transition-all"
                                                                style={{ width: `${sellWidth}%` }}
                                                            />
                                                        </div>
                                                    )}
                                                    {row.buy !== null && (
                                                        <div className="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                                                            <div
                                                                className={`h-full rounded-full transition-all ${isBuyHigher ? 'bg-[#DC2626]' : 'bg-[#EA580C]'}`}
                                                                style={{ width: `${buyWidth}%` }}
                                                            />
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>

                                <div className="flex flex-wrap items-center justify-start gap-x-5 gap-y-2 border-t border-line pt-3 text-xs font-medium text-ink">
                                    <span className="inline-flex items-center gap-2">
                                        <span className="h-3 w-3 rounded-full bg-[#1D4ED8]" />
                                        Harga Kontrak RS
                                    </span>
                                    <span className="inline-flex items-center gap-2">
                                        <span className="h-3 w-3 rounded-full bg-[#EA580C]" />
                                        Harga Beli Aktual
                                    </span>
                                    <span className="inline-flex items-center gap-2 text-muted">
                                        <span className="h-3 w-3 rounded-full bg-[#DC2626]" />
                                        Beli &ge; Kontrak
                                    </span>
                                </div>
                            </div>
                        );
                    })()}
                </div>
            </div>
            )}

            {/* Baris 3: BI #2 — Perbandingan Margin / Omzet per Rumah Sakit */}
            <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="flex flex-col justify-between rounded-[20px] border border-line bg-white p-5 lg:col-span-7">
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <div>
                            <h2 className="text-sm font-bold text-ink">
                                {showProfit ? 'Omzet, HPP & Laba Kotor per RS' : 'Omzet per RS'}
                            </h2>
                            <p className="text-xs text-muted">
                                {showProfit
                                    ? `Perbandingan omzet, modal barang (HPP), dan laba kotor tiap rumah sakit periode ${formatPeriodMonth(period)}.`
                                    : `Performa penjualan tiap rumah sakit periode ${formatPeriodMonth(period)}.`}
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
                                ariaLabel={
                                    showProfit
                                        ? 'Grafik batang perbandingan omzet, HPP, dan margin per rumah sakit'
                                        : 'Grafik batang omzet kontrak per rumah sakit'
                                }
                            />
                        </div>
                    )}
                </div>

                <div className="rounded-[20px] border border-line bg-white p-5 lg:col-span-5">
                    <h2 className="mb-4 text-sm font-bold text-ink">
                        {showProfit ? 'Kontribusi Margin per RS' : 'Kontribusi Omzet per RS'}
                    </h2>
                    <div className="max-h-[300px] space-y-3 overflow-y-auto pr-1">
                        {revenueByHospital.length === 0 ? (
                            <p className="py-10 text-center text-xs text-muted">Belum ada transaksi pada periode {formatPeriodMonth(period)}.</p>
                        ) : (
                            revenueByHospital.map((rs) => {
                                const hasCompleteCost = rs.is_cost_complete !== false;
                                const marginPct = rs.margin_pct ?? null;
                                const sharePct =
                                    totalHospitalRevenue > 0 ? (rs.revenue / totalHospitalRevenue) * 100 : null;
                                const barWidth = showProfit
                                    ? Math.max(4, Math.min(100, (marginPct ?? 0) * 2.5))
                                    : Math.max(4, Math.min(100, sharePct ?? 0));
                                return (
                                    <div key={rs.customer_id} className="rounded-[20px] bg-[#F5F7FA] p-3.5">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <p className="text-xs font-bold text-ink">{rs.customer_name}</p>
                                                <p className="mt-0.5 text-[11px] text-muted">
                                                    {rs.city} · {rs.orders_count} pengiriman
                                                </p>
                                            </div>
                                            {showProfit ? (
                                                <HospitalMarginBadge complete={hasCompleteCost} pct={marginPct} />
                                            ) : (
                                                <Badge variant="info">
                                                    {sharePct !== null ? formatPercent(sharePct) : '0%'}
                                                </Badge>
                                            )}
                                        </div>
                                        {showProfit ? (
                                            hasCompleteCost && (marginPct ?? 0) > 0 && (
                                                <div className="mt-2.5 h-1.5 w-full overflow-hidden rounded-full bg-[#E1E7F0]">
                                                    <div
                                                        className="h-full rounded-full bg-[#276C55] transition-all"
                                                        style={{ width: `${barWidth}%` }}
                                                    />
                                                </div>
                                            )
                                        ) : (
                                            rs.revenue > 0 && (
                                                <div className="mt-2.5 h-1.5 w-full overflow-hidden rounded-full bg-[#E1E7F0]">
                                                    <div
                                                        className="h-full rounded-full bg-[#3E68A8] transition-all"
                                                        style={{ width: `${barWidth}%` }}
                                                    />
                                                </div>
                                            )
                                        )}
                                        <div className="mt-2 flex items-center justify-between text-xs tabular-nums">
                                            <span className="text-muted">Omzet: {formatRupiah(rs.revenue)}</span>
                                            {showProfit && (
                                                <span className="font-semibold text-ink">
                                                    Laba Kotor: {!hasCompleteCost ? 'Belum lengkap' : rs.margin === null || rs.margin === undefined ? 'Tidak tersedia' : formatRupiah(rs.margin)}
                                                </span>
                                            )}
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
                <div className="flex flex-col justify-between rounded-[20px] border border-line bg-white p-5 lg:col-span-7">
                    <div className="mb-3 flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <h2 id="top-items-title" className="text-sm font-bold text-ink">
                                {showProfit ? 'Komoditas Terlaris & Laba Kotor' : 'Komoditas Terlaris'}
                            </h2>
                            <p className="text-xs text-muted">
                                {showProfit
                                    ? 'Peringkat bahan makanan berdasarkan omzet kontrak, laba kotor, atau volume terkirim.'
                                    : 'Peringkat bahan makanan berdasarkan omzet kontrak atau volume terkirim.'}
                            </p>
                        </div>
                        <div className="inline-flex shrink-0 rounded-full border border-line bg-[#F0F4F9] p-1 text-xs">
                            {(
                                [
                                    ['revenue', 'Omzet'],
                                    ...(showProfit ? ([['margin', 'Margin']] as const) : []),
                                    ['qty', 'Volume'],
                                ] as const
                            ).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => setTopItemMetric(key)}
                                    className={`min-h-8 focus-visible:ring-2 focus-visible:ring-primary rounded-full px-3 py-1 font-semibold transition ${
                                        effectiveTopItemMetric === key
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
                            {effectiveTopItemMetric === 'margin'
                                ? 'Belum ada barang dengan biaya lengkap pada periode ini.'
                                : `Belum ada barang terkirim pada periode ${formatPeriodMonth(period)}.`}
                        </div>
                    ) : (
                        <>
                            {(() => {
                                const items = sortedTopItems.slice(0, 8);
                                const getVal = (item: (typeof items)[number]) =>
                                    effectiveTopItemMetric === 'margin'
                                        ? item.total_margin ?? 0
                                        : effectiveTopItemMetric === 'qty'
                                          ? item.total_qty
                                          : item.total_revenue;
                                const maxVal = Math.max(1, ...items.map(getVal));

                                return (
                                    <div className="flex flex-col gap-3 py-1">
                                        {items.map((item) => {
                                            const val = getVal(item);
                                            const widthPct = val > 0 ? Math.max(4, Math.round((val / maxVal) * 100)) : 0;
                                            const formattedVal =
                                                effectiveTopItemMetric === 'qty'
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
                                                {showProfit && <th scope="col" className="px-4 py-2.5 text-right">Est. Margin</th>}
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
                                                    {showProfit && (
                                                        <td className={`px-4 py-2.5 text-right font-semibold tabular-nums ${
                                                            item.total_margin === null || item.total_margin === undefined
                                                                ? 'text-muted'
                                                                : item.total_margin < 0
                                                                  ? 'text-[#A64446]'
                                                                  : 'text-[#276C55]'
                                                        }`}>
                                                            {item.total_margin === null || item.total_margin === undefined
                                                                ? 'Belum lengkap'
                                                                : formatRupiah(item.total_margin)}
                                                        </td>
                                                    )}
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
                            <h2 className="text-sm font-bold text-ink">Rasio Akurasi, Revisi &amp; Retur</h2>
                            <p className="text-xs text-muted">
                                Akurasi pengiriman sesuai PO, revisi pesanan, dan catatan retur / selisih timbang.
                            </p>
                        </div>
                    </div>

                    {fulfillmentAnalytics.delivered_lines_count === 0 ? (
                        <div className="flex h-[220px] items-center justify-center rounded-lg border border-dashed border-line text-xs text-muted">
                            Belum ada nota berstatus terkirim pada periode {formatPeriodMonth(period)}.
                        </div>
                    ) : (
                        <FulfillmentRatioChart
                            exactCount={fulfillmentAnalytics.exact_count}
                            shortCount={fulfillmentAnalytics.short_return_count}
                            overCount={fulfillmentAnalytics.over_count}
                        />
                    )}

                    {/* Ringkasan Revisi Pesanan */}
                    <div className="mt-4 grid grid-cols-3 gap-2 rounded-[16px] border border-line bg-[#F8FAFC] p-3 text-center text-xs tabular-nums">
                        <div>
                            <p className="text-[11px] text-muted">Revisi Pesanan</p>
                            <p className="mt-0.5 font-bold text-ink">{revisionsCount}</p>
                            <p className="text-[10px] text-muted">{`${fulfillmentAnalytics.revised_orders_count ?? 0} PO`}</p>
                        </div>
                        <div>
                            <p className="text-[11px] text-muted">Disetujui / Menunggu</p>
                            <p className="mt-0.5 font-bold text-ink">
                                <span className="text-[#15803D]">{fulfillmentAnalytics.approved_revisions_count ?? 0}</span>
                                {' / '}
                                <span className="text-[#B45309]">{fulfillmentAnalytics.pending_revisions_count ?? 0}</span>
                            </p>
                            <p className="text-[10px] text-muted">{`${fulfillmentAnalytics.rejected_revisions_count ?? 0} ditolak`}</p>
                        </div>
                        <div>
                            <p className="text-[11px] text-muted">Dampak Revisi</p>
                            <p className={`mt-0.5 font-bold ${(fulfillmentAnalytics.revision_net_value_rp ?? 0) < 0 ? 'text-[#DC2626]' : 'text-[#1D4ED8]'}`}>
                                {formatRupiah(fulfillmentAnalytics.revision_net_value_rp ?? 0, { signed: true })}
                            </p>
                            <p className="text-[10px] text-muted">{`${fulfillmentAnalytics.revised_lines_count ?? 0} baris`}</p>
                        </div>
                    </div>

                    <details className="mt-4 border-t border-line pt-3">
                        <summary className="flex cursor-pointer select-none items-center justify-between text-xs font-semibold text-[#1D4ED8] hover:underline">
                            <span>{`Catatan revisi pesanan (${revisionsCount})`}</span>
                        </summary>
                        <div className="mt-3">
                            {revisionEntries.length === 0 ? (
                                <p className="rounded-[16px] bg-[#F5F7FA] px-4 py-3 text-xs text-muted">
                                    Belum ada catatan revisi pesanan pada periode ini.
                                </p>
                            ) : (
                                <div className="space-y-2">
                                    {revisionEntries.map((rev) => {
                                        const st = REVISION_STATUS_META[rev.status] ?? { label: rev.status, variant: 'neutral' as BadgeVariant };
                                        return (
                                            <div key={rev.id} className="rounded-[16px] bg-[#F5F7FA] px-3.5 py-3 text-xs">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <AppLink
                                                        href={route('supply-orders.show', rev.order_id)}
                                                        className="font-semibold text-[#1D4ED8] hover:underline"
                                                    >
                                                        {`${rev.nota_number} (v${rev.version})`}
                                                    </AppLink>
                                                    <Badge variant={st.variant}>{st.label}</Badge>
                                                </div>
                                                <p className="mt-0.5 text-[11px] text-muted">
                                                    {`${rev.customer_name} · ${rev.created_at}`}
                                                </p>
                                                <p className="mt-1 text-ink">{rev.message}</p>
                                                {rev.changes.length > 0 && (
                                                    <ul className="mt-1.5 space-y-0.5 border-t border-line/70 pt-1.5 text-[11px] text-muted tabular-nums">
                                                        {rev.changes.slice(0, 3).map((ch, idx) => (
                                                            <li key={idx} className="flex items-center justify-between gap-2">
                                                                <span className="truncate text-ink">{ch.name}</span>
                                                                <span className="shrink-0">
                                                                    {`${formatDecimal(ch.old, 1)} -> ${formatDecimal(ch.after, 1)} ${ch.unit}`}
                                                                </span>
                                                            </li>
                                                        ))}
                                                    </ul>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    </details>

                    <details className="mt-3 border-t border-line pt-3">
                        <summary className="flex cursor-pointer select-none items-center justify-between text-xs font-semibold text-[#1D4ED8] hover:underline">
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
                                        <div className="w-48">
                                            <Combobox
                                                aria-label="Filter status selisih"
                                                value={discrepancyFilter}
                                                options={discrepancyFilterOptions}
                                                clearable
                                                onValueChange={(val) => setDiscrepancyFilter(val as '' | 'short_return' | 'over_weight')}
                                                placeholder="Filter status..."
                                                className="h-8 rounded-full py-1 text-xs"
                                            />
                                        </div>
                                    </div>
                                    <div className="space-y-2">
                                        {fulfillmentAnalytics.discrepancies
                                            .filter((d) => !discrepancyFilter || d.type === discrepancyFilter)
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
        </ErpLayout>
    );
}

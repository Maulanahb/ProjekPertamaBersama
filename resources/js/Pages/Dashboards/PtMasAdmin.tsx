import { router, useForm, usePage } from "@inertiajs/react";
import type { ChartConfiguration } from "chart.js";
import {
    useEffect,
    useMemo,
    useRef,
    useState,
    type FormEvent,
    type KeyboardEvent,
} from "react";
import OwnerFinancialReportPanel, {
    ReportDetails,
    type ReportDetailSection,
    TAX_STATUS_NOTICE,
    formatInvoiceAdjustment,
    getHospitalAllocations,
} from "@/Components/Analytics/OwnerFinancialReportPanel";
import PurchasePriceRiskPanel from "@/Components/Analytics/PurchasePriceRiskPanel";
import ChartCanvas from "@/Components/Charts/ChartCanvas";
import FulfillmentRatioChart from "@/Components/Charts/FulfillmentRatioChart";
import MiniSparkline from "@/Components/Charts/MiniSparkline";
import ErrorSummary from "@/Components/Feedback/ErrorSummary";
import { DateInput, FORM_INPUT_CLASS, MonthInput } from "@/Components/Forms/FormInputs";
import { buildFlowTabs } from "@/Components/Navigation/AdminFlowTabs";
import AppLink from "@/Components/Navigation/AppLink";
import { Alert, AlertDescription, AlertTitle } from "@/Components/Ui/Alert";
import Badge, { type BadgeVariant } from "@/Components/Ui/Badge";
import Button from "@/Components/Ui/Button";
import Icon from "@/Components/Ui/Icon";
import PageHeader from "@/Components/Ui/PageHeader";
import ErpLayout from "@/Layouts/ErpLayout";
import {
    formatCompactDate,
    formatCompactDateTime,
    formatDecimal,
    formatPercent,
    formatPeriodMonth,
    formatRupiah,
} from "@/lib/units";
import type {
    OwnerFinancialReport,
    OwnerReportHospitalRow,
    PurchasePriceAnalytics,
    TimeReconciliationSummary,
} from "@/types/ptmas";

interface MarketTrendPoint {
    label: string;
    date?: string;
    buy_price: number;
    contract_price: number | null;
    source?: "purchase_receipt";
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
    margin_alert:
        | "ambiguous_price"
        | "missing_sell_price"
        | "zero_sell_price"
        | "missing_buy_data"
        | "unit_mismatch"
        | "loss"
        | "zero_margin"
        | "alert"
        | "caution"
        | "safe";
    price_source?: "purchase_receipt" | "none";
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
    type: "short_return" | "over_weight";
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
    source: "customer" | "global" | "unavailable";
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

interface ActiveOrderRow {
    id: number;
    customer_id: number;
    customer_name: string;
    order_number: string;
    external_po_number: string | null;
    nota_number: string | null;
    nota_category: string | null;
    delivery_date: string;
    status: string;
    items_count: number;
    total_sell_amount: number;
    shopping_url?: string;
    nota_url: string;
}

interface DailyTrendPoint {
    date: string;
    label: string;
    revenue: number;
    cogs?: number;
    gross_profit?: number;
    net_profit?: number;
    other_expense?: number;
    nota_final_count: number;
    po_incoming_count: number;
    source: "snapshot" | "live";
}

interface DailyTrendPayload {
    period: string;
    scope_key: string;
    snapshot_days_count: number;
    live_days_count: number;
    latest_captured_at: string | null;
    points: DailyTrendPoint[];
}

interface Props {
    period: string;
    today?: string;
    canViewProfit?: boolean;
    selectedCustomerId?: number | null;
    activeOrders?: ActiveOrderRow[] | null;
    heroMetrics?: {
        revenue: number;
        profit: number | null;
        receivables_total: number;
        receivables_count: number;
        cash_in_total: number;
    };
    dailyTrend?: DailyTrendPayload;
    timeReconciliation?: TimeReconciliationSummary | null;
    ownerReport?: OwnerFinancialReport | null;
    purchasePriceAnalytics?: PurchasePriceAnalytics | null;
    contractComparison?: ContractComparisonMeta;
    comparisonCustomers?: Array<{ id: number; name: string }> | null;
    reviewQueue?: ReviewQueueItem[] | null;
    summary: {
        gross_revenue?: number;
        invoice_adjustment?: number;
        total_revenue: number;
        total_cogs?: number | null;
        known_cogs?: number;
        gross_profit?: number | null;
        gross_margin_pct?: number | null;
        total_expenses?: number;
        net_profit?: number | null;
        net_margin_pct?: number | null;
        operating_profit?: number | null;
        operating_margin_pct?: number | null;
        is_cost_complete?: boolean;
        incomplete_lines_count?: number;
        incomplete_revenue?: number;
        order_count: number;
        active_customers_count?: number;
        transacting_customers_count?: number;
        new_intakes_today?: number;
        overdue_intakes_count?: number;
        today_intakes_count?: number;
        overdue_orders_count?: number;
        today_shopping_orders_count?: number;
        active_fulfillment_count?: number;
        pipeline_order_count?: number;
        pipeline_revenue?: number;
        pending_intakes: number;
        unbilled_notas: number;
        cash_in_total?: number;
        period_end_receivables_total?: number;
        period_end_receivables_count?: number;
    };
    revenueByHospital?: Array<{
        customer_id: number;
        customer_name: string;
        city?: string;
        orders_count: number;
        gross_revenue?: number;
        invoice_adjustment?: number;
        revenue?: number;
        total_revenue?: number;
        is_cost_complete?: boolean;
        cogs?: number | null;
        known_cogs?: number;
        margin?: number | null;
        margin_pct?: number | null;
    }> | null;
    priceComparisonChart?: {
        labels: string[];
        sellPrices: (number | null)[];
        buyPrices: (number | null)[];
        sources?: string[];
        dates?: (string | null)[];
        isCarryOver?: boolean[];
    } | null;
    marketTrendAnalytics?: MarketTrendSeries[] | null;
    topItems?: TopItemRow[] | null;
    topItemsByMetric?: {
        revenue: TopItemRow[];
        margin: TopItemRow[];
        qty: TopItemRow[];
    } | null;
    fulfillmentAnalytics?: FulfillmentAnalytics | null;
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
    }> | null;
    expenses?: Array<{
        id: number;
        expense_date: string;
        category: string;
        description: string;
        amount: number;
        created_by_name?: string;
    }> | null;
    volatileOptions?: Array<{
        id: number;
        name: string;
        unit: string;
        standard_price: number;
        selling_price: number | null;
    }> | null;
}

const EXPENSE_LABELS: Record<string, string> = {
    manpower: "Tenaga Kerja / Sortir",
    waste: "Susut / Bahan Rusak",
    transport: "Armada / Pendingin",
    shipping: "Ongkir / Pengiriman",
    other: "Lainnya",
};

const ALERT_META = {
    ambiguous_price: {
        label: "Urutan harga beli belum pasti",
        variant: "warning",
    },
    missing_sell_price: { label: "Harga belum tersedia", variant: "info" },
    zero_sell_price: { label: "Harga jual nol", variant: "warning" },
    missing_buy_data: { label: "Belum ada data", variant: "neutral" },
    unit_mismatch: { label: "Satuan tidak sebanding", variant: "warning" },
    loss: { label: "Merugi", variant: "danger" },
    zero_margin: { label: "Waspada (Margin 0%)", variant: "warning" },
    alert: { label: "Waspada", variant: "danger" },
    caution: { label: "Perhatian", variant: "warning" },
    safe: { label: "Aman", variant: "success" },
} satisfies Record<
    MarketTrendSeries["margin_alert"],
    { label: string; variant: BadgeVariant }
>;

const SPREAD_COLORS = {
    info: "text-info-text",
    warning: "text-warning-text",
    neutral: "text-muted",
    danger: "text-danger-text",
    success: "text-success-text",
};

function HospitalMarginBadge({
    complete,
    pct,
}: {
    complete: boolean;
    pct: number | null;
}) {
    if (!complete) return <Badge variant="warning">Biaya belum lengkap</Badge>;
    if (pct === null) return <Badge variant="neutral">Tidak tersedia</Badge>;
    if (pct < 0)
        return (
            <Badge variant="danger">{`Merugi (${formatPercent(pct)})`}</Badge>
        );
    if (pct === 0) return <Badge variant="warning">0%</Badge>;
    return (
        <Badge variant={pct < 10 ? "danger" : pct < 15 ? "warning" : "success"}>
            {formatPercent(pct)}
        </Badge>
    );
}

type TopItemMetric = "revenue" | "margin" | "qty";
type DashboardSection = "finance" | "operations";

const DASHBOARD_TABS: ReadonlyArray<{ id: DashboardSection; label: string }> = [
    { id: "finance", label: "Laporan Keuangan" },
    { id: "operations", label: "Harga & Operasional" },
];

const OPERATION_ERROR_KEYS = [
    "ingredient_id",
    "new_buy_price",
    "reason",
    "expense_date",
    "category",
    "description",
    "amount",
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
    return city && city !== "-"
        ? `${name.slice(0, 14).trim()} (${city})`
        : name.slice(0, 22) + "...";
}

function formatLocalCalendarDate(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
}

export default function PtMasAdminDashboard({
    period,
    today,
    canViewProfit = true,
    selectedCustomerId = null,
    activeOrders = [],
    heroMetrics,
    dailyTrend,
    summary,
    timeReconciliation,
    ownerReport,
    purchasePriceAnalytics,
    contractComparison,
    comparisonCustomers = [],
    reviewQueue = [],
    revenueByHospital = [],
    priceComparisonChart = { labels: [], sellPrices: [], buyPrices: [] },
    marketTrendAnalytics = [],
    topItems = [],
    topItemsByMetric,
    fulfillmentAnalytics,
    recentPriceLogs = [],
    expenses = [],
    volatileOptions = [],
}: Props) {
    const { url, props: pageProps } = usePage();
    const { auth, errors, app, adminFlowCounts } = pageProps;
    const canAccessWarehouse = Boolean(auth.permissions?.["warehouse.access"]);
    const isMarginPage = url.startsWith("/admin/margin");
    const safeActiveOrders = Array.isArray(activeOrders) ? activeOrders : [];
    const safeComparisonCustomers = Array.isArray(comparisonCustomers)
        ? comparisonCustomers
        : [];
    const safeReviewQueue = Array.isArray(reviewQueue) ? reviewQueue : [];
    const safeRevenueByHospital = Array.isArray(revenueByHospital)
        ? revenueByHospital
        : [];
    const safePriceComparisonChart = {
        labels: Array.isArray(priceComparisonChart?.labels)
            ? priceComparisonChart.labels
            : [],
        sellPrices: Array.isArray(priceComparisonChart?.sellPrices)
            ? priceComparisonChart.sellPrices
            : [],
        buyPrices: Array.isArray(priceComparisonChart?.buyPrices)
            ? priceComparisonChart.buyPrices
            : [],
    };
    const safeMarketTrend = Array.isArray(marketTrendAnalytics)
        ? marketTrendAnalytics
        : [];
    const safeTopItems = Array.isArray(topItems) ? topItems : [];
    const safeRecentPriceLogs = Array.isArray(recentPriceLogs)
        ? recentPriceLogs
        : [];
    const safeExpenses = Array.isArray(expenses) ? expenses : [];
    const safeVolatileOptions = Array.isArray(volatileOptions)
        ? volatileOptions
        : [];
    const safeDiscrepancies = Array.isArray(fulfillmentAnalytics?.discrepancies)
        ? fulfillmentAnalytics.discrepancies
        : [];
    const comparisonCustomerId = selectedCustomerId
        ? String(selectedCustomerId)
        : contractComparison?.customer_id
          ? String(contractComparison.customer_id)
          : "";
    const applyDashboardFilters = (
        nextPeriod: string,
        nextComparisonCustomerId: string,
    ) => {
        const params: Record<string, string> = { period: nextPeriod };
        if (nextComparisonCustomerId) {
            params.customer_id = nextComparisonCustomerId;
            params.comparison_customer_id = nextComparisonCustomerId;
        }
        router.get(isMarginPage ? "/admin/margin" : "/admin/dashboard", params, {
            preserveScroll: true,
        });
    };
    const [poQueueTab, setPoQueueTab] = useState<"review" | "active">(() =>
        safeReviewQueue.length > 0 ? "review" : "active",
    );
    const [activeSection, setActiveSection] =
        useState<DashboardSection>("finance");
    const [selectedHospitalId, setSelectedHospitalId] = useState<number | null>(
        () => {
            const qs = url.includes("?") ? url.split("?")[1] : "";
            const rawId = Number(
                new URLSearchParams(qs).get("detail_customer_id"),
            );
            return Number.isInteger(rawId) && rawId > 0 ? rawId : null;
        },
    );
    const selectedHospital = useMemo(
        () =>
            (ownerReport?.by_hospital ?? []).find(
                (row) => row.customer_id === selectedHospitalId,
            ) ?? null,
        [ownerReport, selectedHospitalId],
    );
    const hospitalPanelRef = useRef<HTMLElement | null>(null);
    const [hospitalDetailTab, setHospitalDetailTab] =
        useState<ReportDetailSection>("items");
    const selectHospital = (
        hospital: OwnerReportHospitalRow | null,
        opts?: { toggle?: boolean; scroll?: boolean },
    ) => {
        const nextId =
            hospital === null
                ? null
                : opts?.toggle && selectedHospitalId === hospital.customer_id
                  ? null
                  : hospital.customer_id;
        setSelectedHospitalId(nextId);
        if (nextId !== null) {
            setHospitalDetailTab("items");
        }
        if (typeof window !== "undefined") {
            const nextUrl = new URL(window.location.href);
            if (nextId !== null) {
                nextUrl.searchParams.set("detail_customer_id", String(nextId));
            } else {
                nextUrl.searchParams.delete("detail_customer_id");
            }
            window.history.replaceState(
                window.history.state,
                "",
                nextUrl.toString(),
            );
            if (nextId !== null && opts?.scroll) {
                window.requestAnimationFrame(() => {
                    hospitalPanelRef.current?.scrollIntoView({
                        behavior: "smooth",
                        block: "nearest",
                    });
                });
            }
        }
    };
    const tabRefs = useRef<
        Partial<Record<DashboardSection, HTMLButtonElement | null>>
    >({});
    const [selectedCommodityId, setSelectedCommodityId] = useState<number>(
        safeMarketTrend[0]?.ingredient_id ?? 0,
    );
    const [topItemMetric, setTopItemMetric] =
        useState<TopItemMetric>("revenue");
    const [discrepancyFilter, setDiscrepancyFilter] = useState<
        "all" | "short_return" | "over"
    >("all");
    const [hoveredPriceIdx, setHoveredPriceIdx] = useState<number | null>(null);
    const [hoveredTopItemKey, setHoveredTopItemKey] = useState<string | null>(
        null,
    );

    const priceForm = useForm({
        ingredient_id: safeVolatileOptions[0]
            ? String(safeVolatileOptions[0].id)
            : "",
        new_buy_price: safeVolatileOptions[0]
            ? String(safeVolatileOptions[0].standard_price)
            : "",
        reason: "",
    });

    const expenseForm = useForm({
        expense_date: today ?? formatLocalCalendarDate(new Date()),
        category: "manpower",
        description: "",
        amount: "",
    });

    const availableTabs = DASHBOARD_TABS;

    useEffect(() => {
        const hasOpError =
            priceForm.hasErrors ||
            expenseForm.hasErrors ||
            OPERATION_ERROR_KEYS.some((key) =>
                Boolean((errors as Record<string, string | undefined>)[key]),
            );
        if (hasOpError) {
            setActiveSection("operations");
        }
    }, [errors, priceForm.hasErrors, expenseForm.hasErrors]);

    const handleSectionKeyDown = (
        event: KeyboardEvent<HTMLButtonElement>,
        currentIndex: number,
    ) => {
        let nextIndex: number | null = null;
        if (event.key === "ArrowRight")
            nextIndex = (currentIndex + 1) % availableTabs.length;
        else if (event.key === "ArrowLeft")
            nextIndex =
                (currentIndex - 1 + availableTabs.length) %
                availableTabs.length;
        else if (event.key === "Home") nextIndex = 0;
        else if (event.key === "End") nextIndex = availableTabs.length - 1;

        if (nextIndex !== null) {
            event.preventDefault();
            const target = availableTabs[nextIndex];
            setActiveSection(target.id);
            tabRefs.current[target.id]?.focus();
        }
    };

    const activeTrend = useMemo(
        () =>
            safeMarketTrend.find(
                (item) => item.ingredient_id === selectedCommodityId,
            ) ??
            safeMarketTrend[0] ??
            null,
        [safeMarketTrend, selectedCommodityId],
    );

    const chartTooltipStyle = {
        backgroundColor: "rgba(22, 32, 26, 0.94)",
        titleColor: "#FFFFFF",
        bodyColor: "#EEF3F0",
        borderColor: "rgba(220, 229, 223, 0.25)",
        borderWidth: 1,
        padding: 10,
        cornerRadius: 10,
        boxPadding: 5,
    } as const;

    // BI Chart #1: Line Chart Time-Series Tren Harga Beli (Nota Pembelian) vs Harga Kontrak
    const trendLineConfig = useMemo<ChartConfiguration<"line">>(() => {
        const points = Array.isArray(activeTrend?.points)
            ? activeTrend.points
            : [];
        const isRisingDanger = (activeTrend?.buy_change_pct ?? 0) > 0;
        const buyDatasetLabel = "Harga Beli Nota Penerimaan";

        return {
            type: "line",
            data: {
                labels: points.map((p) => p.label),
                datasets: [
                    {
                        label: "Harga Kontrak RS (Terkunci)",
                        data: points.map((p) => p.contract_price),
                        borderColor: "#B91C1C",
                        backgroundColor: "rgba(185, 28, 28, 0.06)",
                        borderWidth: 2,
                        borderDash: [4, 4],
                        pointRadius: 3.5,
                        pointBackgroundColor: "#B91C1C",
                        tension: 0,
                        fill: false,
                    },
                    {
                        label: buyDatasetLabel,
                        data: points.map((p) => p.buy_price),
                        borderColor: isRisingDanger ? "#93000B" : "#15803D",
                        backgroundColor: isRisingDanger
                            ? "rgba(147, 0, 11, 0.08)"
                            : "rgba(21, 128, 61, 0.08)",
                        borderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: "#FFFFFF",
                        pointBorderColor: isRisingDanger
                            ? "#93000B"
                            : "#15803D",
                        pointBorderWidth: 2,
                        tension: 0.25,
                        fill: true,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: "index", intersect: false },
                onHover: (event, elements) => {
                    const target = event?.native?.target as HTMLElement | null;
                    if (target) {
                        target.style.cursor = elements.length
                            ? "pointer"
                            : "default";
                    }
                },
                plugins: {
                    legend: {
                        position: "bottom",
                        align: "start",
                        labels: {
                            usePointStyle: true,
                            pointStyle: "line",
                            boxWidth: 22,
                            padding: 16,
                            color: "#46574D",
                        },
                    },
                    tooltip: {
                        ...chartTooltipStyle,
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
                                        point.receipt_number
                                            ? `Nota ${point.receipt_number}`
                                            : null,
                                        point.is_carry_over
                                            ? "harga terakhir sebelum periode"
                                            : null,
                                    ].filter(Boolean);
                                    return extras.length > 0
                                        ? `${base} (${extras.join(", ")})`
                                        : base;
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
                            text: "Tanggal Nota Belanja",
                            color: "#46574D",
                            font: { size: 11, weight: 600 },
                        },
                        ticks: {
                            color: "#46574D",
                            maxRotation: 0,
                            autoSkip: true,
                        },
                        grid: {
                            color: "rgba(220, 229, 223, 0.55)",
                        },
                    },
                    y: {
                        beginAtZero: false,
                        title: {
                            display: true,
                            text: "Harga (Rp)",
                            color: "#46574D",
                            font: { size: 11, weight: 600 },
                        },
                        ticks: {
                            color: "#46574D",
                            callback: (val) => formatCompactRp(Number(val)),
                        },
                        grid: {
                            color: "rgba(220, 229, 223, 0.55)",
                        },
                    },
                },
            },
        };
    }, [activeTrend]);

    // BI Chart #2: Grouped Bar Perbandingan Omzet, Modal HPP & Margin per Rumah Sakit
    const hospitalMarginBarConfig = useMemo<ChartConfiguration<"bar">>(
        () => ({
            type: "bar",
            data: {
                labels: safeRevenueByHospital.map((rs) =>
                    shortHospitalLabel(rs.customer_name, rs.city ?? ""),
                ),
                datasets: [
                    {
                        label: "Omzet Kontrak",
                        data: safeRevenueByHospital.map(
                            (rs) => rs.revenue ?? rs.total_revenue ?? 0,
                        ),
                        backgroundColor: "#93000B",
                        borderRadius: 6,
                    },
                    {
                        label: "Estimasi HPP",
                        data: safeRevenueByHospital.map((rs) =>
                            rs.is_cost_complete === false ? null : (rs.cogs ?? null),
                        ),
                        backgroundColor: "#9EB0A6",
                        borderRadius: 6,
                    },
                    {
                        label: "Estimasi Laba Kotor",
                        data: safeRevenueByHospital.map((rs) =>
                            rs.is_cost_complete === false ? null : (rs.margin ?? null),
                        ),
                        backgroundColor: "#15803D",
                        borderRadius: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: "index", intersect: false },
                onHover: (event, elements) => {
                    const target = event?.native?.target as HTMLElement | null;
                    if (target) {
                        target.style.cursor = elements.length
                            ? "pointer"
                            : "default";
                    }
                },
                plugins: {
                    legend: {
                        position: "bottom",
                        align: "start",
                        labels: {
                            usePointStyle: true,
                            pointStyle: "circle",
                            boxWidth: 8,
                            boxHeight: 8,
                            padding: 16,
                            color: "#46574D",
                        },
                    },
                    tooltip: {
                        ...chartTooltipStyle,
                        callbacks: {
                            label: (ctx) =>
                                `${ctx.dataset.label}: ${formatRupiah(Number(ctx.parsed.y ?? 0))}`,
                        },
                    },
                },
                scales: {
                    x: {
                        title: {
                            display: true,
                            text: "Rumah Sakit",
                            color: "#46574D",
                            font: { size: 11, weight: 600 },
                        },
                        ticks: {
                            color: "#46574D",
                        },
                        grid: {
                            display: false,
                        },
                    },
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: "Nominal (Rp)",
                            color: "#46574D",
                            font: { size: 11, weight: 600 },
                        },
                        ticks: {
                            color: "#46574D",
                            callback: (val) => formatCompactRp(Number(val)),
                        },
                        grid: {
                            color: "rgba(220, 229, 223, 0.55)",
                        },
                    },
                },
            },
        }),
        [safeRevenueByHospital],
    );

    // BI Chart #3: Gunakan estimasi per barang agar biaya parsial tidak masuk peringkat margin.
    const sortedTopItems = useMemo(() => {
        if (!ownerReport && topItemsByMetric) {
            const metricItems = topItemsByMetric[topItemMetric];
            return Array.isArray(metricItems) ? metricItems : safeTopItems;
        }

        const rows = ownerReport && Array.isArray(ownerReport.by_item)
            ? ownerReport.by_item.map((item) => ({
                  name: item.name,
                  unit: item.unit,
                  orders_count: item.orders_count,
                  total_qty: item.qty,
                  total_revenue: item.revenue,
                  total_margin: item.is_cost_complete
                      ? item.estimated_gross_profit
                      : null,
                  margin_pct: item.is_cost_complete
                      ? item.estimated_gross_margin_pct
                      : null,
              }))
            : [...safeTopItems];

        if (topItemMetric === "margin") {
            return rows
                .filter((item) => item.total_margin !== null)
                .sort((a, b) => (b.total_margin ?? 0) - (a.total_margin ?? 0))
                .slice(0, 8);
        }
        const metric = topItemMetric === "qty" ? "total_qty" : "total_revenue";
        return rows.sort((a, b) => b[metric] - a[metric]).slice(0, 8);
    }, [ownerReport, safeTopItems, topItemsByMetric, topItemMetric]);

    const submitMarketPrice = (e: FormEvent) => {
        e.preventDefault();
        priceForm.post("/admin/market-prices", {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => priceForm.setData("reason", ""),
        });
    };

    const submitExpense = (e: FormEvent) => {
        e.preventDefault();
        expenseForm.post("/admin/expenses", {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                expenseForm.setData((prev) => ({
                    ...prev,
                    description: "",
                    amount: "",
                }));
            },
        });
    };

    const complete =
        summary.is_cost_complete !== false &&
        ownerReport?.business.is_cost_complete !== false;
    const correction = formatInvoiceAdjustment(summary.invoice_adjustment);
    const operatingProfit =
        summary.operating_profit === undefined
            ? summary.net_profit
            : summary.operating_profit;
    const operatingMargin =
        summary.operating_margin_pct === undefined
            ? summary.net_margin_pct
            : summary.operating_margin_pct;
    const alertMeta = activeTrend ? ALERT_META[activeTrend.margin_alert] : null;
    const todayLabel = today
        ? formatCompactDate(today)
        : app.operationalDateShort;
    const operationalPeriodFull =
        app.operationalPeriodFull ??
        app.operationalPeriodLabel ??
        "bulan berjalan";
    const periodLabel = formatPeriodMonth(period);

    const heroRevenue = heroMetrics?.revenue ?? summary.total_revenue;
    const heroProfit: number | null =
        heroMetrics?.profit !== undefined
            ? heroMetrics.profit
            : (operatingProfit ?? null);
    const heroReceivables =
        heroMetrics?.receivables_total ??
        summary.period_end_receivables_total ??
        0;
    const heroReceivablesCount =
        heroMetrics?.receivables_count ??
        summary.period_end_receivables_count ??
        0;
    const heroCashIn = heroMetrics?.cash_in_total ?? summary.cash_in_total ?? 0;

    const trendPoints = Array.isArray(dailyTrend?.points)
        ? dailyTrend.points
        : [];
    const revenueSparkPoints = useMemo(
        () =>
            trendPoints.map((pt) => ({
                label: pt.label,
                date: pt.date,
                value: pt.revenue,
                meta: `${pt.nota_final_count} nota`,
            })),
        [trendPoints],
    );
    const profitSparkPoints = useMemo(
        () =>
            trendPoints.map((pt) => ({
                label: pt.label,
                date: pt.date,
                value: selectedCustomerId
                    ? (pt.gross_profit ?? 0)
                    : (pt.net_profit ?? pt.gross_profit ?? 0),
                meta: pt.source === "snapshot" ? "Snapshot" : "Live",
            })),
        [trendPoints, selectedCustomerId],
    );
    const notaSparkPoints = useMemo(
        () =>
            trendPoints.map((pt) => ({
                label: pt.label,
                date: pt.date,
                value: pt.nota_final_count,
                meta: `${pt.po_incoming_count} PO masuk`,
            })),
        [trendPoints],
    );

    const selectedHospitalName = useMemo(() => {
        if (!comparisonCustomerId) return "Semua Rumah Sakit";
        return (
            safeComparisonCustomers.find(
                (c) => String(c.id) === comparisonCustomerId,
            )?.name ?? "Semua Rumah Sakit"
        );
    }, [comparisonCustomerId, safeComparisonCustomers]);

    const heroScopeLabel = selectedCustomerId
        ? selectedHospitalName
        : "Semua Rumah Sakit";
    const filteredOrderCount = useMemo(
        () =>
            selectedCustomerId
                ? trendPoints.reduce(
                      (sum, pt) => sum + (pt.nota_final_count ?? 0),
                      0,
                  )
                : summary.order_count,
        [selectedCustomerId, trendPoints, summary.order_count],
    );
    const selectedGrossMarginPct =
        selectedCustomerId && heroProfit !== null && heroRevenue > 0
            ? (heroProfit / heroRevenue) * 100
            : null;

    const filteredReviewQueue = useMemo(() => {
        if (!comparisonCustomerId) return safeReviewQueue;
        const target = safeComparisonCustomers.find(
            (c) => String(c.id) === comparisonCustomerId,
        )?.name;
        if (!target) return safeReviewQueue;
        return safeReviewQueue.filter((item) => item.customer_name === target);
    }, [safeReviewQueue, comparisonCustomerId, safeComparisonCustomers]);

    return (
        <ErpLayout title={canViewProfit ? "Beranda Pemilik" : "Beranda Admin"}>
            <PageHeader
                title={canViewProfit ? "Beranda Pemilik" : "Beranda Admin"}
                subtitle={
                    canViewProfit
                        ? `Ringkasan omzet, estimasi laba, dan antrean PO aktif — ${heroScopeLabel}.`
                        : `Ringkasan omzet, tagihan aktif, dan antrean operasional — ${heroScopeLabel}.`
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2.5">
                        <label className="sr-only" htmlFor="dashboard-rs-filter">
                            Filter Rumah Sakit
                        </label>
                        <select
                            id="dashboard-rs-filter"
                            value={comparisonCustomerId}
                            onChange={(e) =>
                                applyDashboardFilters(period, e.target.value)
                            }
                            className={`${FORM_INPUT_CLASS} h-10 w-full max-w-full rounded-full text-xs font-medium sm:w-auto sm:min-w-[190px]`}
                        >
                            <option value="">Semua Rumah Sakit</option>
                            {safeComparisonCustomers.map((c) => (
                                <option key={c.id} value={String(c.id)}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                        <MonthInput
                            key={period}
                            id="header-report-period"
                            name="header_period"
                            defaultValue={period}
                            contextLabel="Bulan laporan"
                            aria-label="Pilih bulan laporan"
                            onChange={(nextPeriod) => {
                                if (nextPeriod) {
                                    applyDashboardFilters(
                                        nextPeriod,
                                        comparisonCustomerId,
                                    );
                                }
                            }}
                            className="[&_select]:h-10 [&_select]:rounded-full [&_select]:py-1 [&_select]:pl-3 [&_select]:pr-8 [&_select]:text-xs"
                        />
                        <Button
                            href="/order-intakes"
                            routeName="order-intakes.index"
                            variant="primary"
                            size="sm"
                            className="h-10 rounded-full px-4"
                        >
                            <Icon name="plus" className="h-4 w-4" />
                            <span>Buat PO</span>
                        </Button>
                    </div>
                }
            />

            <div className="mb-4">
                <ErrorSummary
                    errors={{
                        ...errors,
                        ...priceForm.errors,
                        ...expenseForm.errors,
                    }}
                />
            </div>

            {(() => {
                const poPerluTinjauCount =
                    adminFlowCounts?.po_masuk ?? summary.pending_intakes;
                const belanjaHariIniCount =
                    adminFlowCounts?.belanja ??
                    summary.today_shopping_orders_count ??
                    0;
                const timbangCount =
                    adminFlowCounts?.timbang ??
                    summary.active_fulfillment_count ??
                    0;
                const notaHariIniCount = adminFlowCounts?.nota ?? 0;
                const invoiceBulanBerjalanCount = adminFlowCounts?.invoice ?? 0;
                const overdueIntakesCount = summary.overdue_intakes_count ?? 0;
                const overdueOrdersCount = summary.overdue_orders_count ?? 0;
                const hasOverdueWork =
                    overdueIntakesCount > 0 || overdueOrdersCount > 0;
                const hospitalRows = ownerReport?.by_hospital ?? [];
                const activeHospitalsCount =
                    summary.active_customers_count ?? 0;
                const transactingHospitalsCount =
                    summary.transacting_customers_count ?? hospitalRows.length;
                const selectedAllocations =
                    selectedHospital && ownerReport
                        ? getHospitalAllocations(
                              selectedHospital,
                              ownerReport.by_item,
                          )
                        : [];
                const selectedHospitalCorrection = selectedHospital
                    ? formatInvoiceAdjustment(
                          selectedHospital.invoice_adjustment,
                      )
                    : null;
                const priorityCards = buildFlowTabs(
                    todayLabel,
                    app.operationalPeriod,
                    operationalPeriodFull,
                    undefined,
                    canAccessWarehouse,
                ).map((step) => {
                    switch (step.key) {
                        case "po_masuk":
                            return {
                                ...step,
                                count: poPerluTinjauCount,
                                countClass:
                                    poPerluTinjauCount > 0
                                        ? "text-warning-text"
                                        : "text-ink",
                            };
                        case "belanja":
                            return {
                                ...step,
                                count: belanjaHariIniCount,
                                countClass:
                                    belanjaHariIniCount > 0
                                        ? "text-primary"
                                        : "text-ink",
                            };
                        case "timbang":
                            return {
                                ...step,
                                count: timbangCount,
                                countClass: "text-ink",
                            };
                        case "nota":
                            return {
                                ...step,
                                count: notaHariIniCount,
                                countClass:
                                    notaHariIniCount > 0
                                        ? "text-secondary"
                                        : "text-ink",
                            };
                        case "invoice":
                            return {
                                ...step,
                                count: invoiceBulanBerjalanCount,
                                countClass:
                                    invoiceBulanBerjalanCount > 0
                                        ? "text-primary-dark"
                                        : "text-ink",
                            };
                    }
                });

                return (
                    <>
                        {/* ZONA 1: 2 HERO CARDS (OMZET + LABA / PIUTANG) DENGAN GRAFIK TREN RINGAN */}
                        <section
                            aria-label={`Ringkasan utama ${periodLabel}`}
                            className="mb-5 grid gap-4 lg:grid-cols-2"
                        >
                            {/* Hero Card 1: Omzet */}
                            <article className="bento-card flex min-w-0 flex-col justify-between gap-4 p-5">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                                            {`Omzet · ${periodLabel}`}
                                        </p>
                                        <p className="mt-1.5 break-words text-2xl font-bold tracking-tight text-ink tabular-nums sm:text-3xl">
                                            {formatRupiah(heroRevenue)}
                                        </p>
                                        <p className="mt-1 break-words text-xs text-muted tabular-nums">
                                            {`${filteredOrderCount} nota selesai · ${heroScopeLabel}`}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 flex-col items-end gap-1">
                                        <Badge variant="info">Omzet</Badge>
                                        {dailyTrend &&
                                            dailyTrend.snapshot_days_count > 0 && (
                                                <span className="text-xs text-muted">
                                                    {`${dailyTrend.snapshot_days_count} hr snapshot`}
                                                </span>
                                            )}
                                    </div>
                                </div>
                                <MiniSparkline
                                    points={revenueSparkPoints}
                                    color="#93000B"
                                    ariaLabel={`Grafik tren omzet harian ${periodLabel} — ${heroScopeLabel}`}
                                    formatValue={(v) => formatRupiah(v)}
                                    formatYAxis={(v) => formatCompactRp(v)}
                                    xAxisLabel="Tgl"
                                />
                            </article>

                            {/* Hero Card 2: Laba (Super Admin) atau Tagihan & Piutang (Admin Operasional) */}
                            {canViewProfit ? (
                                <article className="bento-card flex min-w-0 flex-col justify-between gap-4 p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0 flex-1">
                                            <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                                                {selectedCustomerId
                                                    ? `Estimasi Laba Kotor RS · ${periodLabel}`
                                                    : `Estimasi Laba Bersih · ${periodLabel}`}
                                            </p>
                                            <p
                                                className={`mt-1.5 break-words text-2xl font-bold tracking-tight tabular-nums sm:text-3xl ${
                                                    heroProfit !== null &&
                                                    heroProfit < 0
                                                        ? "text-danger-text"
                                                        : "text-mas-green-dark"
                                                }`}
                                            >
                                                {complete &&
                                                heroProfit !== null &&
                                                heroProfit !== undefined
                                                    ? formatRupiah(heroProfit)
                                                    : "Belum lengkap"}
                                            </p>
                                            <p className="mt-1 break-words text-xs text-muted tabular-nums">
                                                {complete &&
                                                heroProfit !== null &&
                                                heroProfit !== undefined
                                                    ? selectedCustomerId
                                                        ? `${selectedGrossMarginPct !== null ? `Margin kotor ${formatPercent(selectedGrossMarginPct)}` : "Laba kotor"} · ${heroScopeLabel} (tanpa beban global)`
                                                        : operatingMargin !== null &&
                                                            operatingMargin !== undefined
                                                          ? `Margin ${formatPercent(operatingMargin)} · Biaya lain ${formatRupiah(summary.total_expenses ?? 0)}`
                                                          : "Lengkapi harga beli pada nota belanja agar estimasi laba tampil penuh"
                                                    : "Lengkapi harga beli pada nota belanja agar estimasi laba tampil penuh"}
                                            </p>
                                        </div>
                                        <Badge
                                            className="shrink-0"
                                            variant={
                                                complete
                                                    ? heroProfit !== null &&
                                                      heroProfit < 0
                                                        ? "danger"
                                                        : "success"
                                                    : "warning"
                                            }
                                        >
                                            {complete ? "Laba" : "Belum lengkap"}
                                        </Badge>
                                    </div>
                                    <MiniSparkline
                                        points={profitSparkPoints}
                                        color={
                                            heroProfit !== null && heroProfit < 0
                                                ? "#B91C1C"
                                                : "#15803D"
                                        }
                                        ariaLabel={`Grafik tren laba harian ${periodLabel} — ${heroScopeLabel}`}
                                        formatValue={(v) => formatRupiah(v)}
                                        formatYAxis={(v) => formatCompactRp(v)}
                                        xAxisLabel="Tgl"
                                    />
                                </article>
                            ) : (
                                <article className="bento-card flex min-w-0 flex-col justify-between gap-4 p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0 flex-1">
                                            <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                                                {selectedCustomerId
                                                    ? `Tagihan & Piutang Aktif (Semua RS) · ${periodLabel}`
                                                    : `Tagihan & Piutang Aktif · ${periodLabel}`}
                                            </p>
                                            <p className="mt-1.5 break-words text-2xl font-bold tracking-tight text-ink tabular-nums sm:text-3xl">
                                                {formatRupiah(heroReceivables)}
                                            </p>
                                            <p className="mt-1 break-words text-xs text-muted tabular-nums">
                                                {selectedCustomerId
                                                    ? `${heroReceivablesCount} invoice terbuka (total seluruh RS) · Kas masuk ${formatRupiah(heroCashIn)}`
                                                    : `${heroReceivablesCount} invoice terbuka · Kas masuk ${formatRupiah(heroCashIn)}`}
                                            </p>
                                        </div>
                                        <Badge variant="neutral" className="shrink-0">Piutang</Badge>
                                    </div>
                                    <MiniSparkline
                                        points={notaSparkPoints}
                                        color="#15803D"
                                        ariaLabel={`Grafik jumlah nota harian ${periodLabel} — ${heroScopeLabel}`}
                                        formatValue={(v) => `${v} nota`}
                                        formatYAxis={(v) => String(Math.round(v))}
                                        xAxisLabel="Tgl"
                                        emptyText={
                                            selectedCustomerId
                                                ? `Belum ada nota selesai ${heroScopeLabel} pada periode ini`
                                                : "Belum ada nota selesai pada periode ini"
                                        }
                                    />
                                </article>
                            )}
                        </section>

                        {/* STRIP 4 HITUNGAN OPERASIONAL RINGKAS */}
                        <nav
                            aria-label="Tahap operasional hari ini"
                            className="mb-5"
                        >
                            <ol
                                className={`grid grid-cols-2 gap-3 ${
                                    priorityCards.length <= 3
                                        ? "lg:grid-cols-3"
                                        : "lg:grid-cols-4"
                                }`}
                            >
                                {priorityCards.map((card, index) => (
                                    <li key={card.key} className="flex min-w-0">
                                        <AppLink
                                            href={card.href}
                                            routeName={card.routeName}
                                            title={card.scopeTitle}
                                            data-dashboard-flow-card={card.key}
                                            className={`bento-interactive group flex h-full w-full min-w-0 items-center justify-between gap-3 rounded-card border px-4 py-3.5 shadow-card hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                index === 0
                                                    ? "border-primary/30 bg-primary-soft/65"
                                                    : "border-ink/[0.06] bg-surface-bright"
                                            }`}
                                        >
                                            <div className="min-w-0">
                                                <span className="block truncate text-xs font-semibold text-muted">
                                                    {card.label}
                                                </span>
                                                <span
                                                    data-flow-count={card.key}
                                                    className={`mt-1 block text-2xl font-bold leading-none tabular-nums ${card.countClass}`}
                                                >
                                                    {card.count}
                                                </span>
                                            </div>
                                            <Icon
                                                name="arrow-right"
                                                className="h-4 w-4 shrink-0 text-muted transition-transform group-hover:translate-x-0.5 group-hover:text-primary"
                                            />
                                        </AppLink>
                                    </li>
                                ))}
                            </ol>
                        </nav>

                        {hasOverdueWork && (
                            <Alert
                                role="status"
                                className="mb-5 rounded-card border-danger-border bg-white text-danger-text shadow-card"
                            >
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <AlertTitle>
                                            Ada pekerjaan melewati jadwal kirim
                                        </AlertTitle>
                                        <AlertDescription>
                                            <p>
                                                {overdueIntakesCount > 0 &&
                                                    `${overdueIntakesCount} PO masuk melewati jadwal kirim`}
                                                {overdueIntakesCount > 0 &&
                                                overdueOrdersCount > 0
                                                    ? " · "
                                                    : ""}
                                                {overdueOrdersCount > 0 &&
                                                    `${overdueOrdersCount} pesanan terjadwal sebelumnya belum terkirim`}
                                            </p>
                                        </AlertDescription>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2 sm:shrink-0">
                                        {overdueIntakesCount > 0 && (
                                            <AppLink
                                                href="/order-intakes?status=needs_review&overdue=1"
                                                routeName="order-intakes.index"
                                                className="inline-flex min-h-9 items-center rounded-[20px] border border-danger-border bg-white px-4 py-1.5 text-sm font-semibold text-danger-text transition-colors hover:bg-danger-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                            >
                                                Buka PO Terlambat
                                            </AppLink>
                                        )}
                                        {canAccessWarehouse &&
                                            overdueOrdersCount > 0 && (
                                                <AppLink
                                                    href="/shopping-list?overdue=1"
                                                    routeName="shopping-list.index"
                                                    className="inline-flex min-h-9 items-center rounded-[20px] border border-danger-border bg-white px-4 py-1.5 text-sm font-semibold text-danger-text transition-colors hover:bg-danger-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                                >
                                                    Lihat Belanja Terlambat
                                                </AppLink>
                                            )}
                                    </div>
                                </div>
                            </Alert>
                        )}

                        {/* DAFTAR PO & PEKERJAAN AKTIF (LANGSUNG DI BAWAH HERO CARDS) */}
                        <section
                            aria-labelledby="review-queue-heading"
                            className="bento-card mb-6 min-w-0 p-4 sm:p-5"
                        >
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                                <div className="flex min-w-0 flex-wrap items-center gap-2">
                                    <h2
                                        id="review-queue-heading"
                                        className="text-base font-bold text-ink"
                                    >
                                        Daftar PO &amp; Pekerjaan Aktif
                                    </h2>
                                    <div
                                        role="group"
                                        aria-label="Pilih tampilan daftar PO"
                                        className="inline-flex max-w-full flex-wrap rounded-2xl border border-outline bg-canvas p-0.5 text-xs sm:rounded-full"
                                    >
                                        <button
                                            type="button"
                                            aria-pressed={poQueueTab === "review"}
                                            onClick={() =>
                                                setPoQueueTab("review")
                                            }
                                            className={`rounded-full px-3 py-1 font-semibold transition-colors ${
                                                poQueueTab === "review"
                                                    ? "bg-primary text-white"
                                                    : "text-muted hover:text-ink"
                                            }`}
                                        >
                                            {`PO Perlu Tinjau (${comparisonCustomerId ? filteredReviewQueue.length : poPerluTinjauCount})`}
                                        </button>
                                        <button
                                            type="button"
                                            aria-pressed={poQueueTab === "active"}
                                            onClick={() =>
                                                setPoQueueTab("active")
                                            }
                                            className={`rounded-full px-3 py-1 font-semibold transition-colors ${
                                                poQueueTab === "active"
                                                    ? "bg-primary text-white"
                                                    : "text-muted hover:text-ink"
                                            }`}
                                        >
                                            {canAccessWarehouse
                                                ? `Belanja, Packing & Nota (${safeActiveOrders.length})`
                                                : `Pesanan & Nota Aktif (${safeActiveOrders.length})`}
                                        </button>
                                    </div>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <AppLink
                                        href="/order-intakes?status=needs_review"
                                        routeName="order-intakes.index"
                                        className="inline-flex min-h-8 items-center rounded-full border border-outline bg-white px-3.5 text-xs font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                    >
                                        Semua PO Masuk
                                    </AppLink>
                                    {canAccessWarehouse ? (
                                        <AppLink
                                            href="/shopping-list"
                                            routeName="shopping-list.index"
                                            className="inline-flex min-h-8 items-center rounded-full border border-outline bg-white px-3.5 text-xs font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                        >
                                            Buka Belanja &amp; Packing
                                        </AppLink>
                                    ) : (
                                        <AppLink
                                            href="/supply-orders?tab=nota"
                                            routeName="supply-orders.index"
                                            className="inline-flex min-h-8 items-center rounded-full border border-outline bg-white px-3.5 text-xs font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                        >
                                            Buka Nota Harian
                                        </AppLink>
                                    )}
                                </div>
                            </div>

                            {poQueueTab === "review" ? (
                                <div className="overflow-hidden rounded-xl border border-ink/[0.07] bg-surface-bright">
                                    {filteredReviewQueue.length < poPerluTinjauCount && (
                                        <p className="border-b border-line bg-surface-low px-4 py-2 text-xs text-muted">
                                            {comparisonCustomerId
                                                ? `Menampilkan ${filteredReviewQueue.length} PO ${selectedHospitalName} dari ${safeReviewQueue.length} antrean prioritas (${poPerluTinjauCount} total seluruh RS).`
                                                : `Menampilkan ${filteredReviewQueue.length} prioritas teratas dari ${poPerluTinjauCount} PO menunggu tinjau.`}
                                        </p>
                                    )}
                                    {filteredReviewQueue.length === 0 ? (
                                        <p className="px-4 py-6 text-center text-xs text-muted">
                                            Tidak ada PO yang menunggu ditinjau
                                            saat ini.
                                        </p>
                                    ) : (
                                        <div
                                            role="region"
                                            aria-labelledby="review-queue-heading"
                                            tabIndex={0}
                                            className="overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                        >
                                            <table className="w-full min-w-[660px] text-left text-xs">
                                                <thead className="border-b border-line bg-surface-low text-muted">
                                                    <tr>
                                                        {[
                                                            "Rumah Sakit",
                                                            "Nomor PO",
                                                            "Peruntukan",
                                                            "Jadwal Kirim",
                                                        ].map((title) => (
                                                            <th
                                                                key={title}
                                                                scope="col"
                                                                className="px-4 py-3 font-medium"
                                                            >
                                                                {title}
                                                            </th>
                                                        ))}
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-3 text-right font-medium"
                                                        >
                                                            Aksi
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-line">
                                                    {filteredReviewQueue.map(
                                                        (item, index) => {
                                                            const date =
                                                                item.delivery_date;
                                                            const isOverdue =
                                                                Boolean(
                                                                    date &&
                                                                    today &&
                                                                    date < today,
                                                                );
                                                            const isToday =
                                                                Boolean(
                                                                    date &&
                                                                    today &&
                                                                    date === today,
                                                                );

                                                            return (
                                                                <tr
                                                                    key={item.id}
                                                                    className="hover:bg-[#F8FAFC]"
                                                                >
                                                                    <td className="px-4 py-3 text-[13px] font-semibold text-ink">
                                                                        {
                                                                            item.customer_name
                                                                        }
                                                                    </td>
                                                                    <td className="px-4 py-3 text-ink">
                                                                        <div className="flex flex-wrap items-center gap-2">
                                                                            <span className="font-mono">
                                                                                {
                                                                                    item.po_number
                                                                                }
                                                                            </span>
                                                                            {item.is_new && (
                                                                                <Badge variant="info">
                                                                                    Baru
                                                                                    Hari
                                                                                    Ini
                                                                                </Badge>
                                                                            )}
                                                                        </div>
                                                                        {item.external_po_number &&
                                                                            item.external_po_number !==
                                                                                item.po_number && (
                                                                                <p className="text-[11px] text-muted">{`Ref: ${item.external_po_number}`}</p>
                                                                            )}
                                                                    </td>
                                                                    <td className="px-4 py-3 text-muted">
                                                                        {item.nota_category ||
                                                                            "Umum"}
                                                                    </td>
                                                                    <td className="whitespace-nowrap px-4 py-3 tabular-nums">
                                                                        {date ? (
                                                                            <span className="inline-flex items-center gap-2">
                                                                                {formatCompactDate(
                                                                                    date,
                                                                                )}
                                                                                {isOverdue && (
                                                                                    <span className="inline-flex items-center gap-1 rounded-full bg-red-50 px-2 py-0.5 font-semibold text-red-800">
                                                                                        <Icon
                                                                                            name="clock"
                                                                                            className="h-3 w-3"
                                                                                        />
                                                                                        Terlewat
                                                                                    </span>
                                                                                )}
                                                                                {isToday && (
                                                                                    <Badge variant="warning">
                                                                                        Hari
                                                                                        Ini
                                                                                    </Badge>
                                                                                )}
                                                                            </span>
                                                                        ) : (
                                                                            <span className="text-muted">
                                                                                Belum
                                                                                dijadwalkan
                                                                            </span>
                                                                        )}
                                                                    </td>
                                                                    <td className="px-4 py-3 text-right">
                                                                        <AppLink
                                                                            href={
                                                                                item.review_url
                                                                            }
                                                                            routeName="order-intakes.review"
                                                                            className={`inline-flex min-h-8 items-center rounded-full border px-4 font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 ${
                                                                                index ===
                                                                                0
                                                                                    ? "border-primary bg-primary text-white hover:bg-primary-dark"
                                                                                    : "border-outline bg-white text-ink hover:bg-canvas"
                                                                            }`}
                                                                        >
                                                                            Tinjau
                                                                            PO
                                                                        </AppLink>
                                                                    </td>
                                                                </tr>
                                                            );
                                                        },
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>
                            ) : (
                                <div className="overflow-hidden rounded-2xl border border-line bg-white">
                                    {safeActiveOrders.length === 0 ? (
                                        <p className="px-4 py-6 text-center text-xs text-muted">
                                            Belum ada pesanan aktif atau nota
                                            selesai hari ini.
                                        </p>
                                    ) : (
                                        <div
                                            role="region"
                                            aria-label="Pesanan aktif dan nota hari ini"
                                            tabIndex={0}
                                            className="overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                        >
                                            <table className="w-full min-w-[680px] text-left text-xs">
                                                <thead className="border-b border-line bg-surface-low text-muted">
                                                    <tr>
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-3 font-medium"
                                                        >
                                                            Rumah Sakit
                                                        </th>
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-3 font-medium"
                                                        >
                                                            PO / Nota
                                                        </th>
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-3 font-medium"
                                                        >
                                                            Peruntukan
                                                        </th>
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-3 font-medium"
                                                        >
                                                            Jadwal Kirim
                                                        </th>
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-3 font-medium"
                                                        >
                                                            Status
                                                        </th>
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-3 text-right font-medium"
                                                        >
                                                            Tagihan
                                                        </th>
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-3 text-right font-medium"
                                                        >
                                                            Aksi
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-line">
                                                    {safeActiveOrders.map((o) => {
                                                        const isDone =
                                                            o.status ===
                                                            "delivered";
                                                        return (
                                                            <tr
                                                                key={o.id}
                                                                className="hover:bg-surface-low/65"
                                                            >
                                                                <td className="px-4 py-3 text-[13px] font-semibold text-ink">
                                                                    {
                                                                        o.customer_name
                                                                    }
                                                                </td>
                                                                <td className="px-4 py-3 font-mono text-ink">
                                                                    {o.external_po_number ||
                                                                        o.order_number}
                                                                    {o.nota_number && (
                                                                        <p className="text-xs text-muted">
                                                                            {
                                                                                o.nota_number
                                                                            }
                                                                        </p>
                                                                    )}
                                                                </td>
                                                                <td className="px-4 py-3 text-muted">
                                                                    {o.nota_category ||
                                                                        "Umum"}
                                                                </td>
                                                                <td className="whitespace-nowrap px-4 py-3 tabular-nums">
                                                                    {formatCompactDate(
                                                                        o.delivery_date,
                                                                    )}
                                                                </td>
                                                                <td className="px-4 py-3">
                                                                    <Badge
                                                                        variant={
                                                                            isDone
                                                                                ? "success"
                                                                                : o.status ===
                                                                                    "preparing"
                                                                                  ? "info"
                                                                                  : "warning"
                                                                        }
                                                                    >
                                                                        {isDone
                                                                            ? "Nota Final"
                                                                            : o.status ===
                                                                                "preparing"
                                                                              ? "Draf Packing"
                                                                              : "Siap Belanja"}
                                                                    </Badge>
                                                                </td>
                                                                <td className="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-ink">
                                                                    {formatRupiah(
                                                                        o.total_sell_amount,
                                                                    )}
                                                                </td>
                                                                <td className="px-4 py-3 text-right">
                                                                    {isDone || !canAccessWarehouse ? (
                                                                        <AppLink
                                                                            href={
                                                                                o.nota_url
                                                                            }
                                                                            routeName="supply-orders.show"
                                                                            className="inline-flex min-h-8 items-center rounded-full border border-outline bg-white px-3.5 font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                                                        >
                                                                            {isDone
                                                                                ? "Lihat Nota"
                                                                                : "Lihat Pesanan"}
                                                                        </AppLink>
                                                                    ) : (
                                                                        <AppLink
                                                                            href={
                                                                                o.shopping_url ?? '/shopping-list'
                                                                            }
                                                                            routeName="shopping-list.index"
                                                                            className="inline-flex min-h-8 items-center rounded-full border border-primary bg-primary px-3.5 font-semibold text-white hover:bg-primary-dark"
                                                                        >
                                                                            Belanja
                                                                            &amp;
                                                                            Packing
                                                                        </AppLink>
                                                                    )}
                                                                </td>
                                                            </tr>
                                                        );
                                                    })}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>
                            )}
                        </section>

                        {/* ZONA 2: ANALITIK LENGKAP, MARGIN & BIAYA LAIN (KHUSUS SUPER ADMIN / COLLAPSIBLE) */}
                        {canViewProfit && (
                        <details
                            open={isMarginPage}
                            className="bento-card group mb-6 min-w-0 max-w-full overflow-hidden"
                        >
                            <summary className="flex cursor-pointer list-none flex-wrap items-center justify-between gap-3 px-4 py-4 hover:bg-surface-low/70 sm:px-5 [&::-webkit-details-marker]:hidden">
                                <div className="flex min-w-0 flex-1 items-center gap-3">
                                    <span className="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-line bg-surface-low text-muted transition-transform duration-150 group-open:rotate-90 group-open:border-primary/30 group-open:bg-primary/10 group-open:text-primary">
                                        <Icon name="chevron-right" className="h-4 w-4" />
                                    </span>
                                    <div className="min-w-0">
                                        <h2 className="break-words text-sm font-bold text-ink">
                                            Analitik Lengkap, Perbandingan Harga &amp; Biaya Lain
                                        </h2>
                                        <p className="break-words text-xs text-muted">
                                            Buka rincian HPP, margin per RS, tren harga pasar, dan pencatatan biaya operasional bulanan.
                                        </p>
                                    </div>
                                </div>
                                <Badge variant="neutral" className="shrink-0">{periodLabel}</Badge>
                            </summary>
                            <div className="min-w-0 border-t border-line p-4 sm:p-5">
                        <section
                            aria-label={`Ringkasan laporan periode ${periodLabel}`}
                            className="mb-6 min-w-0 space-y-4"
                        >
                            <div className="flex min-w-0 flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                                <div className="min-w-0">
                                    <h2 className="text-xl font-bold text-ink">
                                        Metrik Laporan &amp; Analitik
                                    </h2>
                                    <p className="text-xs text-muted">
                                        Dihitung berdasarkan realisasi
                                        pengiriman selesai pada bulan laporan
                                        terpilih.
                                    </p>
                                </div>

                                <div className="flex min-w-0 max-w-full flex-wrap items-center gap-3">
                                    <search aria-label="Periode laporan" className="min-w-0 max-w-full">
                                        <form
                                            action="/admin/margin"
                                            method="get"
                                            onSubmit={(event) => {
                                                event.preventDefault();
                                                const nextPeriod = String(
                                                    new FormData(
                                                        event.currentTarget,
                                                    ).get("period"),
                                                );
                                                applyDashboardFilters(
                                                    nextPeriod,
                                                    comparisonCustomerId,
                                                );
                                            }}
                                            className="flex min-w-0 max-w-full flex-wrap items-center gap-3"
                                        >
                                            <span
                                                id="period-label"
                                                className="sr-only"
                                            >
                                                Periode laporan
                                            </span>
                                            <MonthInput
                                                key={period}
                                                id="report-period"
                                                name="period"
                                                defaultValue={period}
                                                required
                                                contextLabel="Bulan laporan"
                                                aria-labelledby="period-label"
                                                className="[&_select]:h-9 [&_select]:rounded-full [&_select]:py-1 [&_select]:pl-3 [&_select]:pr-8 [&_select]:text-xs"
                                            />
                                            <Button
                                                type="submit"
                                                className="h-9 rounded-full px-5"
                                            >
                                                Terapkan
                                            </Button>
                                        </form>
                                    </search>

                                    <AppLink
                                        href={`/monthly-invoices?billing_period=${period}`}
                                        routeName="monthly-invoices.index"
                                        className="inline-flex h-9 items-center gap-2 rounded-full border border-outline bg-white px-4 text-xs font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                    >
                                        <Icon
                                            name="clipboard"
                                            className="h-3.5 w-3.5 text-emerald-700"
                                        />
                                        <span>Nota Siap Ditagih</span>
                                        <span className="rounded-full bg-emerald-50 px-2 py-0.5 tabular-nums text-emerald-800">
                                            {summary.unbilled_notas}
                                        </span>
                                    </AppLink>
                                </div>
                            </div>

                            {!complete && (
                                <div
                                    role="status"
                                    className="flex items-start gap-3 rounded-2xl border border-stone-300 bg-[#F3F0EA] px-5 py-3.5 text-xs"
                                >
                                    <Icon
                                        name="info"
                                        className="mt-0.5 h-4 w-4 shrink-0 text-stone-600"
                                    />
                                    <div>
                                        <p className="font-bold text-ink">
                                            Komponen biaya belum lengkap
                                        </p>
                                        <p className="text-stone-700">
                                            {`Terdapat ${summary.incomplete_lines_count ?? 0} baris pengiriman (${formatRupiah(summary.incomplete_revenue ?? 0)}) pada ${periodLabel} tanpa harga beli lengkap. Estimasi HPP, laba kotor, dan margin ditahan agar angka tidak menyesatkan.`}
                                        </p>
                                    </div>
                                </div>
                            )}

                            {/* Penelusuran Omzet & Margin per RS */}
                            <div className="bento-card min-w-0 p-4 sm:p-5">
                                <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                                    <div className="min-w-0">
                                        <h3 className="text-base font-bold text-ink">
                                            {`Penelusuran per Rumah Sakit`}
                                        </h3>
                                        <p className="text-xs text-muted">
                                            Pilih rumah sakit untuk menelusuri
                                            penjualan barang, PO, nota,
                                            pembelian sumber, dan koreksi
                                            invoice.
                                        </p>
                                    </div>
                                    <span className="text-xs font-semibold text-muted tabular-nums">
                                        {`${transactingHospitalsCount} RS bertransaksi`}
                                    </span>
                                </div>

                                {hospitalRows.length === 0 ? (
                                    <p className="rounded-xl border border-dashed border-line p-6 text-center text-xs text-muted">
                                        {`Belum ada pengiriman rumah sakit pada periode ${periodLabel}.`}
                                    </p>
                                ) : (
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                        {hospitalRows.map((rs) => {
                                            const isSelected =
                                                selectedHospitalId ===
                                                rs.customer_id;
                                            return (
                                                <button
                                                    key={rs.customer_id}
                                                    type="button"
                                                    aria-expanded={isSelected}
                                                    onClick={() =>
                                                        selectHospital(rs, {
                                                            toggle: true,
                                                            scroll: true,
                                                        })
                                                    }
                                                    className={`bento-interactive flex w-full min-w-0 flex-col justify-between rounded-xl border p-4 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                        isSelected
                                                            ? "border-primary bg-white shadow-card ring-2 ring-primary/15"
                                                            : "border-ink/[0.06] bg-surface-low shadow-well hover:border-primary/40 hover:bg-white"
                                                    }`}
                                                >
                                                    <div className="flex w-full min-w-0 flex-wrap items-start justify-between gap-2">
                                                        <div className="min-w-0 flex-1">
                                                            <p className="break-words text-sm font-bold text-ink">
                                                                {
                                                                    rs.customer_name
                                                                }
                                                            </p>
                                                            <p className="mt-0.5 break-words text-xs text-muted">
                                                                {`${rs.city || "-"} · ${rs.orders_count} pengiriman`}
                                                            </p>
                                                        </div>
                                                        <HospitalMarginBadge
                                                            complete={
                                                                rs.is_cost_complete
                                                            }
                                                            pct={
                                                                rs.estimated_gross_margin_pct
                                                            }
                                                        />
                                                    </div>

                                                    <div className="mt-3 flex w-full min-w-0 flex-wrap items-baseline justify-between gap-2 border-t border-line pt-2.5 text-xs tabular-nums">
                                                        <div className="min-w-0">
                                                            <span className="block text-xs text-muted">
                                                                {formatInvoiceAdjustment(
                                                                    rs.invoice_adjustment,
                                                                )
                                                                    ? "Omzet Terkoreksi"
                                                                    : "Omzet"}
                                                            </span>
                                                            <span className="break-words text-sm font-bold text-primary">
                                                                {formatRupiah(
                                                                    rs.revenue,
                                                                )}
                                                            </span>
                                                            {formatInvoiceAdjustment(
                                                                rs.invoice_adjustment,
                                                            ) && (
                                                                <span className="block break-words text-xs text-muted">
                                                                    {`Bruto ${formatRupiah(rs.gross_revenue ?? rs.revenue - (rs.invoice_adjustment ?? 0))} · Koreksi ${formatInvoiceAdjustment(rs.invoice_adjustment)}`}
                                                                </span>
                                                            )}
                                                        </div>
                                                        <div className="min-w-0 text-left sm:text-right">
                                                            <span className="block text-xs text-muted">
                                                                Est. Laba Kotor
                                                            </span>
                                                            <span className="break-words font-semibold text-ink">
                                                                {!rs.is_cost_complete
                                                                    ? "Belum lengkap"
                                                                    : rs.estimated_gross_profit ===
                                                                        null
                                                                      ? "Tidak tersedia"
                                                                      : formatRupiah(
                                                                            rs.estimated_gross_profit,
                                                                        )}
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div className="mt-2.5 flex w-full items-center justify-between border-t border-ink/[0.05] pt-2 text-xs font-semibold">
                                                        <span
                                                            className={
                                                                isSelected
                                                                    ? "text-primary"
                                                                    : "text-muted"
                                                            }
                                                        >
                                                            {isSelected
                                                                ? "Detail sedang dibuka"
                                                                : "Lihat detail di bawah"}
                                                        </span>
                                                        <Icon
                                                            name={
                                                                isSelected
                                                                    ? "chevron-down"
                                                                    : "chevron-right"
                                                            }
                                                            className={`h-3.5 w-3.5 ${
                                                                isSelected
                                                                    ? "text-primary"
                                                                    : "text-muted"
                                                            }`}
                                                        />
                                                    </div>
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}

                                {selectedHospital && (
                                    <section
                                        ref={hospitalPanelRef}
                                        data-hospital-inline-panel="true"
                                        aria-label={`Rincian ${selectedHospital.customer_name}`}
                                        className="mt-5 rounded-card border border-primary/25 bg-white p-4 shadow-bento sm:p-5"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3 border-b border-line pb-4">
                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h4 className="text-base font-bold text-ink">
                                                        {`${selectedHospital.customer_name} · ${periodLabel}`}
                                                    </h4>
                                                    <HospitalMarginBadge
                                                        complete={
                                                            selectedHospital.is_cost_complete
                                                        }
                                                        pct={
                                                            selectedHospital.estimated_gross_margin_pct
                                                        }
                                                    />
                                                </div>
                                                <p className="mt-1 text-xs text-muted">
                                                    {`${selectedHospital.orders_count} pengiriman pada ${periodLabel} dengan `}
                                                    {selectedHospitalCorrection
                                                        ? `omzet terkoreksi ${formatRupiah(selectedHospital.revenue)} (bruto ${formatRupiah(selectedHospital.gross_revenue ?? selectedHospital.revenue - (selectedHospital.invoice_adjustment ?? 0))}, koreksi ${selectedHospitalCorrection}).`
                                                        : `omzet ${formatRupiah(selectedHospital.revenue)}.`}
                                                    {!selectedHospital.is_cost_complete &&
                                                        ` Biaya belum lengkap untuk ${selectedHospital.incomplete_lines_count} baris.`}
                                                    {` ${TAX_STATUS_NOTICE}`}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    href={`/monthly-invoices?customer_id=${selectedHospital.customer_id}&billing_period=${period}`}
                                                    routeName="monthly-invoices.index"
                                                >
                                                    Buka Invoice RS
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        selectHospital(null)
                                                    }
                                                >
                                                    Tutup Detail
                                                </Button>
                                            </div>
                                        </div>

                                        <dl className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                            <div className="surface-well min-w-0 p-3.5">
                                                <dt className="text-xs font-semibold uppercase tracking-wider text-muted">
                                                    {selectedHospitalCorrection
                                                        ? "Omzet Terkoreksi"
                                                        : "Omzet RS"}
                                                </dt>
                                                <dd className="mt-1.5 text-lg font-bold text-primary tabular-nums">
                                                    {formatRupiah(
                                                        selectedHospital.revenue,
                                                    )}
                                                </dd>
                                                <dd className="mt-0.5 text-xs text-muted tabular-nums">
                                                    {selectedHospitalCorrection
                                                        ? `Bruto ${formatRupiah(selectedHospital.gross_revenue ?? selectedHospital.revenue - (selectedHospital.invoice_adjustment ?? 0))} · ${selectedHospitalCorrection}`
                                                        : `${selectedHospital.orders_count} pengiriman selesai`}
                                                </dd>
                                            </div>
                                            <div className="surface-well min-w-0 p-3.5">
                                                <dt className="text-xs font-semibold uppercase tracking-wider text-muted">
                                                    Estimasi HPP RS
                                                </dt>
                                                <dd className="mt-1.5 text-lg font-bold text-ink tabular-nums">
                                                    {selectedHospital.is_cost_complete &&
                                                    selectedHospital.estimated_cogs !==
                                                        null
                                                        ? formatRupiah(
                                                              selectedHospital.estimated_cogs,
                                                          )
                                                        : "Belum lengkap"}
                                                </dd>
                                                <dd className="mt-0.5 text-xs text-muted">
                                                    {selectedHospital.is_cost_complete
                                                        ? "Alokasi fisik & nota beli"
                                                        : `${selectedHospital.incomplete_lines_count} baris tanpa harga beli`}
                                                </dd>
                                            </div>
                                            <div className="surface-well min-w-0 p-3.5">
                                                <dt className="text-xs font-semibold uppercase tracking-wider text-muted">
                                                    Est. Laba Kotor RS
                                                </dt>
                                                <dd
                                                    className={`mt-1.5 text-lg font-bold tabular-nums ${
                                                        selectedHospital.estimated_gross_profit !==
                                                            null &&
                                                        selectedHospital.estimated_gross_profit <
                                                            0
                                                            ? "text-danger-text"
                                                            : "text-mas-green-dark"
                                                    }`}
                                                >
                                                    {selectedHospital.is_cost_complete &&
                                                    selectedHospital.estimated_gross_profit !==
                                                        null
                                                        ? formatRupiah(
                                                              selectedHospital.estimated_gross_profit,
                                                          )
                                                        : "Belum lengkap"}
                                                </dd>
                                                <dd className="mt-0.5 text-xs text-muted tabular-nums">
                                                    {selectedHospital.is_cost_complete &&
                                                    selectedHospital.estimated_gross_margin_pct !==
                                                        null
                                                        ? `Margin kotor ${formatPercent(selectedHospital.estimated_gross_margin_pct)}`
                                                        : "Menunggu kelengkapan HPP"}
                                                </dd>
                                            </div>
                                            <div className="surface-well min-w-0 p-3.5">
                                                <dt className="text-xs font-semibold uppercase tracking-wider text-muted">
                                                    Cakupan Dokumen
                                                </dt>
                                                <dd className="mt-1.5 text-lg font-bold text-ink tabular-nums">
                                                    {`${selectedHospital.items.length} barang`}
                                                </dd>
                                                <dd className="mt-0.5 text-xs text-muted tabular-nums">
                                                    {`${selectedHospital.notas.length} nota · ${selectedAllocations.length} sumber beli`}
                                                </dd>
                                            </div>
                                        </dl>

                                        <div className="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-4">
                                            <div
                                                role="tablist"
                                                aria-label="Bagian rincian rumah sakit"
                                                className="inline-flex max-w-full flex-wrap rounded-2xl border border-line bg-surface-low p-1 text-xs sm:rounded-full"
                                            >
                                                {(
                                                    [
                                                        [
                                                            "items",
                                                            `Rincian Barang (${selectedHospital.items.length})`,
                                                        ],
                                                        [
                                                            "notas",
                                                            `Jejak Nota (${selectedHospital.notas.length})`,
                                                        ],
                                                        [
                                                            "sources",
                                                            `Sumber Beli & Koreksi (${selectedAllocations.length + (selectedHospital.purchase_sources?.length ?? 0) + (selectedHospital.invoice_corrections?.length ?? 0)})`,
                                                        ],
                                                    ] as Array<[ReportDetailSection, string]>
                                                ).map(([tabKey, tabLabel]) => (
                                                    <button
                                                        key={tabKey}
                                                        role="tab"
                                                        type="button"
                                                        aria-selected={
                                                            hospitalDetailTab ===
                                                            tabKey
                                                        }
                                                        onClick={() =>
                                                            setHospitalDetailTab(
                                                                tabKey,
                                                            )
                                                        }
                                                        className={`min-h-8 rounded-full px-3 py-1 font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                            hospitalDetailTab ===
                                                            tabKey
                                                                ? "bg-primary text-white shadow-sm"
                                                                : "text-muted hover:text-ink"
                                                        }`}
                                                    >
                                                        {tabLabel}
                                                    </button>
                                                ))}
                                            </div>
                                        </div>

                                        <ReportDetails
                                            row={selectedHospital}
                                            hospitalAllocations={
                                                selectedAllocations
                                            }
                                            sections={[hospitalDetailTab]}
                                            showSpacingTop={false}
                                        />
                                    </section>
                                )}
                            </div>

                            {/* Kartu Metrik Laporan Terkonsolidasi (Tanpa Duplikasi Omzet) */}
                            <div className="space-y-2.5">
                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                    <h3 className="text-sm font-bold text-ink">
                                        {`Rekap Konsolidasi Seluruh RS · ${periodLabel}`}
                                    </h3>
                                    <span className="text-xs text-muted">
                                        Total agregat usaha bulan laporan
                                    </span>
                                </div>
                                <dl className="grid min-w-0 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                                <div className="bento-card min-w-0 p-4">
                                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">
                                        Mitra Rumah Sakit
                                    </dt>
                                    <dd className="mt-2 flex flex-wrap items-baseline justify-between gap-2 tabular-nums">
                                        <div>
                                            <span className="text-xl font-bold text-primary">
                                                {transactingHospitalsCount}
                                            </span>
                                            <span className="ml-1 text-xs font-medium text-ink">
                                                bertransaksi
                                            </span>
                                        </div>
                                        <span className="text-xs text-muted">{`dari ${activeHospitalsCount} RS aktif`}</span>
                                    </dd>
                                    <dd className="mt-1 break-words text-xs text-muted">
                                        {`RS aktif vs RS dengan pengiriman selesai ${periodLabel}`}
                                    </dd>
                                </div>

                                <div className="bento-card min-w-0 p-4">
                                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">
                                        {`Omzet · ${periodLabel}`}
                                    </dt>
                                    <dd className="mt-2 break-words text-xl font-bold text-primary tabular-nums">
                                        {formatRupiah(summary.total_revenue)}
                                    </dd>
                                    <dd className="mt-1 break-words text-xs text-muted tabular-nums">
                                        {correction
                                            ? `${summary.order_count} nota · Bruto ${formatRupiah(summary.gross_revenue ?? summary.total_revenue - (summary.invoice_adjustment ?? 0))} · Koreksi ${correction}`
                                            : `${summary.order_count} nota terkirim`}
                                    </dd>
                                </div>

                                <div className="bento-card min-w-0 p-4">
                                    <dt
                                        className="text-xs font-semibold uppercase tracking-wider text-muted"
                                        title="HPP: Harga Pokok Penjualan"
                                    >
                                        Estimasi HPP
                                    </dt>
                                    <dd className="mt-2 break-words text-xl font-bold text-ink tabular-nums">
                                        {complete && summary.total_cogs != null
                                            ? formatRupiah(summary.total_cogs)
                                            : "Belum lengkap"}
                                    </dd>
                                    <dd className="mt-1 break-words text-xs text-muted tabular-nums">
                                        {complete
                                            ? "Berdasarkan penerimaan terverifikasi"
                                            : `Tercatat sebagian: ${formatRupiah(summary.known_cogs ?? 0)}`}
                                    </dd>
                                </div>

                                <div className="bento-card min-w-0 p-4">
                                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">
                                        Estimasi Laba Kotor (Rp)
                                    </dt>
                                    <dd
                                        className={`mt-2 break-words text-xl font-bold tabular-nums ${summary.gross_profit != null && summary.gross_profit < 0 ? "text-danger-text" : "text-mas-green-dark"}`}
                                    >
                                        {complete &&
                                        summary.gross_profit != null
                                            ? formatRupiah(summary.gross_profit)
                                            : "Belum lengkap"}
                                    </dd>
                                    <dd className="mt-1 break-words text-xs text-muted tabular-nums">
                                        {`Est. Laba Op: ${complete && operatingProfit != null ? formatRupiah(operatingProfit) : "Belum lengkap"}`}
                                    </dd>
                                </div>

                                <div className="bento-card min-w-0 p-4">
                                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">
                                        Estimasi Margin (%)
                                    </dt>
                                    <dd
                                        className={`mt-2 break-words text-xl font-bold tabular-nums ${summary.gross_margin_pct != null && summary.gross_margin_pct < 0 ? "text-danger-text" : "text-ink"}`}
                                    >
                                        {!complete
                                            ? "Belum lengkap"
                                            : summary.gross_margin_pct != null
                                              ? formatPercent(
                                                    summary.gross_margin_pct,
                                                )
                                              : "Tidak tersedia"}
                                    </dd>
                                    <dd className="mt-1 text-xs text-muted tabular-nums">
                                        {`Margin operasional: ${!complete ? "Belum lengkap" : operatingMargin != null ? formatPercent(operatingMargin) : "Tidak tersedia"}`}
                                    </dd>
                                </div>
                                </dl>
                            </div>

                            <p className="text-xs font-medium text-muted">
                                {TAX_STATUS_NOTICE}
                            </p>
                        </section>

            <div className="mb-6 flex min-w-0 max-w-full flex-wrap items-center justify-between gap-3 border-b border-line pb-3">
                <div
                    role="tablist"
                    aria-label="Bagian beranda margin dan analitik"
                    className="flex max-w-full flex-nowrap items-center gap-1 overflow-x-auto scroll-px-1 rounded-full border border-line bg-[#F1F3F8] p-1 [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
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
                                aria-controls={
                                    selected
                                        ? `dashboard-panel-${tab.id}`
                                        : undefined
                                }
                                tabIndex={selected ? 0 : -1}
                                onClick={() => setActiveSection(tab.id)}
                                onKeyDown={(e) =>
                                    handleSectionKeyDown(e, index)
                                }
                                className={`min-h-8 shrink-0 whitespace-nowrap rounded-full px-4 text-[13px] font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                    selected
                                        ? "bg-white text-ink shadow-sm"
                                        : "text-muted hover:text-ink"
                                }`}
                            >
                                {tab.label}
                            </button>
                        );
                    })}
                </div>

            </div>

            {activeSection === "finance" && (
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
                        />
                    )}
                    <div className="mb-4 mt-6 flex w-full min-w-0 max-w-full flex-wrap items-center justify-end gap-2.5">
                        <label
                            htmlFor="comparison-customer"
                            className="text-xs font-semibold text-muted"
                        >
                            Pilih RS Pembanding
                        </label>
                        <select
                            id="comparison-customer"
                            value={comparisonCustomerId}
                            onChange={(e) =>
                                applyDashboardFilters(period, e.target.value)
                            }
                            className="h-9 w-full max-w-full rounded-full border border-outline bg-white py-1 pl-3.5 pr-9 text-xs font-medium text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 sm:w-auto sm:max-w-[240px]"
                        >
                            <option value="">Harga Umum (Global)</option>
                            {safeComparisonCustomers.map((rs) => (
                                <option key={rs.id} value={String(rs.id)}>
                                    {rs.name}
                                </option>
                            ))}
                        </select>
                    </div>
                    {/* Baris 2: BI #1 — Tren Kenaikan Harga Beli vs Harga Jual */}
                    <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
                        <div className="bento-card flex min-w-0 flex-col justify-between p-5 lg:col-span-7">
                            <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div className="min-w-0 flex-1">
                                    <h2 className="text-sm font-bold text-ink">
                                        Tren Harga Beli vs Kontrak
                                    </h2>
                                    <p className="mt-0.5 text-xs text-muted">
                                        {`Harga beli dari nota terverifikasi hingga ${formatPeriodMonth(period)}.`}
                                        {activeTrend?.latest_price_date && (
                                            <span>
                                                {` · Tercatat ${formatCompactDate(activeTrend.latest_price_date)}`}
                                                {activeTrend.is_carry_over
                                                    ? ` (harga terakhir sebelum ${formatPeriodMonth(period)})`
                                                    : ""}
                                            </span>
                                        )}
                                        {activeTrend?.margin_alert ===
                                            "ambiguous_price" &&
                                            " · Beberapa harga pada hari yang sama"}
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
                                                    className={`text-xs font-bold tabular-nums ${alertMeta ? SPREAD_COLORS[alertMeta.variant] : "text-muted"}`}
                                                >
                                                    {activeTrend.spread_rp ===
                                                    null
                                                        ? "—"
                                                        : activeTrend.spread_pct !==
                                                            null
                                                          ? `${formatRupiah(activeTrend.spread_rp)} (${formatPercent(activeTrend.spread_pct)})`
                                                          : formatRupiah(
                                                                activeTrend.spread_rp,
                                                            )}
                                                </p>
                                            </div>
                                        )}
                                        {safeMarketTrend.length > 0 && (
                                            <select
                                                aria-label="Pilih komoditas tren harga"
                                                value={
                                                    activeTrend?.ingredient_id ??
                                                    ""
                                                }
                                                onChange={(e) =>
                                                    setSelectedCommodityId(
                                                        Number(e.target.value),
                                                    )
                                                }
                                                className="w-full max-w-full rounded-full border border-outline bg-white px-3.5 py-1.5 text-xs font-medium text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 sm:w-auto sm:max-w-[220px]"
                                            >
                                                {safeMarketTrend.map(
                                                    (item) => (
                                                        <option
                                                            key={
                                                                item.ingredient_id
                                                            }
                                                            value={
                                                                item.ingredient_id
                                                            }
                                                        >
                                                            {item.name}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        )}
                                    </div>
                                    {(alertMeta ||
                                        activeTrend?.price_source_label) && (
                                        <div className="flex flex-wrap items-center justify-start gap-1.5 sm:justify-end">
                                            {alertMeta && (
                                                <Badge
                                                    variant={alertMeta.variant}
                                                >
                                                    {alertMeta.label}
                                                </Badge>
                                            )}
                                            {activeTrend?.price_source_label && (
                                                <Badge
                                                    variant={
                                                        activeTrend.price_source ===
                                                        "purchase_receipt"
                                                            ? "info"
                                                            : "warning"
                                                    }
                                                >
                                                    {
                                                        activeTrend.price_source_label
                                                    }
                                                </Badge>
                                            )}
                                        </div>
                                    )}
                                </div>
                            </div>

                            {!activeTrend ||
                            !Array.isArray(activeTrend.points) ||
                            activeTrend.points.length === 0 ? (
                                <div className="flex h-[235px] items-center justify-center rounded-lg border border-dashed border-line px-4 text-center text-xs text-muted">
                                    {`Belum ada data pembelian terverifikasi hingga ${formatPeriodMonth(period)}.`}
                                </div>
                            ) : (
                                <div className="relative h-[270px] w-full min-w-0 flex-1 overflow-hidden">
                                    <ChartCanvas
                                        config={trendLineConfig}
                                        ariaLabel={`Grafik tren ${activeTrend.price_source_label ?? "harga beli"} dibanding harga kontrak untuk ${activeTrend.name}`}
                                    />
                                </div>
                            )}
                        </div>

                        <div className="bento-card min-w-0 max-w-full p-4 sm:p-5 lg:col-span-5">
                            <div className="mb-3 flex items-center justify-between gap-2">
                                <div className="min-w-0">
                                    <h2 className="text-sm font-bold text-ink">
                                        Harga Jual vs Beli
                                    </h2>
                                    <p className="text-xs text-muted">
                                        {`Harga terakhir hingga ${formatPeriodMonth(period)} dari nota terverifikasi.`}
                                    </p>
                                </div>
                            </div>
                            {safePriceComparisonChart.labels.length === 0 ||
                            (safePriceComparisonChart.buyPrices.every(
                                (p) => p === null,
                            ) &&
                                safePriceComparisonChart.sellPrices.every(
                                    (p) => p === null,
                                )) ? (
                                <div className="flex h-[310px] items-center justify-center rounded-lg border border-dashed border-line px-4 text-center text-xs text-muted">
                                    {`Belum ada data pembelian terverifikasi hingga ${formatPeriodMonth(period)}.`}
                                </div>
                            ) : (
                                (() => {
                                    const maxPrice = Math.max(
                                        1,
                                        ...safePriceComparisonChart.sellPrices.map(
                                            (v) => v ?? 0,
                                        ),
                                        ...safePriceComparisonChart.buyPrices.map(
                                            (v) => v ?? 0,
                                        ),
                                    );
                                    const visibleLabels =
                                        safePriceComparisonChart.labels.slice(
                                            0,
                                            6,
                                        );
                                    const activeIdx =
                                        hoveredPriceIdx !== null &&
                                        hoveredPriceIdx < visibleLabels.length
                                            ? hoveredPriceIdx
                                            : null;
                                    const activeLabel =
                                        activeIdx !== null
                                            ? visibleLabels[activeIdx]
                                            : null;
                                    const activeSell =
                                        activeIdx !== null
                                            ? safePriceComparisonChart
                                                  .sellPrices[activeIdx]
                                            : null;
                                    const activeBuy =
                                        activeIdx !== null
                                            ? safePriceComparisonChart
                                                  .buyPrices[activeIdx]
                                            : null;
                                    const activeDiff =
                                        activeSell !== null &&
                                        activeBuy !== null
                                            ? activeSell - activeBuy
                                            : null;

                                    return (
                                        <div className="flex flex-col justify-between gap-3">
                                            <div
                                                aria-live="polite"
                                                className={`surface-well flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-xs tabular-nums transition-colors ${
                                                    activeLabel
                                                        ? "border-ink/[0.1] bg-surface-low text-ink"
                                                        : "text-muted"
                                                }`}
                                            >
                                                {activeLabel ? (
                                                    <>
                                                        <span className="min-w-0 truncate font-semibold text-ink">
                                                            {activeLabel}
                                                        </span>
                                                        <span className="flex flex-wrap items-center gap-2">
                                                            <span>{`Kontrak ${activeSell === null ? "—" : formatRupiah(activeSell)}`}</span>
                                                            <span>·</span>
                                                            <span>{`Beli ${activeBuy === null ? "—" : formatRupiah(activeBuy)}`}</span>
                                                            {activeDiff !==
                                                                null && (
                                                                <span
                                                                    className={`font-semibold ${
                                                                        activeDiff <
                                                                        0
                                                                            ? "text-danger-text"
                                                                            : "text-mas-green-dark"
                                                                    }`}
                                                                >
                                                                    {`(${formatRupiah(activeDiff, { signed: true })})`}
                                                                </span>
                                                            )}
                                                        </span>
                                                    </>
                                                ) : (
                                                    <span>
                                                        Arahkan pointer ke barang
                                                        untuk lihat selisih
                                                        kontrak vs beli
                                                    </span>
                                                )}
                                            </div>

                                            <div
                                                className="space-y-2.5"
                                                onMouseLeave={() =>
                                                    setHoveredPriceIdx(null)
                                                }
                                            >
                                                {visibleLabels.map(
                                                    (label, idx) => {
                                                        const sell =
                                                            safePriceComparisonChart
                                                                .sellPrices[
                                                                idx
                                                            ];
                                                        const buy =
                                                            safePriceComparisonChart
                                                                .buyPrices[idx];
                                                        const sellWidth =
                                                            sell !== null &&
                                                            sell > 0
                                                                ? Math.max(
                                                                      4,
                                                                      Math.round(
                                                                          (sell /
                                                                              maxPrice) *
                                                                              100,
                                                                      ),
                                                                  )
                                                                : 0;
                                                        const buyWidth =
                                                            buy !== null &&
                                                            buy > 0
                                                                ? Math.max(
                                                                      4,
                                                                      Math.round(
                                                                          (buy /
                                                                              maxPrice) *
                                                                              100,
                                                                      ),
                                                                  )
                                                                : 0;
                                                        const sellText =
                                                            sell === null
                                                                ? "Belum tersedia"
                                                                : formatCompactRp(
                                                                      sell,
                                                                  );
                                                        const buyText =
                                                            buy === null
                                                                ? "Belum ada data"
                                                                : formatCompactRp(
                                                                      buy,
                                                                  );
                                                        const isHovered =
                                                            activeIdx === idx;

                                                        return (
                                                            <div
                                                                key={label}
                                                                onMouseEnter={() =>
                                                                    setHoveredPriceIdx(
                                                                        idx,
                                                                    )
                                                                }
                                                                onClick={() =>
                                                                    setHoveredPriceIdx(
                                                                        idx,
                                                                    )
                                                                }
                                                                className={`cursor-pointer space-y-1.5 rounded-lg p-1.5 transition-colors ${
                                                                    isHovered
                                                                        ? "bg-surface-low ring-1 ring-ink/[0.08]"
                                                                        : "hover:bg-surface-low/65"
                                                                }`}
                                                            >
                                                                <div className="flex min-w-0 flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-xs">
                                                                    <span className="min-w-0 truncate font-medium text-ink">
                                                                        {label}
                                                                    </span>
                                                                    <span className="break-words text-muted tabular-nums">
                                                                        {`${sellText} vs ${buyText}`}
                                                                    </span>
                                                                </div>
                                                                <div className="space-y-1">
                                                                    {sell !==
                                                                        null && (
                                                                        <div className="h-2 w-full overflow-hidden rounded-full bg-surface-low/60">
                                                                            <div
                                                                                className="h-full rounded-full bg-primary transition-all"
                                                                                style={{
                                                                                    width: `${sellWidth}%`,
                                                                                }}
                                                                            />
                                                                        </div>
                                                                    )}
                                                                    {buy !==
                                                                        null && (
                                                                        <div className="h-2 w-full overflow-hidden rounded-full bg-surface-low/60">
                                                                            <div
                                                                                className="h-full rounded-full bg-[#46574D] transition-all"
                                                                                style={{
                                                                                    width: `${buyWidth}%`,
                                                                                }}
                                                                            />
                                                                        </div>
                                                                    )}
                                                                </div>
                                                            </div>
                                                        );
                                                    },
                                                )}
                                            </div>

                                            <div className="flex flex-wrap items-center justify-start gap-x-5 gap-y-2 border-t border-line pt-3 text-xs text-muted">
                                                <span className="inline-flex items-center gap-2">
                                                    <span className="h-2.5 w-2.5 rounded-full bg-primary" />
                                                    Harga Kontrak RS
                                                </span>
                                                <span className="inline-flex items-center gap-2">
                                                    <span className="h-2.5 w-2.5 rounded-full bg-[#46574D]" />
                                                    Harga Beli Nota
                                                </span>
                                            </div>
                                        </div>
                                    );
                                })()
                            )}
                        </div>
                    </div>

                    {/* Baris 3: BI #2 — Perbandingan Margin per Rumah Sakit */}
                    <div className="mb-6 grid min-w-0 grid-cols-1 gap-6 lg:grid-cols-12">
                        <div className="bento-card flex min-w-0 max-w-full flex-col justify-between p-4 sm:p-5 lg:col-span-7">
                            <div className="mb-3 flex items-center justify-between gap-2">
                                <div className="min-w-0">
                                    <h2 className="text-sm font-bold text-ink">
                                        Omzet, HPP &amp; Laba Kotor per RS
                                    </h2>
                                    <p className="text-xs text-muted">
                                        Performa penjualan dan estimasi laba
                                        kotor (Rp) tiap rumah sakit periode{" "}
                                        {formatPeriodMonth(period)}.
                                    </p>
                                </div>
                            </div>
                            {safeRevenueByHospital.length === 0 ? (
                                <div className="flex h-[260px] items-center justify-center rounded-lg border border-dashed border-line text-xs text-muted">
                                    Belum ada transaksi pengiriman rumah sakit
                                    pada periode {formatPeriodMonth(period)}.
                                </div>
                            ) : (
                                <div className="relative h-[310px] w-full min-w-0 flex-1 overflow-hidden">
                                    <ChartCanvas
                                        config={hospitalMarginBarConfig}
                                        ariaLabel="Grafik batang perbandingan omzet, HPP, dan estimasi laba kotor per rumah sakit"
                                    />
                                </div>
                            )}
                        </div>

                        <div className="bento-card min-w-0 max-w-full p-4 sm:p-5 lg:col-span-5">
                            <h2 className="mb-4 text-sm font-bold text-ink">
                                Kontribusi Laba Kotor &amp; Margin per RS
                            </h2>
                            <div className="max-h-[300px] space-y-3 overflow-y-auto pr-1">
                                {safeRevenueByHospital.length === 0 ? (
                                    <p className="py-10 text-center text-xs text-muted">
                                        Belum ada transaksi pada periode{" "}
                                        {formatPeriodMonth(period)}.
                                    </p>
                                ) : (
                                    safeRevenueByHospital.map((rs) => {
                                        const hasCompleteCost =
                                            rs.is_cost_complete !== false;
                                        const barWidth = Math.max(
                                            4,
                                            Math.min(
                                                100,
                                                (rs.margin_pct ?? 0) * 2.5,
                                            ),
                                        );
                                        const rsCorrection =
                                            formatInvoiceAdjustment(
                                                rs.invoice_adjustment,
                                            );
                                        return (
                                            <div
                                                key={rs.customer_id}
                                                className="surface-well min-w-0 p-3.5"
                                            >
                                                <div className="flex flex-wrap items-start justify-between gap-2">
                                                    <div className="min-w-0 flex-1">
                                                        <p className="break-words text-xs font-bold text-ink">
                                                            {rs.customer_name}
                                                        </p>
                                                        <p className="mt-0.5 text-xs text-muted">
                                                            {rs.city} ·{" "}
                                                            {rs.orders_count}{" "}
                                                            pengiriman
                                                        </p>
                                                    </div>
                                                    <HospitalMarginBadge
                                                        complete={
                                                            hasCompleteCost
                                                        }
                                                        pct={rs.margin_pct ?? null}
                                                    />
                                                </div>
                                                {hasCompleteCost &&
                                                    (rs.margin_pct ?? 0) >
                                                        0 && (
                                                        <div className="mt-2.5 h-1.5 w-full overflow-hidden rounded-full bg-line">
                                                            <div
                                                                className="h-full rounded-full bg-mas-green transition-all"
                                                                style={{
                                                                    width: `${barWidth}%`,
                                                                }}
                                                            />
                                                        </div>
                                                    )}
                                                <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs tabular-nums">
                                                    <span className="text-muted">
                                                        Omzet:{" "}
                                                        {formatRupiah(
                                                            rs.revenue ?? rs.total_revenue ?? 0,
                                                        )}
                                                    </span>
                                                    <span className="font-semibold text-ink">
                                                        Est. Laba Kotor:{" "}
                                                        {!hasCompleteCost
                                                            ? "Belum lengkap"
                                                            : rs.margin == null
                                                              ? "Tidak tersedia"
                                                              : formatRupiah(
                                                                    rs.margin,
                                                                )}
                                                    </span>
                                                </div>
                                                {rsCorrection && (
                                                    <p className="mt-1 text-xs text-muted tabular-nums">
                                                        {`Bruto ${formatRupiah(rs.gross_revenue ?? (rs.revenue ?? rs.total_revenue ?? 0) - (rs.invoice_adjustment ?? 0))} · Koreksi ${rsCorrection}`}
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
                    <div className="mb-6 grid min-w-0 grid-cols-1 gap-6 lg:grid-cols-12">
                        <div className="bento-card flex min-w-0 max-w-full flex-col justify-between p-4 sm:p-5 lg:col-span-7">
                            <div className="mb-3 flex flex-wrap items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <h2
                                        id="top-items-title"
                                        className="text-sm font-bold text-ink"
                                    >
                                        Komoditas Terlaris &amp; Laba Kotor
                                    </h2>
                                    <p className="text-xs text-muted">
                                        Peringkat bahan makanan berdasarkan
                                        omzet kontrak, estimasi laba kotor (Rp,
                                        metode pilot), atau volume kirim.
                                    </p>
                                </div>
                                <div className="inline-flex max-w-full flex-wrap rounded-2xl border border-line bg-surface-low p-1 text-xs sm:rounded-full">
                                    {(
                                        [
                                            ["revenue", "Omzet"],
                                            ["margin", "Laba Kotor"],
                                            ["qty", "Volume"],
                                        ] as const
                                    ).map(([key, label]) => (
                                        <button
                                            key={key}
                                            type="button"
                                            onClick={() =>
                                                setTopItemMetric(key)
                                            }
                                            className={`min-h-8 focus-visible:ring-2 focus-visible:ring-primary rounded-full px-3 py-1 font-semibold transition ${
                                                topItemMetric === key
                                                    ? "bg-primary text-white shadow-sm"
                                                    : "text-muted hover:text-ink"
                                            }`}
                                        >
                                            {label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            {sortedTopItems.length === 0 ? (
                                <div className="flex h-[260px] items-center justify-center rounded-lg border border-dashed border-line text-xs text-muted">
                                    {topItemMetric === "margin"
                                        ? "Belum ada barang dengan biaya lengkap pada periode ini."
                                        : `Belum ada barang terkirim pada periode ${formatPeriodMonth(period)}.`}
                                </div>
                            ) : (
                                <>
                                    {(() => {
                                        const items = sortedTopItems.slice(
                                            0,
                                            8,
                                        );
                                        const getVal = (
                                            item: (typeof items)[number],
                                        ) =>
                                            topItemMetric === "margin"
                                                ? (item.total_margin ?? 0)
                                                : topItemMetric === "qty"
                                                  ? item.total_qty
                                                  : item.total_revenue;
                                        const maxVal = Math.max(
                                            1,
                                            ...items.map(getVal),
                                        );
                                        const hoveredItem =
                                            items.find(
                                                (it) =>
                                                    `${it.name}-${it.unit}` ===
                                                    hoveredTopItemKey,
                                            ) ?? null;

                                        return (
                                            <div className="space-y-3">
                                                <div
                                                    aria-live="polite"
                                                    className={`surface-well flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-xs tabular-nums transition-colors ${
                                                        hoveredItem
                                                            ? "border-ink/[0.1] bg-surface-low text-ink"
                                                            : "text-muted"
                                                    }`}
                                                >
                                                    {hoveredItem ? (
                                                        <>
                                                            <span className="min-w-0 truncate font-semibold text-ink">
                                                                {`${hoveredItem.name} (${hoveredItem.unit})`}
                                                            </span>
                                                            <span className="flex flex-wrap items-center gap-2">
                                                                <span>{`${formatDecimal(hoveredItem.total_qty, 1)} ${hoveredItem.unit}`}</span>
                                                                <span>·</span>
                                                                <span>{`Omzet ${formatRupiah(hoveredItem.total_revenue)}`}</span>
                                                                <span>·</span>
                                                                <span className="font-semibold text-mas-green-dark">
                                                                    {`Est. Laba ${hoveredItem.total_margin != null ? formatRupiah(hoveredItem.total_margin) : "Belum lengkap"}`}
                                                                </span>
                                                            </span>
                                                        </>
                                                    ) : (
                                                        <span>
                                                            Arahkan pointer ke
                                                            komoditas untuk
                                                            melihat volume,
                                                            omzet, &amp; estimasi
                                                            laba
                                                        </span>
                                                    )}
                                                </div>

                                                <div
                                                    className="flex flex-col gap-1.5 py-1"
                                                    onMouseLeave={() =>
                                                        setHoveredTopItemKey(
                                                            null,
                                                        )
                                                    }
                                                >
                                                    {items.map((item) => {
                                                        const itemKey = `${item.name}-${item.unit}`;
                                                        const val =
                                                            getVal(item);
                                                        const widthPct =
                                                            val > 0
                                                                ? Math.max(
                                                                      4,
                                                                      Math.round(
                                                                          (val /
                                                                              maxVal) *
                                                                              100,
                                                                      ),
                                                                  )
                                                                : 0;
                                                        const formattedVal =
                                                            topItemMetric ===
                                                            "qty"
                                                                ? `${formatDecimal(val, 1)} ${item.unit}`
                                                                : formatCompactRp(
                                                                      val,
                                                                  );
                                                        const isHovered =
                                                            hoveredTopItemKey ===
                                                            itemKey;

                                                        return (
                                                            <div
                                                                key={itemKey}
                                                                onMouseEnter={() =>
                                                                    setHoveredTopItemKey(
                                                                        itemKey,
                                                                    )
                                                                }
                                                                onClick={() =>
                                                                    setHoveredTopItemKey(
                                                                        itemKey,
                                                                    )
                                                                }
                                                                className={`flex cursor-pointer flex-col gap-1 rounded-lg px-2 py-1.5 text-xs transition-colors sm:grid sm:grid-cols-12 sm:items-center sm:gap-3 ${
                                                                    isHovered
                                                                        ? "bg-surface-low ring-1 ring-ink/[0.08]"
                                                                        : "hover:bg-surface-low/65"
                                                                }`}
                                                            >
                                                                <div className="flex min-w-0 items-center justify-between gap-2 sm:col-span-5 sm:block sm:text-right">
                                                                    <span className="min-w-0 truncate font-medium text-ink sm:font-normal">{`${item.name} (${item.unit})`}</span>
                                                                    <span className="shrink-0 font-medium text-muted tabular-nums sm:hidden">
                                                                        {
                                                                            formattedVal
                                                                        }
                                                                    </span>
                                                                </div>
                                                                <div className="h-2.5 overflow-hidden rounded-full bg-surface-low sm:col-span-4">
                                                                    <div
                                                                        className="h-full rounded-full bg-primary transition-all"
                                                                        style={{
                                                                            width: `${widthPct}%`,
                                                                        }}
                                                                    />
                                                                </div>
                                                                <span className="hidden text-right font-medium text-muted tabular-nums sm:col-span-3 sm:block">
                                                                    {
                                                                        formattedVal
                                                                    }
                                                                </span>
                                                            </div>
                                                        );
                                                    })}
                                                </div>
                                            </div>
                                        );
                                    })()}
                                    <details className="mt-4 border-t border-line pt-3">
                                        <summary className="cursor-pointer select-none text-xs font-semibold text-primary hover:underline">
                                            Lihat rincian tabel barang teratas
                                        </summary>
                                        <div
                                            role="region"
                                            tabIndex={0}
                                            aria-labelledby="top-items-title"
                                            className="mt-3 max-h-96 overflow-x-auto rounded-xl border border-line bg-white"
                                        >
                                            <table className="w-full text-left text-xs">
                                                <thead className="sticky top-0 z-10 bg-surface-low text-xs font-semibold text-muted">
                                                    <tr>
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-2.5"
                                                        >
                                                            Komoditas
                                                        </th>
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-2.5 text-right"
                                                        >
                                                            Volume
                                                        </th>
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-2.5 text-right"
                                                        >
                                                            Omzet
                                                        </th>
                                                        <th
                                                            scope="col"
                                                            className="px-4 py-2.5 text-right"
                                                        >
                                                            Est. Laba Kotor
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-line">
                                                    {sortedTopItems
                                                        .slice(0, 5)
                                                        .map((item) => (
                                                            <tr
                                                                key={`${item.name}-${item.unit}`}
                                                                className="hover:bg-[#F7FAF8]/60"
                                                            >
                                                                <td className="px-4 py-2.5 font-medium text-ink">
                                                                    {item.name}
                                                                </td>
                                                                <td className="px-4 py-2.5 text-right text-muted tabular-nums">
                                                                    {`${formatDecimal(item.total_qty, 0)} ${item.unit}`}
                                                                </td>
                                                                <td className="px-4 py-2.5 text-right font-medium text-ink tabular-nums">
                                                                    {formatRupiah(
                                                                        item.total_revenue,
                                                                    )}
                                                                </td>
                                                                <td
                                                                    className={`px-4 py-2.5 text-right font-semibold tabular-nums ${
                                                                        item.total_margin ===
                                                                        null
                                                                            ? "text-muted"
                                                                            : item.total_margin <
                                                                                0
                                                                              ? "text-[#A64446]"
                                                                              : "text-[#276C55]"
                                                                    }`}
                                                                >
                                                                    {item.total_margin ===
                                                                    null
                                                                        ? "Belum lengkap"
                                                                        : formatRupiah(
                                                                              item.total_margin,
                                                                          )}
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

                        <div className="bento-card min-w-0 max-w-full p-4 sm:p-5 lg:col-span-5">
                            <div className="mb-3 flex items-center justify-between gap-2">
                                <div className="min-w-0">
                                    <h2 className="text-sm font-bold text-ink">
                                        Rasio Akurasi &amp; Retur
                                    </h2>
                                    <p className="text-xs text-muted">
                                        Perbandingan jumlah PO dibanding aktual
                                        diterima RS.
                                    </p>
                                </div>
                            </div>

                            {!fulfillmentAnalytics || fulfillmentAnalytics.delivered_lines_count ===
                            0 ? (
                                <div className="flex h-[240px] items-center justify-center rounded-lg border border-dashed border-line text-xs text-muted">
                                    Belum ada nota berstatus terkirim pada
                                    periode {formatPeriodMonth(period)}.
                                </div>
                            ) : (
                                <FulfillmentRatioChart
                                    exactCount={
                                        fulfillmentAnalytics.exact_count
                                    }
                                    shortCount={
                                        fulfillmentAnalytics.short_return_count
                                    }
                                    overCount={fulfillmentAnalytics.over_count}
                                />
                            )}

                            <details className="mt-4 border-t border-line pt-3">
                                <summary className="flex cursor-pointer select-none items-center justify-between text-xs font-semibold text-primary hover:underline">
                                    <span>{`Catatan selisih & retur (${safeDiscrepancies.length})`}</span>
                                </summary>
                                <div className="mt-3">
                                    {!fulfillmentAnalytics || fulfillmentAnalytics.delivered_lines_count ===
                                    0 ? (
                                        <p className="rounded-xl bg-surface-low px-4 py-3 text-xs text-muted">
                                            Belum ada pengiriman terselesaikan
                                            pada periode ini sehingga belum ada
                                            catatan selisih.
                                        </p>
                                    ) : safeDiscrepancies.length === 0 ? (
                                        <p className="rounded-xl bg-[#ECF7F0] px-4 py-3 text-xs text-mas-green-dark">
                                            Seluruh baris pengiriman pada
                                            periode ini diterima 100% sesuai
                                            jumlah PO.
                                        </p>
                                    ) : (
                                        <>
                                            <div className="mb-2.5 flex justify-end">
                                                <select
                                                    aria-label="Filter status selisih"
                                                    value={discrepancyFilter}
                                                    onChange={(e) =>
                                                        setDiscrepancyFilter(
                                                            e.target.value as
                                                                | "all"
                                                                | "short_return"
                                                                | "over",
                                                        )
                                                    }
                                                    className="h-8 max-w-full rounded-full border border-outline bg-white px-3 py-1 text-xs font-medium text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                                >
                                                    <option value="all">
                                                        Semua Status
                                                    </option>
                                                    <option value="short_return">
                                                        Retur / Kurang
                                                    </option>
                                                    <option value="over">
                                                        Lebih Timbang
                                                    </option>
                                                </select>
                                            </div>
                                            <div className="space-y-2">
                                                {safeDiscrepancies
                                                    .filter(
                                                        (d) =>
                                                            discrepancyFilter ===
                                                                "all" ||
                                                            d.type ===
                                                                discrepancyFilter,
                                                    )
                                                    .slice(0, 4)
                                                    .map((d, idx) => {
                                                        const isShort =
                                                            d.type ===
                                                            "short_return";
                                                        return (
                                                            <div
                                                                key={`${d.order_id}-${d.item_name}-${idx}`}
                                                                className="surface-well flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-xs"
                                                            >
                                                                <div className="min-w-0 flex-1">
                                                                    <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
                                                                        <span
                                                                            className={`h-2 w-2 shrink-0 rounded-full ${
                                                                                isShort
                                                                                    ? "bg-[#B91C1C]"
                                                                                    : "bg-[#D97706]"
                                                                            }`}
                                                                        />
                                                                        <span className="truncate font-semibold text-ink">
                                                                            {
                                                                                d.item_name
                                                                            }
                                                                        </span>
                                                                        <span
                                                                            className={`shrink-0 text-xs font-medium ${isShort ? "text-danger-text" : "text-amber-700"}`}
                                                                        >
                                                                            {isShort
                                                                                ? "· Retur / Kurang"
                                                                                : "· Lebih Timbang"}
                                                                        </span>
                                                                    </div>
                                                                    <p className="mt-0.5 truncate pl-4 text-xs text-muted">
                                                                        {`${d.customer_name} · ${d.nota_number}`}
                                                                    </p>
                                                                </div>
                                                                <div className="shrink-0 text-right tabular-nums">
                                                                    <div
                                                                        className={`font-semibold ${isShort ? "text-danger-text" : "text-amber-700"}`}
                                                                    >
                                                                        {`${d.diff_qty > 0 ? "+" : ""}${formatDecimal(d.diff_qty, 1)} ${d.unit}`}
                                                                    </div>
                                                                    <div className="mt-0.5 text-xs text-muted">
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

            {activeSection === "operations" && (
                <section
                    id="dashboard-panel-operations"
                    role="tabpanel"
                    aria-labelledby="dashboard-tab-operations"
                >
                    {purchasePriceAnalytics && (
                        <PurchasePriceRiskPanel
                            analytics={purchasePriceAnalytics}
                        />
                    )}

                    {/* Baris 5: Panel Aksi Admin/Pemilik (Disclosure agar tab tetap ringkas) */}
                    <div className="mb-6 grid min-w-0 gap-4 lg:grid-cols-2">
                        <details
                            open={
                                priceForm.hasErrors ||
                                [
                                    "ingredient_id",
                                    "new_buy_price",
                                    "reason",
                                ].some((k) =>
                                    Boolean(
                                        (
                                            errors as Record<
                                                string,
                                                string | undefined
                                            >
                                        )[k],
                                    ),
                                )
                            }
                            className="bento-card min-w-0 max-w-full overflow-hidden"
                        >
                            <summary className="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-5 py-4 text-sm font-bold text-ink hover:bg-surface-low/70">
                                <span className="flex min-w-0 items-center gap-2">
                                    <Icon
                                        name="lock"
                                        className="h-4 w-4 shrink-0 text-primary"
                                    />
                                    <span>Catat Harga Pasar (Opsional)</span>
                                </span>
                                <Badge variant="warning" className="shrink-0">
                                    Terkunci dari Gudang
                                </Badge>
                            </summary>
                            <form
                                aria-label="Catat Harga Pasar (Opsional)"
                                method="post"
                                action="/admin/market-prices"
                                onSubmit={submitMarketPrice}
                                className="space-y-3 border-t border-line p-5"
                            >
                                <p className="text-xs text-muted">
                                    Catatan pasar bersifat opsional dan
                                    tersimpan di riwayat audit. Grafik harga
                                    beli menggunakan nota terverifikasi.
                                </p>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label
                                            htmlFor="admin-ingredient_id"
                                            className="mb-1 block text-xs font-semibold text-ink"
                                        >
                                            Komoditas / Bahan
                                        </label>
                                        <select
                                            id="admin-ingredient_id"
                                            name="ingredient_id"
                                            value={priceForm.data.ingredient_id}
                                            onChange={(e) => {
                                                const id = e.target.value;
                                                const found =
                                                    safeVolatileOptions.find(
                                                        (v) =>
                                                            String(v.id) === id,
                                                    );
                                                priceForm.setData((prev) => ({
                                                    ...prev,
                                                    ingredient_id: id,
                                                    new_buy_price: found
                                                        ? String(
                                                              found.standard_price,
                                                          )
                                                        : prev.new_buy_price,
                                                }));
                                            }}
                                            className="w-full rounded-lg border border-outline focus-visible:ring-2 focus-visible:ring-primary bg-white px-3 py-2 text-xs"
                                            required
                                        >
                                            {safeVolatileOptions.map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.name} ({item.unit}) —
                                                    Beli:{" "}
                                                    {formatRupiah(
                                                        item.standard_price,
                                                    )}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <label
                                            htmlFor="admin-new_buy_price"
                                            className="mb-1 block text-xs font-semibold text-ink"
                                        >
                                            Harga Beli Pasar Baru (Rp)
                                        </label>
                                        <input
                                            id="admin-new_buy_price"
                                            name="new_buy_price"
                                            type="number"
                                            min="0"
                                            step="1"
                                            value={priceForm.data.new_buy_price}
                                            onChange={(e) =>
                                                priceForm.setData(
                                                    "new_buy_price",
                                                    e.target.value,
                                                )
                                            }
                                            className="w-full rounded-lg border border-outline focus-visible:ring-2 focus-visible:ring-primary px-3 py-2 font-mono text-xs"
                                            required
                                        />
                                    </div>
                                </div>
                                <div>
                                    <label
                                        htmlFor="admin-reason"
                                        className="mb-1 block text-xs font-semibold text-ink"
                                    >
                                        Alasan / Sumber Pasar
                                    </label>
                                    <input
                                        id="admin-reason"
                                        name="reason"
                                        type="text"
                                        value={priceForm.data.reason}
                                        onChange={(e) =>
                                            priceForm.setData(
                                                "reason",
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Contoh: Harga ayam Pasar Gadang naik pagi ini"
                                        className="w-full rounded-lg border border-outline focus-visible:ring-2 focus-visible:ring-primary px-3 py-2 text-xs"
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={priceForm.processing}
                                >
                                    <Icon name="lock" className="h-3.5 w-3.5" />
                                    <span>
                                        Simpan Harga Beli &amp; Catat Audit
                                    </span>
                                </Button>
                            </form>
                        </details>

                        <details
                            open={
                                expenseForm.hasErrors ||
                                [
                                    "expense_date",
                                    "category",
                                    "description",
                                    "amount",
                                ].some((k) =>
                                    Boolean(
                                        (
                                            errors as Record<
                                                string,
                                                string | undefined
                                            >
                                        )[k],
                                    ),
                                )
                            }
                            className="bento-card min-w-0 max-w-full overflow-hidden"
                        >
                            <summary className="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-5 py-4 text-sm font-bold text-ink hover:bg-surface-low/70">
                                <span className="flex min-w-0 items-center gap-2">
                                    <Icon
                                        name="plus"
                                        className="h-4 w-4 shrink-0 text-primary"
                                    />
                                    <span>Catat Biaya Lain</span>
                                </span>
                                <span className="shrink-0 text-xs font-medium text-primary">
                                    Buka formulir
                                </span>
                            </summary>
                            <form
                                aria-label="Catat Biaya Lain"
                                method="post"
                                action="/admin/expenses"
                                onSubmit={submitExpense}
                                className="space-y-3 border-t border-line p-5"
                            >
                                <p className="text-xs text-muted">
                                    Ongkir, bensin, tenaga kerja, kemasan, dan
                                    pengeluaran tambahan lainnya dicatat di
                                    tingkat usaha tanpa dibagi ke tiap RS.
                                </p>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label
                                            htmlFor="admin-expense_date"
                                            className="mb-1 block text-xs font-semibold text-ink"
                                        >
                                            Tanggal
                                        </label>
                                        <DateInput
                                            id="admin-expense_date"
                                            name="expense_date"
                                            value={
                                                expenseForm.data.expense_date
                                            }
                                            onChange={(iso) =>
                                                expenseForm.setData(
                                                    "expense_date",
                                                    iso,
                                                )
                                            }
                                            className="px-3 py-2 text-xs"
                                            required
                                        />
                                    </div>
                                    <div>
                                        <label
                                            htmlFor="admin-category"
                                            className="mb-1 block text-xs font-semibold text-ink"
                                        >
                                            Kategori Beban
                                        </label>
                                        <select
                                            id="admin-category"
                                            name="category"
                                            value={expenseForm.data.category}
                                            onChange={(e) =>
                                                expenseForm.setData(
                                                    "category",
                                                    e.target.value,
                                                )
                                            }
                                            className="w-full rounded-lg border border-outline focus-visible:ring-2 focus-visible:ring-primary bg-white px-3 py-2 text-xs"
                                        >
                                            <option value="manpower">
                                                Tenaga Kerja / Sortir
                                            </option>
                                            <option value="waste">
                                                Susut / Bahan Rusak
                                            </option>
                                            <option value="transport">
                                                Armada / Pendingin
                                            </option>
                                            <option value="shipping">
                                                Ongkir / Pengiriman
                                            </option>
                                            <option value="other">
                                                Operasional Lainnya
                                            </option>
                                        </select>
                                    </div>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-3">
                                    <div className="sm:col-span-2">
                                        <label
                                            htmlFor="admin-description"
                                            className="mb-1 block text-xs font-semibold text-ink"
                                        >
                                            Keterangan
                                        </label>
                                        <input
                                            id="admin-description"
                                            name="description"
                                            type="text"
                                            value={expenseForm.data.description}
                                            onChange={(e) =>
                                                expenseForm.setData(
                                                    "description",
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Mis. Upah packing harian / BBM kirim Bali"
                                            className="w-full rounded-lg border border-outline focus-visible:ring-2 focus-visible:ring-primary px-3 py-2 text-xs"
                                            required
                                        />
                                    </div>
                                    <div>
                                        <label
                                            htmlFor="admin-amount"
                                            className="mb-1 block text-xs font-semibold text-ink"
                                        >
                                            Nominal (Rp)
                                        </label>
                                        <input
                                            id="admin-amount"
                                            name="amount"
                                            type="number"
                                            min="1"
                                            step="1"
                                            value={expenseForm.data.amount}
                                            onChange={(e) =>
                                                expenseForm.setData(
                                                    "amount",
                                                    e.target.value,
                                                )
                                            }
                                            className="w-full rounded-lg border border-outline focus-visible:ring-2 focus-visible:ring-primary px-3 py-2 font-mono text-xs"
                                            required
                                        />
                                    </div>
                                </div>
                                <Button
                                    type="submit"
                                    disabled={expenseForm.processing}
                                >
                                    <Icon name="plus" className="h-3.5 w-3.5" />
                                    <span>Simpan Biaya Lain</span>
                                </Button>
                            </form>
                        </details>
                    </div>

                    {/* Baris 6: Tabel Riwayat Audit Perubahan Harga & Daftar Beban */}
                    <div className="grid gap-6 lg:grid-cols-12">
                        <div className="bento-card min-w-0 overflow-hidden lg:col-span-7">
                            <div className="border-b border-line px-5 py-3.5">
                                <h2
                                    id="audit-title"
                                    className="text-sm font-bold text-ink"
                                >
                                    Riwayat Audit Mutasi Harga Beli &amp;
                                    Kontrak
                                </h2>
                            </div>
                            <div
                                role="region"
                                tabIndex={0}
                                aria-labelledby="audit-title"
                                className="max-h-96 overflow-x-auto"
                            >
                                <table className="w-full min-w-[540px] text-left text-xs tabular-nums">
                                    <thead className="sticky top-0 z-10 border-b border-line bg-surface-low font-semibold uppercase tracking-wider text-muted">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-4 py-2.5"
                                            >
                                                Waktu
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-2.5"
                                            >
                                                Barang
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-2.5 text-right"
                                            >
                                                Lama -&gt; Baru
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-2.5"
                                            >
                                                Pelaku &amp; Alasan
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line">
                                        {safeRecentPriceLogs.map((log) => (
                                            <tr key={log.id}>
                                                <td className="px-4 py-2.5 text-muted whitespace-nowrap">
                                                    {formatCompactDateTime(
                                                        log.recorded_at,
                                                    )}
                                                </td>
                                                <td className="px-4 py-2.5 font-semibold text-ink">
                                                    {log.ingredient_name}{" "}
                                                    <span className="font-mono text-[10px] text-muted">
                                                        ({log.unit})
                                                    </span>
                                                </td>
                                                <td className="px-4 py-2.5 text-right font-mono whitespace-nowrap">
                                                    {formatRupiah(
                                                        log.old_price,
                                                    )}{" "}
                                                    -&gt;{" "}
                                                    <span
                                                        className={
                                                            log.delta > 0
                                                                ? "font-bold text-red-600"
                                                                : "font-bold text-emerald-700"
                                                        }
                                                    >
                                                        {formatRupiah(
                                                            log.new_price,
                                                        )}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <div className="font-medium text-ink">
                                                        {log.changed_by}
                                                    </div>
                                                    <div className="text-[11px] text-muted">
                                                        {log.reason}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div className="bento-card min-w-0 overflow-hidden lg:col-span-5">
                            <div className="border-b border-line px-5 py-3.5">
                                <h2
                                    id="expense-detail-title"
                                    className="text-sm font-bold text-ink"
                                >
                                    Rincian Beban Operasional Periode{" "}
                                    {formatPeriodMonth(period)}
                                </h2>
                            </div>
                            <div
                                role="region"
                                tabIndex={0}
                                aria-labelledby="expense-detail-title"
                                className="max-h-96 overflow-x-auto"
                            >
                                <table className="w-full min-w-[460px] text-left text-xs tabular-nums">
                                    <thead className="sticky top-0 z-10 border-b border-line bg-surface-low font-semibold uppercase tracking-wider text-muted">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-4 py-2.5"
                                            >
                                                Tgl &amp; Kategori
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-2.5"
                                            >
                                                Keterangan
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-2.5 text-right"
                                            >
                                                Nominal
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line">
                                        {safeExpenses.map((exp) => (
                                            <tr key={exp.id}>
                                                <td className="px-4 py-2.5">
                                                    <div className="font-mono text-[11px] text-muted">
                                                        {formatCompactDate(
                                                            exp.expense_date,
                                                        )}
                                                    </div>
                                                    <Badge variant="neutral">
                                                        {EXPENSE_LABELS[
                                                            exp.category
                                                        ] ?? exp.category}
                                                    </Badge>
                                                </td>
                                                <td className="px-4 py-2.5 text-ink">
                                                    {exp.description}
                                                    {exp.created_by_name && (
                                                        <p className="mt-1 text-muted">
                                                            Dicatat oleh{" "}
                                                            {
                                                                exp.created_by_name
                                                            }
                                                        </p>
                                                    )}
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
                            </div>
                        </details>
                        )}
                    </>
                );
            })()}
        </ErpLayout>
    );
}

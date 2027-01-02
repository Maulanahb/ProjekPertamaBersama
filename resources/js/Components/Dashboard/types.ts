import type {
    ExpenseCategorySubtotal,
    OwnerFinancialReport,
    PurchasePriceAnalytics,
    TimeReconciliationSummary,
} from '@/types/ptmas';
import { formatRupiah } from '@/lib/units';

export interface MarketTrendPoint {
    label: string;
    date?: string;
    buy_price: number;
    contract_price: number | null;
    source?: 'purchase_receipt' | 'market_note';
    source_label?: string;
    receipt_number?: string | null;
    is_carry_over?: boolean;
}

export type MarginAlertCode =
    | 'ambiguous_price'
    | 'missing_sell_price'
    | 'zero_sell_price'
    | 'missing_buy_data'
    | 'unit_mismatch'
    | 'loss'
    | 'zero_margin'
    | 'alert'
    | 'caution'
    | 'safe';

export interface MarketTrendSeries {
    ingredient_id: number;
    name: string;
    unit: string;
    contract_price: number | null;
    start_buy_price: number | null;
    current_buy_price: number | null;
    buy_change_pct: number | null;
    spread_rp: number | null;
    spread_pct: number | null;
    margin_alert: MarginAlertCode;
    price_source?: 'purchase_receipt' | 'market_note' | 'none';
    price_source_label?: string;
    latest_price_date?: string | null;
    is_carry_over?: boolean;
    revenue?: number;
    points: MarketTrendPoint[];
    history_points?: MarketTrendPoint[];
}

export interface TopItemRow {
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

export type TopItemMetric = 'revenue' | 'margin' | 'qty';

export interface FulfillmentDiscrepancy {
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

export interface RevisionChangeSummary {
    name: string;
    unit: string;
    action: string;
    old: number;
    after: number;
    delta: number;
    difference: number;
}

export interface FulfillmentRevisionEntry {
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

export interface FulfillmentAnalytics {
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

export interface ContractComparisonMeta {
    customer_id: number | null;
    customer_name: string | null;
    source: 'customer' | 'global' | 'unavailable';
    period_id: number | null;
    starts_on: string | null;
    ends_on: string | null;
    as_of: string;
    is_fallback: boolean;
}

export interface ReviewQueueItem {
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

export interface ActiveOrderRow {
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

export interface DailyTrendPoint {
    date: string;
    label: string;
    revenue: number;
    cogs?: number;
    gross_profit?: number;
    net_profit?: number;
    other_expense?: number;
    nota_final_count: number;
    po_incoming_count: number;
    source: 'snapshot' | 'live';
}

export interface DailyTrendPayload {
    period: string;
    scope_key: string;
    snapshot_days_count: number;
    live_days_count: number;
    latest_captured_at: string | null;
    points: DailyTrendPoint[];
}

export interface HospitalRevenueRow {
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
}

export interface PriceComparisonChart {
    labels: string[];
    sellPrices: (number | null)[];
    buyPrices: (number | null)[];
    sources?: string[];
    dates?: (string | null)[];
    isCarryOver?: boolean[];
}

export interface PriceLogRow {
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
}

export interface ExpenseRow {
    id: number;
    expense_date: string;
    category: string;
    description: string;
    amount: number;
    created_by_name?: string;
}

export interface VolatileOption {
    id: number;
    name: string;
    unit: string;
    standard_price: number;
    selling_price: number | null;
}

export interface DashboardHeroMetrics {
    revenue: number;
    profit: number | null;
    cogs?: number | null;
    margin_pct?: number | null;
    is_cost_complete?: boolean;
    orders_count?: number;
    receivables_total: number;
    receivables_count: number;
    cash_in_total: number;
    cash_in_count?: number;
    pending_intakes_count?: number;
    unbilled_notas_count?: number;
}

export interface DashboardSummary {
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
    cash_in_count?: number;
    period_end_receivables_total?: number;
    period_end_receivables_count?: number;
}

export interface BiFinancePrevious {
    revenue: number;
    profit?: number | null;
    cash_in_total: number;
    receivables_total: number;
}

export interface BiFinanceAging {
    days_0_30: number;
    days_31_60: number;
    days_over_60: number;
}

export interface BiFinancePayload {
    previous_period: string;
    previous: BiFinancePrevious;
    aging: BiFinanceAging;
    dso_days: number | null;
    as_of: string;
    incomplete_lines_count?: number;
    margin_percent?: number | null;
}

export interface KpiBreakdownItem {
    id: number;
    label: string;
    sublabel: string;
    value: number | null;
    share_pct: number | null;
    is_overdue?: boolean;
    note: string | null;
    href: string;
    route_name: string;
}

export interface KpiBreakdownsMap {
    revenue?: KpiBreakdownItem[];
    profit?: KpiBreakdownItem[];
    receivables?: KpiBreakdownItem[];
    cash_in?: KpiBreakdownItem[];
}

export interface ActionQueueItem {
    id: string;
    severity: 'critical' | 'warning' | 'info';
    title: string;
    detail: string;
    age_label: string;
    owner_label: string;
    action_label: string;
    href: string;
    route_name: string;
}

export interface BiFunnelStage {
    label: string;
    count: number;
    conversion_percent: number | null;
    lead_hours: number | null;
}

export interface MonthlyTargets {
    revenue: number | null;
    margin_percent: number | null;
    cash_in: number | null;
}

export interface DeliveryQuality {
    period_label: string;
    total_delivered: number;
    on_time_count: number;
    late_count: number;
    on_time_rate_pct: number | null;
    total_lines: number;
    exact_count: number;
    short_count: number;
    over_count: number;
    exact_rate_pct: number | null;
}

export interface SpendAnalyticsCategory {
    category: string;
    total_spend: number;
    items_count: number;
    share_pct: number;
}

export interface SpendAnalytics {
    period_label: string;
    previous_period_label: string;
    current_spend: number;
    current_orders_count: number;
    previous_spend: number;
    previous_orders_count: number;
    mom_change_pct: number | null;
    overdue_count: number;
    overdue_total: number;
    due_soon_count: number;
    due_soon_total: number;
    nearest_due_date: string | null;
    nearest_due_invoice_number: string | null;
    top_categories: SpendAnalyticsCategory[];
}

export interface PtMasAdminDashboardProps {
    period: string;
    today?: string;
    canViewProfit?: boolean;
    selectedCustomerId?: number | null;
    customers?: Array<{ id: number; name: string; city?: string | null }> | null;
    expensesByCategory?: ExpenseCategorySubtotal[] | null;
    analyticsMode?: boolean;
    activeOrders?: ActiveOrderRow[] | null;
    heroMetrics?: DashboardHeroMetrics;
    biFinance?: BiFinancePayload | null;
    kpiBreakdowns?: KpiBreakdownsMap | null;
    actionQueue?: ActionQueueItem[] | null;
    biFunnel?: BiFunnelStage[] | null;
    monthlyTargets?: MonthlyTargets | null;
    dailyTrend?: DailyTrendPayload;
    timeReconciliation?: TimeReconciliationSummary | null;
    ownerReport?: OwnerFinancialReport | null;
    purchasePriceAnalytics?: PurchasePriceAnalytics | null;
    contractComparison?: ContractComparisonMeta;
    comparisonCustomers?: Array<{ id: number; name: string }> | null;
    reviewQueue?: ReviewQueueItem[] | null;
    summary: DashboardSummary;
    revenueByHospital?: HospitalRevenueRow[] | null;
    priceComparisonChart?: PriceComparisonChart | null;
    marketTrendAnalytics?: MarketTrendSeries[] | null;
    topItems?: TopItemRow[] | null;
    topItemsByMetric?: {
        revenue: TopItemRow[];
        margin: TopItemRow[];
        qty: TopItemRow[];
    } | null;
    fulfillmentAnalytics?: FulfillmentAnalytics | null;
    recentPriceLogs?: PriceLogRow[] | null;
    expenses?: ExpenseRow[] | null;
    volatileOptions?: VolatileOption[] | null;
}

export function formatCompactRp(value: number): string {
    const abs = Math.abs(value);
    if (abs >= 1_000_000) {
        return `${formatRupiah(value / 1_000_000, { decimals: 1 })} jt`;
    }
    if (abs >= 1_000) {
        return `${formatRupiah(value / 1_000, { decimals: 0 })} rb`;
    }
    return formatRupiah(value);
}

export function shortHospitalLabel(name: string, city: string): string {
    if (name.length <= 24) {
        return name;
    }
    const words = name.trim().split(/\s+/);
    let compact = '';
    for (const word of words) {
        if (city && city !== '-' && word.toLowerCase() === city.toLowerCase()) {
            break;
        }
        const candidate = compact ? `${compact} ${word}` : word;
        if (candidate.length > 18) {
            break;
        }
        compact = candidate;
    }
    const base = compact || name.slice(0, 18).trim();
    return city && city !== '-' ? `${base} (${city})` : `${base}...`;
}

export function formatLocalCalendarDate(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

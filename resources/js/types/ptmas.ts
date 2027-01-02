export interface PtMasCustomerOption {
    id: number;
    name: string;
    city?: string | null;
    nota_code?: string | null;
    nota_categories?: string[] | null;
    preferred_intake_channel?: string | null;
}

export interface OrderIntakeRow {
    id: number;
    customer_id: number;
    customer_name: string;
    customer_city?: string | null;
    source_type: 'pdf' | 'image' | 'text' | 'excel' | 'csv' | 'portal' | 'api' | string;
    parser_engine?: string | null;
    po_number?: string | null;
    external_po_number?: string | null;
    nota_category?: string | null;
    document_order_date?: string | null;
    input_date?: string | null;
    order_date?: string | null;
    delivery_date?: string | null;
    original_filename?: string | null;
    is_duplicate: boolean;
    items_count: number;
    status: 'needs_review' | 'approved' | 'rejected' | string;
    review_version?: number;
    has_review_draft?: boolean;
    supply_order_id?: number | null;
    split_orders_count?: number;
    order_number?: string | null;
    nota_number?: string | null;
    uploader_name: string;
    reviewer_name?: string | null;
    reviewed_at?: string | null;
    approver_name?: string | null;
    approved_at?: string | null;
    submitted_at?: string | null;
    created_at?: string | null;
}

export interface MatchedIntakeCandidate {
    id: number;
    name: string;
    unit: string;
    contract_price: number;
}

export interface MatchedIntakeItem {
    source_index?: number | null;
    raw_name: string;
    quantity: number;
    unit: string;
    ingredient_id: number | null;
    matched_name: string | null;
    matched_unit: string | null;
    match_status: 'exact_alias' | 'exact_master' | 'fuzzy' | 'unmatched';
    confidence: number;
    candidates: MatchedIntakeCandidate[];
    po_unit_price: number | null;
    manual_price?: number | string | null;
    save_to_contract?: boolean;
    contract_price: number;
    cost_price?: number;
    price_discrepancy: boolean;
    nota_category?: string | null;
    notes: string | null;
}

export interface CatalogSkuOption {
    id: number;
    name: string;
    unit: string;
    category?: string | null;
    contract_price: number;
}

export interface SupplyOrderSummaryRow {
    has_pending_revision: boolean;
    id: number;
    order_number: string;
    nota_number: string | null;
    nota_category?: string | null;
    has_draft_nota?: boolean;
    customer_id: number;
    customer_name: string;
    customer_city?: string | null;
    customer_phone?: string | null;
    external_po_number: string | null;
    source_type: string;
    order_date: string;
    delivery_date: string;
    realization_date?: string | null;
    status: 'pending' | 'confirmed' | 'preparing' | 'delivered' | 'cancelled' | string;
    items_count: number;
    weighed_items_count?: number;
    is_cost_complete?: boolean;
    total_sell_amount?: number;
    total_cost_amount?: number | null;
    margin_amount?: number | null;
    monthly_invoice_id?: number | null;
    invoice_number?: string | null;
}

export interface SupplyOrderItemDetail {
    sources?: {receipt_number:string;quantity:number}[];
    available_quantity?: number;
    reserved_quantity?: number;
    id: number;
    ingredient_id: number | null;
    ingredient_name: string | null;
    raw_item_name: string;
    unit: string;
    quantity: number;
    delivered_quantity: number | null;
    effective_quantity: number;
    po_unit_price?: number | null;
    unit_sell_price?: number;
    subtotal_sell?: number;
    unit_cost_price?: number | null;
    subtotal_cost?: number | null;
    is_cost_complete?: boolean;
    has_price_discrepancy?: boolean;
    notes: string | null;
}

export type MonthlyInvoiceStatus = 'draft' | 'issued' | 'sent' | 'paid';

export type BillingCandidateCategory =
    | 'eligible'
    | 'cancelled'
    | 'already_billed'
    | 'disputed'
    | 'not_delivered';

export interface MonthlyInvoiceRow {
    id: number;
    invoice_number: string;
    customer_id: number;
    customer_name: string;
    customer_city?: string | null;
    billing_period: string;
    period_start?: string;
    period_end?: string;
    period_label?: string;
    is_custom_period?: boolean;
    issue_date: string;
    due_date: string;
    payment_term_days: number;
    status: MonthlyInvoiceStatus | string;
    status_label: string;
    nota_subtotal: number;
    adjustment_amount: number;
    total_amount: number;
    nota_count: number;
    is_overdue: boolean;
    overdue_days: number;
    awaiting_payment_verification?: boolean;
    has_payment_mismatch?: boolean;
    payment_check_note?: string | null;
    paid_at?: string | null;
    paid_date?: string | null;
    paid_amount?: number | null;
    notes?: string | null;
}

export interface MonthlyInvoiceBillingSummary {
    draft_count: number;
    draft_total: number;
    receivable_count: number;
    receivable_total: number;
    overdue_count: number;
    overdue_total: number;
    awaiting_verification_count?: number;
    awaiting_verification_total?: number;
    payment_mismatch_count?: number;
    payment_mismatch_total?: number;
    paid_count: number;
    paid_total: number;
}

export interface BillingCandidateOrder {
    id: number;
    order_number: string;
    nota_number: string | null;
    nota_category?: string | null;
    external_po_number: string | null;
    intake_id: number | null;
    order_date: string;
    realization_date: string | null;
    scheduled_delivery_date: string;
    status: string;
    items_count: number;
    total_sell_amount: number;
    category: BillingCandidateCategory;
    category_label: string;
    reason: string;
    billing_dispute_reason: string | null;
    has_review_flag: boolean;
    monthly_invoice_id: number | null;
    invoice_number: string | null;
    invoice_status: string | null;
    order_url: string;
    intake_url: string | null;
}

export interface MonthlyInvoiceAuditEvent {
    type: string;
    at: string;
    actor_id?: number | null;
    actor_name: string;
    detail: string;
    delta_amount?: number;
    previous_total?: number;
    new_total?: number;
    reason?: string;
    received_amount?: number;
    expected_amount?: number;
    diff?: number;
}

export interface TimeReconciliationSummary {
    period: string;
    period_start: string;
    period_end: string;
    realized_revenue: number;
    realized_orders_count: number;
    cash_in_total: number;
    cash_in_count: number;
    period_end_receivables_total: number;
    period_end_receivables_count: number;
    period_purchases_total: number;
    period_received_total: number;
    period_purchase_difference: number;
    period_purchases_count: number;
    purchases_missing_price_count: number;
    purchases_fallback_receipt_date_count?: number;
    purchases_date_basis_note?: string | null;
    operational_expenses_total: number;
    operational_expenses_count: number;
}

export interface OwnerReportNotaTrace {
    order_id: number;
    nota_number: string;
    order_number: string;
    external_po_number: string | null;
    realization_date: string;
    order_date: string;
    qty?: number;
    unit?: string;
    customer_name?: string;
    revenue: number;
    estimated_cogs: number | null;
    estimated_gross_profit: number | null;
    is_cost_complete: boolean;
    order_url: string;
    nota_pdf_url: string | null;
    intake_url: string | null;
}

export interface OwnerReportHospitalItemBreakdown {
    item_key: string;
    ingredient_id: number | null;
    name: string;
    unit: string;
    qty: number;
    revenue: number;
    estimated_cogs: number | null;
    estimated_gross_profit: number | null;
    estimated_gross_margin_pct: number | null;
    is_cost_complete: boolean;
    incomplete_lines_count: number;
}

export interface OwnerReportInvoiceDiscrepancyOrder {
    order_id: number;
    order_number: string;
    nota_number: string;
    order_customer_id: number;
    order_customer_name: string;
    realization_date: string;
    order_url: string;
}

export interface OwnerReportInvoiceDiscrepancy {
    invoice_id: number;
    invoice_number: string;
    invoice_status: string;
    invoice_billing_period: string;
    invoice_customer_id: number;
    invoice_customer_name: string;
    adjustment_amount: number;
    total_amount: number;
    is_adjustment_applied?: boolean;
    reason_code: 'period_and_customer_mismatch' | 'period_mismatch' | 'customer_mismatch' | 'unlinked_period_invoice';
    reason_label: string;
    invoice_url: string;
    orders: OwnerReportInvoiceDiscrepancyOrder[];
}

export interface OwnerReportHeaderOnlyOrder {
    order_id: number;
    order_number: string;
    nota_number: string;
    customer_id: number;
    customer_name: string;
    realization_date: string;
    revenue: number;
    estimated_cogs: number | null;
    is_cost_complete: boolean;
    order_url: string;
}

export interface OwnerReportInvoiceCorrectionEntry {
    at: string;
    actor_name: string;
    delta_amount: number | null;
    reason: string;
}

export interface OwnerReportInvoiceCorrection {
    invoice_id: number;
    invoice_number: string;
    invoice_status: string;
    billing_period: string;
    adjustment_amount: number;
    invoice_url: string;
    entries: OwnerReportInvoiceCorrectionEntry[];
}

export interface OwnerReportHospitalRow {
    customer_id: number;
    customer_name: string;
    city: string;
    orders_count: number;
    gross_revenue?: number;
    invoice_adjustment?: number;
    revenue: number;
    estimated_cogs: number | null;
    known_cogs: number;
    estimated_gross_profit: number | null;
    estimated_gross_margin_pct: number | null;
    is_cost_complete: boolean;
    incomplete_lines_count: number;
    items: OwnerReportHospitalItemBreakdown[];
    notas: OwnerReportNotaTrace[];
    invoice_corrections?: OwnerReportInvoiceCorrection[];
    purchase_sources?: OwnerReportPurchaseSource[];
}

export interface OwnerReportItemHospitalBreakdown {
    customer_id: number;
    customer_name: string;
    city: string;
    orders_count: number;
    qty: number;
    revenue: number;
    estimated_cogs: number | null;
    estimated_gross_profit: number | null;
    estimated_gross_margin_pct: number | null;
    is_cost_complete: boolean;
    incomplete_lines_count: number;
}

export interface OwnerReportPurchaseSource {
    receipt_id: number;
    receipt_number: string;
    purchase_date?: string;
    receipt_date: string;
    supplier_name: string;
    quantity: number;
    unit: string;
    unit_price: number | null;
    receipt_url: string;
    ingredient_id?: number | null;
    item_name?: string;
}

export interface OwnerReportPhysicalAllocation {
    allocation_id: number;
    supply_order_item_id: number;
    order_id: number;
    order_number: string;
    nota_number: string;
    external_po_number: string | null;
    customer_name: string;
    receipt_id: number;
    receipt_number: string;
    purchase_date: string | null;
    receipt_date: string | null;
    supplier_name: string;
    quantity: number;
    unit: string;
    unit_price: number | null;
    receipt_url: string;
    order_url: string;
    item_name?: string;
}

export interface OwnerReportItemRow {
    item_key: string;
    ingredient_id: number | null;
    name: string;
    unit: string;
    qty: number;
    orders_count: number;
    revenue: number;
    estimated_cogs: number | null;
    known_cogs: number;
    estimated_gross_profit: number | null;
    estimated_gross_margin_pct: number | null;
    is_cost_complete: boolean;
    incomplete_lines_count: number;
    hospitals: OwnerReportItemHospitalBreakdown[];
    notas: OwnerReportNotaTrace[];
    physical_allocation_available?: boolean;
    physical_allocation_status?: 'excess' | 'complete' | 'partial' | 'none';
    physical_allocated_qty?: number;
    physical_unallocated_qty?: number | null;
    physical_allocation_note?: string | null;
    physical_allocations?: OwnerReportPhysicalAllocation[];
    purchase_sources: OwnerReportPurchaseSource[];
}

export interface ExpenseCategorySubtotal {
    category: string;
    count: number;
    total: number;
}

export interface OwnerFinancialReport {
    hpp_method_label: string;
    unallocated_invoice_adjustment?: number;
    business: {
        gross_revenue?: number;
        invoice_adjustment?: number;
        total_revenue: number;
        estimated_cogs: number | null;
        known_cogs: number;
        estimated_gross_profit: number | null;
        estimated_gross_margin_pct: number | null;
        operational_expenses: number;
        expenses_by_category?: ExpenseCategorySubtotal[];
        estimated_operating_profit: number | null;
        estimated_operating_margin_pct: number | null;
        is_cost_complete: boolean;
        incomplete_lines_count: number;
        incomplete_revenue: number;
        orders_count: number;
    };
    by_hospital: OwnerReportHospitalRow[];
    by_item: OwnerReportItemRow[];
    invoice_discrepancies?: OwnerReportInvoiceDiscrepancy[];
    header_only_orders?: OwnerReportHeaderOnlyOrder[];
}

export type PurchasePriceRiskCode =
    | 'ambiguous_price'
    | 'safe'
    | 'caution'
    | 'alert'
    | 'zero_margin'
    | 'loss'
    | 'zero_sell_price'
    | 'missing_sell_price'
    | 'missing_buy_data'
    | 'unit_mismatch';

export interface PurchasePriceTransaction {
    receipt_id: number;
    receipt_number: string;
    purchase_date?: string;
    receipt_date: string;
    confirmed_at: string | null;
    supplier_name: string;
    quantity: number;
    unit: string;
    unit_price: number;
    comparable: boolean;
    normalized_unit_price: number | null;
    normalized_quantity: number | null;
    total_value: number;
    receipt_url: string;
}

export interface PurchasePriceRiskMarketNote {
    id: number;
    date: string;
    unit: string;
    price: number;
    comparable: boolean;
    normalized_unit_price: number | null;
    reason: string | null;
}

export interface PurchasePriceRiskItem {
    ingredient_id: number;
    name: string;
    unit: string;
    active_sell_price: number | null;
    active_sell_unit: string | null;
    active_price_period_label: string | null;
    latest_buy_price: number | null;
    latest_buy_date: string | null;
    latest_buy_source?: 'purchase_receipt' | 'market_note' | 'none';
    latest_receipt_id: number | null;
    latest_receipt_number: string | null;
    latest_supplier_name: string | null;
    latest_receipt_url: string | null;
    min_buy_price: number | null;
    max_buy_price: number | null;
    weighted_avg_buy_price: number | null;
    period_transaction_count: number;
    total_transaction_count: number;
    same_day_order_ambiguous: boolean;
    same_day_order_note: string | null;
    spread_rp: number | null;
    risk_margin_pct: number | null;
    indicator_code: PurchasePriceRiskCode;
    indicator_label: string;
    indicator_variant: 'success' | 'info' | 'warning' | 'danger' | 'neutral';
    transactions: PurchasePriceTransaction[];
    market_notes?: PurchasePriceRiskMarketNote[];
}

export interface PurchasePriceAnalytics {
    active_price_as_of: string;
    active_price_period_label: string | null;
    items: PurchasePriceRiskItem[];
}

export interface PurchaseMarketNote {
    id: number;
    date: string;
    price: number;
    reason: string | null;
    changed_by: string;
    recorded_at: string;
    unit: string;
}

export interface PurchaseReferenceDailyTrendPoint {
    date: string;
    min_buy_price: number;
    max_buy_price: number;
    weighted_avg_buy_price: number | null;
    total_quantity?: number;
    total_value?: number;
    line_count: number;
    is_multi_price: boolean;
}

export interface PreviousMonthPurchaseReferenceItem {
    ingredient_id: number;
    name: string;
    unit: string;
    min_buy_price: number | null;
    max_buy_price: number | null;
    weighted_avg_buy_price: number | null;
    period_transaction_count: number;
    comparable_lines_count: number;
    incompatible_lines_count: number;
    same_day_order_ambiguous: boolean;
    same_day_order_note: string | null;
    multi_price_dates: string[];
    daily_trend: PurchaseReferenceDailyTrendPoint[];
    transactions: PurchasePriceTransaction[];
    market_notes?: PurchaseMarketNote[];
}

export interface PreviousMonthPurchaseReferenceResponse {
    draft_starts_on: string;
    reference_period: string;
    reference_start: string;
    reference_end: string;
    reference_period_label: string;
    is_read_only: boolean;
    items: PreviousMonthPurchaseReferenceItem[];
}

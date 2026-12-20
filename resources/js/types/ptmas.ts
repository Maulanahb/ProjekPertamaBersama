export interface PtMasCustomerOption {
    id: number;
    name: string;
    city?: string | null;
    preferred_intake_channel?: string | null;
}

export interface OrderIntakeRow {
    id: number;
    customer_id: number;
    customer_name: string;
    customer_city?: string | null;
    source_type: 'pdf' | 'image' | 'text' | 'excel' | 'csv' | 'portal' | 'api' | string;
    parser_engine?: string | null;
    external_po_number?: string | null;
    delivery_date?: string | null;
    original_filename?: string | null;
    is_duplicate: boolean;
    items_count: number;
    status: 'needs_review' | 'approved' | 'rejected' | string;
    supply_order_id?: number | null;
    order_number?: string | null;
    nota_number?: string | null;
    uploader_name: string;
    created_at?: string | null;
}

export interface MatchedIntakeCandidate {
    id: number;
    name: string;
    unit: string;
    contract_price: number;
}

export interface MatchedIntakeItem {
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
    contract_price: number;
    cost_price?: number;
    price_discrepancy: boolean;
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
    id: number;
    order_number: string;
    nota_number: string | null;
    customer_id: number;
    customer_name: string;
    customer_city?: string | null;
    external_po_number: string | null;
    source_type: string;
    order_date: string;
    delivery_date: string;
    status: 'pending' | 'confirmed' | 'preparing' | 'delivered' | 'cancelled' | string;
    items_count: number;
    total_sell_amount?: number;
    total_cost_amount?: number;
    margin_amount?: number;
    monthly_invoice_id: number | null;
    invoice_number?: string | null;
}

export interface SupplyOrderItemDetail {
    id: number;
    ingredient_id: number | null;
    ingredient_name: string | null;
    raw_item_name: string;
    unit: string;
    quantity: number;
    delivered_quantity: number | null;
    effective_quantity: number;
    po_unit_price: number | null;
    unit_sell_price?: number;
    subtotal_sell?: number;
    unit_cost_price?: number;
    subtotal_cost?: number;
    has_price_discrepancy: boolean;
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
    paid_count: number;
    paid_total: number;
}

export interface BillingCandidateOrder {
    id: number;
    order_number: string;
    nota_number: string | null;
    external_po_number: string | null;
    intake_id: number | null;
    order_date: string;
    delivery_date: string;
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

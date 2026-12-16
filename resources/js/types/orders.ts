import type { Paginated } from './pagination';

export type CateringOrderStatus =
    | 'pending'
    | 'confirmed'
    | 'processing'
    | 'delivered'
    | 'cancelled';

export interface CateringOrderCustomerOption {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    address: string | null;
    is_active: boolean;
}

export interface CateringOrderProductOption {
    id: number;
    name: string;
    unit: string;
    selling_price: number;
    calories: number;
}

export interface CateringOrderSummary {
    id: number;
    order_number: string;
    status: CateringOrderStatus;
    status_label: string;
    order_date: string | null;
    order_date_formatted: string | null;
    delivery_date: string | null;
    delivery_date_formatted: string | null;
    total_portions: number;
    details_count: number;
    total_amount: number;
    formatted_total: string;
    created_at_formatted: string | null;
    customer: {
        id: number;
        name: string;
        phone: string | null;
    } | null;
}

export interface CateringOrderDetailItem {
    id: number;
    product_id: number;
    product_name: string;
    product_unit: string;
    quantity: number;
    unit_price: number;
    subtotal: number;
    notes: string | null;
}

export interface CateringOrderDetail {
    id: number;
    order_number: string;
    customer_id: number;
    status: CateringOrderStatus;
    status_label: string;
    order_date: string | null;
    order_date_formatted: string | null;
    delivery_date: string | null;
    delivery_date_formatted: string | null;
    total_amount: number;
    formatted_total: string;
    total_portions: number;
    notes: string | null;
    backdate_reason: string | null;
    created_at_formatted: string | null;
    updated_at_formatted: string | null;
    creator_name: string;
    customer: CateringOrderCustomerOption | null;
    details: CateringOrderDetailItem[];
    production_plans: Array<{
        id: number;
        plan_number: string;
        production_date_formatted: string | null;
    }>;
}

export interface CateringOrdersIndexProps {
    orders: Paginated<CateringOrderSummary>;
    statusCounts: {
        all: number;
        pending: number;
        confirmed: number;
        processing: number;
        delivered: number;
        cancelled: number;
    };
    filters: {
        search: string;
        status: string;
        start_date: string;
        end_date: string;
        delivery_date: string;
        sort: string;
        dir: 'asc' | 'desc';
    };
}

export interface CateringOrderCreateProps {
    customers: CateringOrderCustomerOption[];
    products: CateringOrderProductOption[];
    suggestedOrderNumber: string;
    today: string;
}

export interface CateringOrderShowProps {
    order: CateringOrderDetail;
    materialReadiness: {
        ready: boolean;
        reason?: string;
        shortages?: unknown[];
    };
    dailyCapacity: {
        exceeds: boolean;
        message?: string;
        used?: number;
        limit?: number;
    } | null;
}

export interface CateringOrderEditProps {
    order: CateringOrderDetail;
    customers: CateringOrderCustomerOption[];
    today: string;
}

export interface StatusOption {
    value: string;
    label: string;
}

export interface PurchaseOrderSummary {
    id: number;
    order_number: string;
    vendor_name: string;
    order_date_formatted: string | null;
    expected_date_formatted: string | null;
    details_count: number;
    total_amount: number;
    status: string;
    status_label: string;
    creator_name: string;
    created_at_formatted: string | null;
}

export interface PurchaseOrdersIndexProps {
    orders: Paginated<PurchaseOrderSummary>;
    statuses: StatusOption[];
    filters: {
        search: string;
        status: string;
        order_date: string;
        sort: string;
        dir: 'asc' | 'desc';
    };
}

export interface PurchaseOrderIngredientOption {
    id: number;
    name: string;
    unit: string;
    current_stock: number;
    minimum_stock: number;
    standard_price: number;
    stock_deficit: number;
    allows_decimal: boolean;
}

export interface PurchaseOrderItemDraft {
    ingredient_id: string;
    quantity: string;
    unit: string;
    price: string;
}

export interface PurchaseOrderCreateProps {
    vendors: Array<{ id: number; name: string }>;
    ingredients: PurchaseOrderIngredientOption[];
    selectedIngredientId: number | null;
    sourceMaterialRequest: {
        id: number;
        code: string;
        plan_number: string | null;
    } | null;
    prefilledItems: PurchaseOrderItemDraft[];
    suggestedOrderNumber: string;
    today: string;
}

export interface PurchaseOrderShowProps {
    order: {
        id: number;
        order_number: string;
        status: string;
        status_label: string;
        order_date_formatted: string | null;
        expected_date_formatted: string | null;
        created_at_formatted: string | null;
        vendor_name: string;
        creator_name: string;
        notes: string | null;
        grand_total: number;
        has_receipts: boolean;
        can_receive_po: boolean;
        is_locked: boolean;
        material_request: {
            id: number;
            code: string;
            status_label: string;
        } | null;
        details: Array<{
            id: number;
            ingredient_id: number;
            ingredient_name: string;
            quantity: number;
            unit: string;
            price: number;
            subtotal: number;
            accepted: number;
            rejected: number;
            remaining: number;
        }>;
        material_receipts: Array<{
            id: number;
            receipt_number: string;
            receipt_date_formatted: string | null;
            officer_name: string;
            status_label: string;
            status_variant: 'success' | 'warning' | 'danger' | 'info' | 'neutral';
        }>;
    };
    statuses: StatusOption[];
}

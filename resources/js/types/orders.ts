import type { Paginated } from './pagination';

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
    prefilledItems: PurchaseOrderItemDraft[];
    suggestedOrderNumber: string;
    today: string;
}

export interface PurchaseOrderShowProps {
    backUrl?: string;
    backLabel?: string;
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
            status?: string;
            status_label: string;
            status_variant: 'success' | 'warning' | 'danger' | 'info' | 'neutral';
        }>;
    };
    statuses: StatusOption[];
}

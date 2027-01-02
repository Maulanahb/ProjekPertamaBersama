import type { BadgeVariant } from '@/Components/Ui/Badge';
import type { SortDirection } from '@/Components/Tables/SortableHeader';
import type { Paginated } from './pagination';

type ReceiptStatus = 'pending_confirmation' | 'confirmed' | 'rejected' | 'cancelled';
type ReceiptTab = Exclude<ReceiptStatus, 'cancelled'> | 'all';

interface ReceiptHeader {
    id: number;
    receipt_number: string;
    purchase_date?: string | null;
    receipt_date: string | null;
    status: ReceiptStatus;
    status_label: string;
    status_short_label: string;
    status_variant: BadgeVariant;
    purchase_order_id: number | null;
    po_number: string | null;
    supplier_name: string | null;
    creator_name: string | null;
    confirmer_name: string | null;
    rejection_reason: string | null;
}

interface ReceiptSummary extends ReceiptHeader {
    ingredient_names: string[];
    good_quantity: number;
    damaged_quantity: number;
}

export interface ReceiptDetail extends ReceiptHeader {
    notes: string | null;
    confirmation_notes: string | null;
    cancellation_reason: string | null;
    confirmed_at: string | null;
    rejected_at: string | null;
    cancelled_at: string | null;
    rejecter_name: string | null;
    canceller_name: string | null;
    receiver_name: string | null;
    details: {
        id: number;
        ingredient_name: string;
        quantity: number;
        unit: string;
        unit_price?: number | null;
        condition_label: string;
        accepted: boolean;
        notes: string | null;
    }[];
}

interface PurchaseOrder {
    id: number;
    order_number: string;
    vendor_name: string | null;
    status_label: string;
}

export interface ReceiptsIndexProps {
    receipts: Paginated<ReceiptSummary>;
    pendingReceipts?: ReceiptSummary[];
    pendingPurchaseOrders: (PurchaseOrder & {
        order_date: string | null;
        total_ordered: number;
        total_accepted: number;
        total_remaining: number;
    })[];
    flowContext?: Record<string, string | number>;
    backUrl?: string | null;
    backLabel?: string | null;
    statusCounts: Record<ReceiptTab, number>;
    filters: {
        status: ReceiptTab;
        date: string;
        search: string;
        sort: string;
        dir: SortDirection;
    };
}

export type ReceiptItem = {
    bought?: number | string;
    written?: number | string;
    original?: string;
    ingredient_id: string;
    good_quantity: number | string;
    damaged_quantity: number | string;
    damaged_condition: string;
    unit: string;
    unit_price?: string;
    notes: string;
};

interface ReceiptOptions {
    purchaseOrders: (PurchaseOrder & { order_date?: string | null; vendor_id: number | null; items: ReceiptItem[] })[];
    suppliers: { id: number; name: string }[];
    activeIngredients: { id: number; name: string; unit: string; standard_price?: string }[];
    conditions: { value: string; label: string }[];
}

export interface ReceiptCreateProps extends ReceiptOptions {
    shoppingItems: Pick<ReceiptItem, 'ingredient_id' | 'unit' | 'bought' | 'unit_price'>[];
    selectedPoId: number | null;
    today: string;
    flowContext?: Record<string, string | number>;
    backUrl?: string;
    backLabel?: string;
}

export interface ReceiptEditProps extends ReceiptOptions {
    flowContext?: Record<string, string | number>;
    backUrl?: string;
    backLabel?: string;
    receipt: Pick<ReceiptHeader, 'id' | 'receipt_number' | 'purchase_date' | 'receipt_date' | 'purchase_order_id'> & {
        supplier_id: number | null;
        shop?: string | null;
        purchase_review?: { source: string; total: number | null } | null;
        notes: string | null;
    };
    initialItems: ReceiptItem[];
}

interface StockIngredient {
    id: number;
    name: string;
    unit: string;
    current_stock: number;
}

export interface StockTransaction {
    id: number;
    transaction_date: string | null;
    time: string | null;
    transaction_type: string;
    quantity: number;
    ingredient_name: string;
    unit: string;
    balance_after: number | null;
    source: { label: string; sub: string | null; href: string | null; route_name?: string };
    operator: string | null;
    notes: string | null;
}

export interface StockCardsIndexProps {
    receiptContext?: { id: number; receipt_number: string; url: string } | null;
    orderContext?: { id: number; order_number: string; url: string } | null;
    transactions: Paginated<StockTransaction>;
    ingredients: StockIngredient[];
    filters: {
        ingredient_id: string;
        transaction_type: string;
        from_date: string;
        to_date: string;
        sort: string;
        dir: SortDirection;
    };
}

export interface AdjustmentProps {
    ingredients: StockIngredient[];
    selectedIngredientId: number | null;
    today: string;
}

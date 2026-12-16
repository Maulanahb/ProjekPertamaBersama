import type { Paginated } from '@/types/pagination';
import type { SortDirection } from '@/Components/Tables/SortableHeader';

type Sort = { sort: string; dir: SortDirection };
type Filters = Sort & { search: string; status: string; explicit_status: boolean };
type Plan = { id: number; plan_number: string; production_date: string | null };
type Menu = { product_name: string; planned_quantity: number };
type RequestSummary = {
    id: number;
    code: string;
    request_date: string | null;
    plan_id: number | null;
    plan_number: string | null;
    requested_by: string | null;
    requested_role: string | null;
    status: 'pending' | 'approved_waiting_delivery' | 'partially_fulfilled' | 'fulfilled' | 'rejected';
    status_label: string;
    rejection_reason: string | null;
};

export interface MaterialRequestsIndexProps {
    materialRequests: Paginated<RequestSummary & {details_count: number}>;
    filters: Filters;
    pendingCount: number;
    approvedWaitingCount: number;
    partiallyFulfilledCount: number;
    fulfilledCount: number;
    rejectedCount: number;
}

export interface RequestPlan extends Plan {
    pending_id: number | null;
    approved_id: number | null;
    details: Menu[];
}

export interface MaterialRequestCreateProps {
    today: string;
    productionPlans: RequestPlan[];
    ingredients: { id: number; name: string; unit: string }[];
}

export interface RequestDetail {
    id: number;
    ingredient_name: string;
    unit: string;
    current_stock: number | null;
    requested_quantity: number;
    issued_quantity: number;
    remaining_quantity: number;
}

export interface MaterialRequest extends RequestSummary {
    subtitle: string;
    plan_status_label: string | null;
    notes: string | null;
    approved_by: string | null;
    approved_at: string | null;
    verified_by: string | null;
    verified_role: string | null;
    rejected_by: string | null;
    rejected_role: string | null;
    rejected_at: string | null;
    can_issue: boolean;
    can_approve: boolean;
    can_reject: boolean;
    has_shortage: boolean;
    details: RequestDetail[];
    purchase_orders: {id: number; order_number: string; status_label: string}[];
    stock_transactions: {
        id: number;
        ingredient_name: string | null;
        quantity: number;
        unit: string | null;
        creator: string | null;
        created_at: string | null;
        notes: string | null;
    }[];
}

export interface UsageItem {
    ingredient_id: number;
    ingredient_name: string;
    unit: string;
    planned_quantity: number;
    actual_quantity: number;
    remaining_quantity: number;
    notes: string | null;
}

export interface MaterialUsageCreateProps {
    plan: Plan;
    items: UsageItem[];
}

type UsageRecord = {
    id: number;
    ingredient_name: string | null;
    remaining_quantity: number;
    unit: string;
    notes: string | null;
    needs_review: boolean;
    recorder_name: string | null;
};

export interface MaterialUsageShowProps {
    plan: Plan;
    usages: (UsageRecord & {
        planned_quantity: number;
        actual_quantity: number;
        difference_quantity: number;
        display_unit_cost: number | null;
        planned_cost: number;
        actual_cost: number;
        cost_difference: number;
        return_confirmer: string | null;
    })[];
    totalPlannedCost: number;
    totalActualCost: number;
    costVariance: number;
    efficiencyPercent: number;
}

export interface MaterialReturnsIndexProps {
    returns: Paginated<UsageRecord & {
        plan_id: number;
        plan_number: string | null;
        mr_code: string | null;
        updated_at: string | null;
    }>;
    filters: Sort;
}

type ProductionMenu = Menu & {id: number; actual_quantity: number};
type ProductionPlan = Plan & {
    status: 'scheduled' | 'in_progress' | 'completed';
    status_label: string;
    total_planned: number;
    total_actual: number;
};

export interface ProductionsIndexProps {
    plans: Paginated<ProductionPlan & {
        created_at: string | null;
        details: ProductionMenu[];
        needs_review_count: number;
        material_usages_count: number;
    }>;
    filters: Filters & { production_date: string };
    scheduledCount: number;
    inProgressCount: number;
}

export interface ProductionCreateProps {
    today: string;
    plan: ProductionPlan & {
        creator_name: string | null;
        notes: string | null;
        details: (ProductionMenu & {unit: string; notes: string | null; production_notes: string | null})[];
    };
    materialUsageItems: UsageItem[];
}

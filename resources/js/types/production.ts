import type { Paginated } from './pagination';

export type ProductionPlanStatusValue =
    | 'draft'
    | 'scheduled'
    | 'in_progress'
    | 'completed'
    | 'cancelled';

export interface ProductionPlanSummary {
    id: number;
    plan_number: string;
    plan_date_formatted: string | null;
    production_date_formatted: string | null;
    notes: string | null;
    status: ProductionPlanStatusValue;
    total_portions: number;
    details_count: number;
    preview_menus: Array<{
        name: string;
        planned_quantity: number;
    }>;
    creator_name: string;
    creator_role: string;
    created_at_formatted: string | null;
    can_edit: boolean;
    can_delete: boolean;
}

export interface ProductionPlansIndexProps {
    plans: Paginated<ProductionPlanSummary>;
    statusCounts: {
        all: number;
        scheduled: number;
        in_progress: number;
        completed: number;
        draft: number;
        cancelled: number;
    };
    filterWarning: string | null;
    filters: {
        search: string;
        status: string;
        production_date: string;
        sort: string;
        dir: 'asc' | 'desc';
    };
}

export interface ProductionPlanCalendarProps {
    monthName: string;
    calendarDays: Array<{
        date_string: string;
        month_short: string | null;
        is_current_month: boolean;
        is_today: boolean;
        day_number: number;
        plans: Array<{
            id: number;
            plan_number: string;
            status: ProductionPlanStatusValue;
            customer_name: string;
            order_number: string;
            total_portions: number;
            menu_list: string;
            mr_status_label: string;
            has_shortage: boolean;
        }>;
        unplanned_orders: Array<{
            id: number;
            order_number: string;
            customer_name: string;
            total_portions: number;
            has_shortage: boolean;
        }>;
    }>;
    monthOrders: Array<{
        id: number;
        order_number: string;
        customer_name: string;
        delivery_date_formatted: string;
        total_portions: number;
        menu_summary: string;
        has_plan: boolean;
        active_plan_id: number | null;
        plan_status_label: string;
        mr_status_label: string;
        has_shortage: boolean;
        shortage_count: number;
    }>;
    unplannedOrdersCount: number;
    selectedMonth: number;
    selectedYear: number;
    currentMonth: number;
    currentYear: number;
    prevMonth: number;
    prevYear: number;
    nextMonth: number;
    nextYear: number;
    totalPlans: number;
    totalPortions: number;
    activeBatches: number;
    completedBatches: number;
}

export interface AvailableOrderForPlan {
    id: number;
    order_number: string;
    customer_name: string;
    delivery_date: string | null;
    delivery_date_label: string;
    status_label: string;
    notes: string;
    total_portions: number;
    items: Array<{
        product_id: number;
        product_name: string;
        recipe_items_count: number;
        planned_quantity: number;
        notes: string;
    }>;
}

export interface ProductionPlanCreateProps {
    availableOrders: AvailableOrderForPlan[];
    selectedOrderId: number | null;
    suggestedPlanNumber: string;
    today: string;
    defaultPlanDate: string;
    defaultProductionDate: string;
}

export interface ProductionPlanEditProps {
    plan: {
        id: number;
        plan_number: string;
        catering_order_id: number | null;
        plan_date: string;
        production_date: string;
        status: ProductionPlanStatusValue;
        notes: string;
        total_planned: number;
        catering_order: {
            id: number;
            order_number: string;
            customer_name: string;
        } | null;
        details: Array<{
            id: number;
            product_id: number;
            product_name: string;
            planned_quantity: number;
            notes: string;
        }>;
    };
    statuses: Array<{ value: string; label: string }>;
}

export interface PlanMrBrief {
    id: number;
    code: string;
    status_label: string;
    tone: string;
    rejection_reason: string | null;
}

export interface PlanIngredientCalculation {
    items: Array<{
        ingredient_id: number;
        ingredient_name: string;
        ingredient_category: string;
        unit: string;
        has_unit_mismatch: boolean;
        current_stock: number | null;
        minimum_stock: number;
        projected_ending_stock: number | null;
        production_shortage: number | null;
        suggested_request_quantity?: number | null;
        formatted_required: string;
        formatted_current_stock: string;
        formatted_projected_ending_stock: string;
        formatted_production_shortage: string;
        formatted_minimum_stock: string;
        formatted_suggested_request?: string;
        availability_status: string;
        ending_stock_status: string;
        menu_breakdown: Array<{
            product_name: string;
            planned_quantity: number;
            display_subtotal: string;
        }>;
    }>;
    summary: {
        total_ingredients: number;
        fulfilled_count: number;
        shortage_count: number;
        below_minimum_count: number;
        has_shortage: boolean;
        has_restock_warning: boolean;
        materials_already_issued?: boolean;
        production_readiness: { status: string; label?: string };
        inventory_condition: { status: string; label?: string };
    };
}

export interface ProductionPlanDetailData {
    id: number;
    plan_number: string;
    status: ProductionPlanStatusValue;
    plan_date_formatted: string | null;
    production_date_formatted: string | null;
    created_at_relative: string | null;
    notes: string | null;
    creator_name: string;
    total_planned: number;
    total_actual: number;
    realize_percent: number;
    can_edit: boolean;
    can_delete: boolean;
    can_submit_mr: boolean;
    missing_recipes: Array<{ product_id: number; product_name: string }>;
    pending_mr: PlanMrBrief | null;
    approved_mr: PlanMrBrief | null;
    rejected_mr: PlanMrBrief | null;
    catering_order: {
        id: number;
        order_number: string;
        customer_name: string;
        delivery_date_formatted: string | null;
    } | null;
    details: Array<{
        id: number;
        product_id: number;
        has_product: boolean;
        product_name: string;
        product_unit: string;
        selling_price: number;
        recipe_items_count: number;
        planned_quantity: number;
        notes: string | null;
    }>;
}

export interface ProductionPlanShowProps {
    plan: ProductionPlanDetailData;
    calculation: PlanIngredientCalculation;
}

export interface ProductionPlanIngredientsProps {
    plan: ProductionPlanDetailData;
    calculation: PlanIngredientCalculation;
    printedAt: string;
    defaultSignatures: {
        staffGudang: string;
        timDapur: string;
        kepalaProduksi: string;
    };
}

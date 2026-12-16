import type { Paginated } from './pagination';
import type { ProductionPlanStatusValue } from './production';

export interface MonitoredPlan {
    id: number;
    plan_number: string;
    order_number: string | null;
    customer_name: string | null;
    production_date_formatted: string | null;
    plan_date_formatted: string | null;
    status: ProductionPlanStatusValue;
    planned_portions: number;
    actual_portions: number;
    usages_count: number;
    material_variance: number;
    needs_review: boolean;
    details: Array<{
        id: number;
        name: string;
        planned_quantity: number;
        actual_quantity: number;
    }>;
}

export interface ProductionMonitoringProps {
    plans: Paginated<MonitoredPlan>;
    period: string;
    currentStatus: string | null;
    currentSearch: string;
    totalPlannedPortions: number;
    totalActualPortions: number;
    scheduledActualPortions: number;
    earlyRealizedPortions: number;
    overallEfficiencyRate: number;
    scheduledBatchCount: number;
    inProgressBatchCount: number;
    activeBatchCount: number;
    completedBatchCount: number;
    totalPlannedMaterial: number;
    totalActualMaterial: number;
    materialVariance: number;
}

export interface NutritionMonitoringProps {
    title: string;
    avgCalories: number;
    avgProtein: number;
    avgFat: number;
    avgCarbs: number;
    avgFiber: number;
    products: Paginated<{
        id: number;
        name: string;
        description: string | null;
        calories: string;
        protein: string;
        fat: string;
        carbohydrates: string;
        dietary_fiber: string;
        recipe_items_count: number;
    }>;
}

export interface ReportCard {
    icon: string;
    title: string;
    description: string;
    routeName: string;
    button: string;
}

export interface ReportHubProps {
    title: string;
    eyebrow: string;
    reports: ReportCard[];
    fromDate: string;
    toDate: string;
}

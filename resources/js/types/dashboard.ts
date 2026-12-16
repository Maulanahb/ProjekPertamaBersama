export interface DashboardMetricCard {
    label: string;
    value: string;
    unit?: string;
    caption: string;
    href: string;
    icon: string;
    valueClass: string;
}

export interface AdminFlowStep {
    role: string;
    title: string;
    value: string;
    unit: string;
    caption: string;
    progress: number | null;
    has: boolean;
    href: string;
}

export interface AdminActionItem {
    label: string;
    caption: string;
    count: number;
    tone: string;
    href: string;
}

export interface AdminDivisionSummary {
    title: string;
    href: string;
    bar: {
        label: string;
        text: string;
        pct: number;
    };
    rows: [string, string][];
}

export interface AdminFeedItem {
    time: string;
    dateLabel: string;
    divisi: string;
    text: string;
    href: string;
}

export interface AdminDashboardProps {
    actionTotal: number;
    metrics: DashboardMetricCard[];
    flow: AdminFlowStep[];
    divisions: AdminDivisionSummary[];
    actions: AdminActionItem[];
    feed: AdminFeedItem[];
}

export interface LowStockItem {
    id: number;
    name: string;
    unit: string;
    current_stock: number;
    minimum_stock: number;
}

export interface OwnerDashboardProps {
    periode: string;
    periodeLabel: string;
    periodTabs: Array<{ key: string; label: string }>;
    attentionCount: number;
    planTotal: number;
    statusCounts: Record<string, number>;
    trend: Array<{ label: string; target: number; actual: number }>;
    menuRows: Array<{ name: string; qty: number }>;
    menuSum: number;
    stockUrl: string;
    metrics: DashboardMetricCard[];
    divisions: Array<{
        title: string;
        link: string;
        href: string;
        tiles: [string, string, string][];
    }>;
    lowStockItems: LowStockItem[];
}

export interface GudangDashboardProps {
    todayFormatted: string;
    attentionCount: number;
    pendingReceiptCount: number;
    safeRate: number;
    stockSummary: {
        safe: number;
        low: number;
        out: number;
    };
    flowChart: Array<{
        label: string;
        date: string;
        in: number;
        out: number;
    }>;
    metrics: DashboardMetricCard[];
    pendingReceipts: Array<{
        id: number;
        receipt_number: string;
        po_number: string | null;
        supplier_name: string;
        receipt_date: string;
        creator_name: string | null;
    }>;
    pendingRequests: Array<{
        id: number;
        title: string;
        created_at: string | null;
        requested_by: string | null;
    }>;
    incomingOrders: Array<{
        id: number;
        order_number: string;
        vendor_name: string;
        created_at: string | null;
        status_label: string;
    }>;
    lowStockItems: LowStockItem[];
    recentTransactions: Array<{
        id: number;
        time: string;
        date: string;
        ingredient_name: string;
        unit: string;
        type: string;
        quantity: number;
    }>;
}

export interface ProduksiDashboardProps {
    todayFormatted: string;
    activePlanCount: number;
    todayTarget: number;
    todayActual: number;
    pendingMaterials: number;
    completionRate: number;
    activePlans: Array<{
        id: number;
        plan_number: string;
        production_date: string;
        details_count: number;
        menu_summary: string;
        total_planned: number;
        total_actual: number;
        status: string;
    }>;
    weeklyChart: Array<{
        date: string;
        label: string;
        target: number;
        actual: number;
    }>;
}

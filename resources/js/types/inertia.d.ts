export type UserRole = 'super_admin' | 'admin' | 'gudang' | 'customer';

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    roleLabel: string;
    customerId?: number | null;
    initial: string;
    initials: string;
}

export interface AuthProp {
    user: AuthUser | null;
    permissions: Record<string, boolean>;
}

export interface AppMetadata {
    name: string;
    locale: string;
    timezone: string;
    operationalDate: string;
    operationalDateShort: string;
    operationalDateIso?: string;
    operationalPeriod?: string;
    operationalPeriodLabel?: string;
    operationalPeriodFull?: string;
    dashboardRoute: string | null;
    logoUrl: string | null;
}

export interface NavigationItem {
    label: string;
    icon: string;
    routeName: string | null;
    badgeKey?: string | null;
    href: string | null;
    active: boolean;
    available: boolean;
    isInertia: boolean;
    dividerBefore?: boolean;
}

export interface NavigationGroup {
    title: string;
    isDropdown: boolean;
    defaultOpen: boolean;
    active: boolean;
    items: NavigationItem[];
}

export interface NavigationProp {
    isDropdownRole: boolean;
    groups: NavigationGroup[];
}

export interface FlashMessages {
    success: string | null;
    warning: string | null;
    error: string | null;
    info: string | null;
    status: string | null;
}

export interface AdminFlowCounts {
    po_masuk: number;
    belanja: number;
    pembelian_vendor?: number;
    penerimaan?: number;
    timbang: number;
    nota: number;
    invoice: number;
}

export interface NotificationItem {
    id: string;
    kind: string;
    title: string;
    message: string;
    url: string;
    read: boolean;
    createdAt: string;
}

export interface NotificationsProp {
    unreadCount: number;
    items: NotificationItem[];
}

export interface FoodFlowSharedProps {
    auth: AuthProp;
    app: AppMetadata;
    navigation: NavigationProp;
    adminFlowCounts?: AdminFlowCounts | null;
    navBadges?: Record<string, number>;
    notifications?: NotificationsProp;
    flash: FlashMessages;
    migratedRoutes: string[];
    errors: Record<string, string>;
    [key: string]: unknown;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: FoodFlowSharedProps;
    }
}

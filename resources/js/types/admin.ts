import type { UserRole } from './inertia';
import type { Paginated } from './pagination';

export type RoleLabels = Record<UserRole, string>;
type UserStatus = 'aktif' | 'tidak_aktif';
type UserTab = UserStatus | 'archived' | 'all';

export interface CustomerOption {
    id: number;
    name: string;
    city: string | null;
}

export interface ManagedUser {
    id: number;
    name: string;
    email: string;
    role: UserRole | null;
    customer_id?: number | null;
    customer_name?: string | null;
    status: UserStatus | null;
    is_archived: boolean;
    has_invalid_email: boolean;
    archived_at_formatted: string | null;
    created_at_formatted: string | null;
    google_sso: {
        code: 'connected' | 'ready' | 'unlinked';
        label: string;
        description: string;
    };
}

export interface UserFormProps {
    roles: RoleLabels;
    statuses: Record<UserStatus, string>;
    customers?: CustomerOption[];
}

export interface GeneratedPasswordProps {
    generatedPassword: string | null;
    generatedPasswordUser: string | null;
}

export interface UsersIndexProps extends GeneratedPasswordProps {
    users: Paginated<ManagedUser>;
    roles: RoleLabels;
    activeTab: UserTab;
    tabCounts: Record<UserTab, number>;
    filters: { search: string; role: string; status: UserTab; sort?: string; dir?: 'asc' | 'desc' };
}

interface StaffRequest {
    id: number;
    email: string;
    is_pending: boolean;
    created_at_formatted: string;
    created_at_relative: string;
    processor_name: string | null;
    processed_at_formatted: string | null;
    admin_notes: string | null;
}

export interface AccountRequest extends StaffRequest {
    name: string;
    phone: string | null;
    notes: string | null;
    requested_role: UserRole;
    status: 'diajukan' | 'disetujui' | 'ditolak';
}

export interface PasswordReset extends StaffRequest {
    name: string | null;
    role_label: string | null;
    google_connected: boolean;
    status: 'diajukan' | 'diproses' | 'selesai' | 'gagal';
}

export interface RequestsIndexProps<T extends AccountRequest | PasswordReset> {
    requests: Paginated<T>;
    statuses: Record<string, string>;
    pendingCount: number;
    filters: { search: string; status: string };
}

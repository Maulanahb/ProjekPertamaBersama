import type { Paginated } from './pagination';

export interface Supplier {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    address: string | null;
    notes: string | null;
    is_active: boolean;
    created_at_formatted: string | null;
}

export interface SupplierFilters {
    search: string;
    status: '' | 'active' | 'inactive';
    sort?: string;
    dir?: 'asc' | 'desc';
}

export interface SuppliersIndexProps {
    suppliers: Paginated<Supplier>;
    filters: SupplierFilters;
}

export interface SupplierProps {
    supplier: Supplier;
}

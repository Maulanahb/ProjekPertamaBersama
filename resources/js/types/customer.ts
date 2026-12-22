import type { Paginated } from './pagination';

export interface Customer {
    id: number;
    name: string;
    city: string | null;
    nota_code?: string | null;
    nota_categories?: string[] | null;
    preferred_intake_channel: string | null;
    payment_term_days: number;
    phone: string | null;
    email: string | null;
    address: string | null;
    notes: string | null;
    is_active: boolean;
    created_at_formatted: string | null;
}

export interface CustomerFilters {
    search: string;
    status: '' | 'active' | 'inactive';
    sort?: string;
    dir?: 'asc' | 'desc';
}

export interface CustomersIndexProps {
    customers: Paginated<Customer>;
    filters: CustomerFilters;
}

export interface CustomerContractPriceRow {
    ingredient_id: number;
    name: string;
    unit: string;
    price: number;
}

export interface CustomerActivePricePeriod {
    id: number;
    starts_on: string;
    ends_on: string;
    items_count: number;
}

export interface CustomerShowProps {
    customer: Customer;
    activePricePeriod?: CustomerActivePricePeriod | null;
    contractPrices?: CustomerContractPriceRow[];
}

export interface CustomerEditProps {
    customer: Customer;
}

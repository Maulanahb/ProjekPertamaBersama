import type { Paginated } from './pagination';

export interface Ingredient {
    id: number;
    name: string;
    category: string | null;
    category_label: string;
    unit: string;
    current_stock?: number;
    minimum_stock?: number;
    standard_price?: number;
    selling_price?: number;
    notes: string | null;
    is_active: boolean;
    is_out_of_stock?: boolean;
    is_low_stock?: boolean;
    stock_deficit?: number;
    created_at_formatted: string | null;
}

export interface IngredientFilters {
    search: string;
    category: string;
    status: '' | 'active' | 'inactive';
    stock_status?: '' | 'low_stock' | 'out_of_stock' | 'sufficient';
    sort?: string;
    dir?: 'asc' | 'desc';
}

export interface IngredientsIndexProps {
    ingredients: Paginated<Ingredient>;
    categories: string[];
    criticalCount?: number;
    filters: IngredientFilters;
}

export interface IngredientCreateProps {
    commonCategories: string[];
    commonUnits: string[];
}

export interface IngredientEditProps {
    ingredient: Ingredient;
    commonCategories: string[];
    commonUnits: string[];
}

export interface IngredientShowProps {
    ingredient: Ingredient;
}

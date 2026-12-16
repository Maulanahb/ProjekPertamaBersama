import type { Paginated } from './pagination';

export interface ProductRecipeItem {
    id: number;
    ingredient_id: number;
    quantity_per_unit: number;
    unit: string;
    ingredient: {
        id: number;
        name: string;
        category: string | null;
        unit: string;
    } | null;
}

export interface Product {
    id: number;
    name: string;
    unit: string;
    selling_price: number;
    formatted_price: string;
    description: string | null;
    calories: number;
    protein: number;
    fat: number;
    carbohydrates: number;
    dietary_fiber: number;
    is_active: boolean;
    recipe_items_count: number;
    created_at_formatted: string | null;
    updated_at_formatted: string | null;
    recipe_items?: ProductRecipeItem[];
}

export interface HppItemCost {
    unit_cost: number;
    line_cost: number;
    has_price: boolean;
}

export interface HppBreakdown {
    hpp: number;
    margin: number;
    margin_percent: number;
    has_selling_price: boolean;
    missing_price_count: number;
    item_costs: Record<number, HppItemCost>;
}

export interface AvailableRecipeIngredient {
    id: number;
    name: string;
    unit: string;
    category: string | null;
    unit_cost: number | null;
    calories?: number;
    protein?: number;
    fat?: number;
    carbohydrates?: number;
}

export interface RecipeFormItem {
    ingredient_id: string;
    quantity_per_unit: string;
    unit: string;
}

export interface ProductsIndexProps {
    products: Paginated<Product>;
    filters: {
        search: string;
        status: '' | 'active' | 'inactive';
        sort?: string;
        dir?: 'asc' | 'desc';
    };
}

export interface ProductCreateProps {
    commonUnits: string[];
    availableIngredients: AvailableRecipeIngredient[];
}

export interface ProductShowProps {
    product: Product;
    hppBreakdown: HppBreakdown;
}

export interface ProductEditProps {
    product: Product;
    commonUnits: string[];
    hppBreakdown: HppBreakdown;
}

export interface ProductRecipeEditProps {
    product: {
        id: number;
        name: string;
        unit: string;
        selling_price: number;
        formatted_price: string;
        calories: number;
    };
    availableIngredients: AvailableRecipeIngredient[];
    initialItems: RecipeFormItem[];
}

export interface FinishedProduct {
    id: string;
    sku: string;
    name: string;
    category_id: string | null;
    category: string | null;
    format: string | null;
    unit_weight_grams: string | null;
    retail_price: number | null;
    wholesale_price: number | null;
    recipe_code: string | null;
    recipe_label: string | null;
    cost: number | null;
    is_active: boolean;
    version: number;
}

export interface RawMaterial {
    id: string;
    sku: string;
    name: string;
    category_id: string | null;
    category: string | null;
    stock_unit: string;
    stock_unit_label: string;
    stock_unit_short: string;
    stock_unit_plural: string;
    purchase_unit_id: string | null;
    purchase_unit_label: string | null;
    purchase_unit_short: string | null;
    purchase_unit_plural: string | null;
    purchase_factor: string | null;
    minimum: string;
    minimum_purchase: string | null;
    reference_cost: number | null;
    is_active: boolean;
    version: number;
}

export interface Unit {
    id: string;
    code: string;
    label: string;
    base_code: string;
    factor_to_base: string;
    short_label: string | null;
    short_plural: string | null;
}

export interface Category {
    id: string;
    name: string;
    kind: 'finished' | 'raw';
}

export interface RecipeSummary {
    code: string;
    name: string;
    kind: 'standard' | 'eps';
    revision: number;
}

export interface CatalogAbilities {
    update: boolean;
    price: boolean;
    category: boolean;
    recipe: boolean;
}

/** Champs communs, sans montant. Les montants (« ? ») n'arrivent qu'à la direction : le serveur les retire pour les autres. */
interface ProductSheet {
    id: string;
    sku: string;
    name: string;
    description: string | null;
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
    is_perishable: boolean;
    shelf_life_days: number | null;
    is_flour: boolean;
    locations: string[];
    main_location: string;
    has_photo: boolean;
    is_active: boolean;
    version: number;
}

export interface FinishedProduct extends ProductSheet {
    format: string | null;
    unit_weight_grams: string | null;
    recipe_code: string | null;
    recipe_label: string | null;
    retail_price?: number | null;
    wholesale_price?: number | null;
    cost?: number | null;
}

export interface RawMaterial extends ProductSheet {
    reference_cost?: number | null;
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
    code: string;
    name: string;
    kind: 'finished' | 'raw';
    /** Emplacements pré-cochés à la création d'un article ; le premier est proposé comme principal. */
    default_locations: string[];
}

export interface RecipeSummary {
    code: string;
    name: string;
    kind: 'standard' | 'eps';
    revision: number;
}

export interface CatalogAbilities {
    create: boolean;
    update: boolean;
    /** Supprimer ou archiver. */
    delete: boolean;
    /** Voir et réactiver les articles archivés. */
    restore: boolean;
    price: boolean;
    category: boolean;
    recipe: boolean;
    view_values: boolean;
    view_recipe: boolean;
}

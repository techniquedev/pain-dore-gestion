export interface IssueLine {
    name: string;
    quantity: string;
    /** Lot choisi par le magasinier, s'il est daté. */
    lot_number: string | null;
    expires_on: string | null;
    unit_short: string;
    unit_plural: string;
    quantity_purchase: string | null;
    purchase_unit_short: string | null;
    purchase_unit_plural: string | null;
}

/** Bon de sortie de matières vers un atelier. */
export interface Issue {
    bakery: boolean;
    id: string;
    number: string;
    status: 'issued' | 'confirmed' | 'refused';
    status_label: string;
    from: string;
    workshop: string;
    workshop_code: string;
    created_at: string;
    created_by: string | null;
    decided_at: string | null;
    decided_by: string | null;
    refusal_reason: string | null;
    can_decide: boolean;
    lines: IssueLine[];
}

export interface WorkshopMaterial {
    id: string;
    name: string;
    stock: string;
    stock_label: string;
    is_flour: boolean;
    stock_unit_code: string;
    stock_unit_plural: string;
    purchase_unit_label: string | null;
    purchase_unit_plural: string | null;
    purchase_factor: string | null;
}

export interface Workshop {
    id: string;
    code: string;
    name: string;
    site_id: string;
    line: 'bakery' | 'pastry' | 'dairy';
    materials: WorkshopMaterial[];
}

export interface WorkshopProduct {
    id: string;
    title: string;
    line: Workshop['line'];
    category_id: string | null;
    category: string | null;
    grams: string | null;
    shelf_life_days: number | null;
    /** Matières de la recette actuelle, vide sans recette. */
    ingredients: string[];
}

export interface ProductionForm {
    workshops: Workshop[];
    products: WorkshopProduct[];
}

export type BatchStatus = 'created' | 'in_oven' | 'baked' | 'stocked' | 'closed';

export interface Batch {
    expected_pieces: number | null;
    id: string;
    number: string;
    line: Workshop['line'];
    category: string;
    status: BatchStatus;
    status_label: string;
    site: string;
    produced_at: string;
    oven_at: string | null;
    baked_at: string | null;
    manufactured_on: string;
    expires_on: string | null;
    kneaded_by: string | null;
    baked_by: string | null;
    shaped: number;
    good: number | null;
    scrap: number | null;
    scrap_percent: string | null;
    eps: string | null;
    bags: string | null;
    yield: string | null;
    lines: { id: string; product: string; shaped: number; good: number | null }[];
    /** Dépassements de seuil : direction seulement. */
    low_yield?: boolean;
    high_scrap?: boolean;
}

export interface Scrap {
    id: string;
    quantity: number;
    reason: 'burnt' | 'deformed' | 'dropped' | 'other';
    reason_label: string;
    note: string | null;
}

export interface BatchDetail extends Batch {
    comment: string | null;
    other_batches: { id: string; number: string }[];
    materials: { name: string; quantity: string; expected?: string; unissued?: string }[];
    scraps: (Scrap & { line_id: string })[];
    can: { oven: boolean; bake: boolean };
}

export interface ProductionTotal {
    key: string;
    label: string;
    kneadings: number;
    shaped: number;
    bags: string;
    yield: string | null;
    good: number;
    scrap: number;
    scrap_percent: string | null;
    others: { category: string; quantity: number }[];
}

export type ThresholdKey = 'min_eps_per_bag' | 'max_scrap_percent' | 'max_recipe_gap_percent' | 'max_consumption_gap_percent' | 'max_cash_gap';
export type ThresholdValues = Record<ThresholdKey, string | null>;

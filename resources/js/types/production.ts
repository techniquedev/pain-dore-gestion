export interface IssueLine {
    name: string;
    quantity: string;
    /** Lot choisi à l'émission, s'il est daté. */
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
    /** Site de l'atelier. */
    site: string;
    created_at: string;
    created_by: string | null;
    decided_at: string | null;
    decided_by: string | null;
    refusal_reason: string | null;
    /** Jours couverts par le bon. */
    days: number;
    request_number: string | null;
    /** Motif d'une sortie directe de la direction, sans demande. */
    direct_reason: string | null;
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

export type BatchStatus = 'created' | 'handed' | 'in_oven' | 'baked' | 'dispatched' | 'closed';

export interface BatchLine {
    id: string;
    product_id: string;
    product: string;
    shaped: number;
    received: number | null;
    good: number | null;
    /** Écran « Répartition par site » : conformes pas encore répartis. */
    remaining?: number;
}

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
    handed_at: string | null;
    oven_at: string | null;
    oven_by: string | null;
    baked_at: string | null;
    manufactured_on: string;
    expires_on: string | null;
    kneaded_by: string | null;
    baked_by: string | null;
    /** Pâtons faits (ou pièces fabriquées), puis pâtons reçus par l'enfourneur. */
    shaped: number;
    received: number | null;
    good: number | null;
    scrap: number | null;
    scrap_percent: string | null;
    eps: string | null;
    bags: string | null;
    yield: string | null;
    lines: BatchLine[];
    /** Dépassements de seuil : direction et responsable de production seulement. */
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
    dispatches: Dispatch[];
    can: { hand: boolean; receive: boolean; bake: boolean; dispatch: boolean };
}

/** Envoi d'un lot vers un site. « sent » n'est jamais joint pour le site qui réceptionne. */
export interface Dispatch {
    id: string;
    number: string;
    status: 'sent' | 'received';
    status_label: string;
    batch_number: string;
    category: string;
    expires_on: string | null;
    from_site: string;
    to_site: string;
    comment: string | null;
    sent_at: string;
    sent_by: string | null;
    received_at: string | null;
    received_by: string | null;
    lines: { id: string; product: string; received: number | null; sent?: number }[];
}

/** Site et ses produits, comparés à l'objectif du jour. */
export interface PlanSite {
    id: string;
    label: string;
    rows: PlanRow[];
}

export interface PlanRow {
    product_id: string;
    product: string;
    line: Workshop['line'];
    line_label: string;
    target: number;
    actual: number;
    /** Réel moins objectif ; null sans objectif. */
    gap: number | null;
    in_progress: number;
    ordered: number;
}

export interface Order {
    id: string;
    number: string;
    customer: string;
    site_id: string;
    site: string;
    deliver_on: string;
    status: 'open' | 'ready' | 'cancelled';
    status_label: string;
    comment: string | null;
    cancel_reason: string | null;
    manager_absent: boolean;
    created_by: string | null;
    created_at: string;
    lines: { id: string; product_id: string; product: string; line: Workshop['line']; quantity: number; ready: boolean; ready_by: string | null }[];
}

/** Demande de matières du responsable de production. */
export interface MaterialRequest {
    id: string;
    number: string;
    status: 'requested' | 'prepared' | 'received' | 'cancelled';
    status_label: string;
    /** Lieu de départ : « Magasin général (SITE-01) ». */
    from: string;
    workshop: string;
    workshop_id: string;
    site: string;
    needed_on: string;
    days: number;
    comment: string | null;
    cancel_reason: string | null;
    created_at: string;
    created_by: string | null;
    issue_number: string | null;
    refusal_reason: string | null;
    lines: { product_id: string; name: string; quantity: string; requested_label: string; sent_label: string | null }[];
}

/** Demande de produits laitiers d'un site. « delivered » n'est jamais joint pour le gérant, qui compte à l'aveugle. */
export interface DairyRequest {
    id: string;
    number: string;
    status: 'requested' | 'approved' | 'refused' | 'cancelled' | 'done';
    status_label: string;
    site: string;
    comment: string | null;
    reason: string | null;
    created_at: string;
    created_by: string | null;
    decided_at: string | null;
    decided_by: string | null;
    lines: { product_id: string; product: string; quantity: number; delivered?: number }[];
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

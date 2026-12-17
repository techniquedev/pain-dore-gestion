export type StockState = 'ok' | 'below' | 'out';

export interface MaterialIdentity {
    product_id: string;
    sku: string;
    name: string;
    stock_unit: string;
    stock_unit_short: string;
    stock_unit_plural: string;
    purchase_unit_label: string | null;
    purchase_unit_short: string | null;
    purchase_unit_plural: string | null;
    purchase_factor: string | null;
    /** Direction seulement, comme « value » : le serveur retire les montants pour les autres. */
    reference_cost?: number | null;
}

export interface StockCell {
    stock: string;
    stock_purchase: string | null;
    minimum: string;
    minimum_purchase: string | null;
    value?: number;
    state: StockState;
    overridden?: boolean;
    /** Sites seulement : détail par emplacement, là où il y a du stock. */
    locations?: { name: string; stock: string }[];
}

export type CentralRow = MaterialIdentity & StockCell;

export interface StockAlert extends MaterialIdentity, StockCell {
    location: string;
    scope: 'central' | 'site';
}

export interface StockOverviewData {
    central: { id: string; code: string; name: string; site_code: string; rows: CentralRow[] }[];
    sites: { id: string; code: string; name: string }[];
    site_rows: (MaterialIdentity & { cells: Record<string, StockCell> })[];
    value?: number;
    below: StockAlert[];
    below_count: number;
}

export interface Warehouse {
    id: string;
    code: string;
    name: string;
    site_id: string;
    /** central_store, bakery_pastry, grocery, dairy ou workshop_… ; absent des sorties vers les ateliers. */
    type?: string;
}

export interface SiteOption {
    id: string;
    code: string;
    name: string;
}

export interface ProductOption {
    id: string;
    sku: string;
    name: string;
    type: 'raw' | 'finished';
    stock_unit_short: string;
    stock_unit_plural: string;
    purchase_unit_label: string | null;
    purchase_factor: string | null;
    /** Emplacements autorisés et emplacement principal de la fiche produit. */
    locations: string[];
    main_location: string;
}

/** Lot daté encore en stock dans un emplacement. */
export interface LotOption {
    id: string;
    lot_number: string;
    expires_on: string;
    quantity: string;
    expired: boolean;
}

/** Emplacement => produit => lots, par date limite, périmés compris. */
export type LotsByWarehouse = Partial<Record<string, Partial<Record<string, LotOption[]>>>>;

export interface MovementForm {
    types: { value: 'in' | 'out' | 'scrap' | 'adjustment'; label: string }[];
    warehouses: Warehouse[];
    products: ProductOption[];
    lots: LotsByWarehouse;
}

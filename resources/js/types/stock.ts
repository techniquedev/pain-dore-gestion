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
    reference_cost: number | null;
}

export interface StockCell {
    stock: string;
    stock_purchase: string | null;
    minimum: string;
    minimum_purchase: string | null;
    value: number;
    state: StockState;
    overridden?: boolean;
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
    value: number;
    below: StockAlert[];
    below_count: number;
}

export interface MovementForm {
    types: { value: 'in' | 'out' | 'adjustment'; label: string }[];
    warehouses: { id: string; code: string; name: string; site_code: string }[];
    materials: {
        id: string;
        sku: string;
        name: string;
        stock_unit_short: string;
        stock_unit_plural: string;
        purchase_unit_label: string | null;
        purchase_factor: string | null;
    }[];
}

/** « SITE1 » → « SITE 1 », comme la maquette. */
export function siteLabel(code: string): string {
    return code.replace(/^SITE(\d+)$/, 'SITE $1');
}

/** Produit vendable. Prix détail du catalogue ; stock du point de vente, hors lots périmés. */
export interface SaleProduct {
    id: string;
    sku: string;
    name: string;
    category: string;
    unit_price: number;
    stock: number;
}

export interface Sale {
    id: string;
    number: string;
    status: 'completed' | 'cancelled';
    sold_at: string;
    site: string;
    site_address: string | null;
    cashier: string | null;
    total_amount: number;
    payment: string;
    /** Espèces seulement. */
    cash_received: number | null;
    cash_change: number | null;
    /** Mobile Money seulement. */
    mobile_operator: string | null;
    mobile_reference: string | null;
    cancelled_at: string | null;
    cancelled_by: string | null;
    cancel_reason: string | null;
    can_cancel: boolean;
}

export interface SaleDetail extends Sale {
    lines: { name: string; quantity: number; unit_price: number; line_total: number }[];
}

/** Les champs « ? » n'arrivent que chez la direction. Les totaux sont null tant que la caisse est ouverte. */
export interface CashSession {
    id: string;
    number: string;
    status: 'open' | 'closed';
    site: string;
    opened_at: string;
    closed_at: string | null;
    opening_amount: number;
    counted_amount: number | null;
    cashier?: string | null;
    sales_count?: number | null;
    cancelled_count?: number | null;
    cash_total?: number | null;
    mobile_total?: number | null;
    expected_amount?: number | null;
    gap_amount?: number | null;
}

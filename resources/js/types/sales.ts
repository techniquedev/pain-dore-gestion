/** Produit vendable. Prix détail du catalogue ; stock des emplacements autorisés du site, hors lots périmés. */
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
    /** Pourquoi l'annulation n'est pas possible ; null si elle l'est. */
    cancel_block: string | null;
}

export interface SaleDetail extends Sale {
    lines: { name: string; quantity: number; unit_price: number; line_total: number }[];
}

/** « Mes ventes » : un produit d'un ticket. */
export interface SoldLine {
    id: string;
    sale_id: string;
    number: string;
    sold_at: string;
    product: string;
    quantity: number;
    line_total: number;
    payment: string;
    cashier: string | null;
    site_code: string;
    cancelled: boolean;
    cancel_reason: string | null;
}

/** Les champs « ? » n'arrivent que chez la direction, et counted_amount chez qui a compté. Null tant que la caisse est ouverte. */
export interface CashSession {
    id: string;
    number: string;
    /** Bloquée : comptage différent de l'attendu, en attente du contrôleur du site. */
    status: 'open' | 'blocked' | 'closed';
    site: string;
    opened_at: string;
    closed_at: string | null;
    opening_amount: number;
    cashier: string | null;
    /** Caisse oubliée : clôturée par une autre personne. */
    closed_by: string | null;
    close_reason: string | null;
    can_close: boolean;
    can_print: boolean;
    counted_amount?: number | null;
    /** Montant saisi à la clôture s'il a bloqué la caisse ; counted_amount devient celui du contrôleur au déblocage. */
    entered_amount?: number | null;
    sales_count?: number | null;
    cancelled_count?: number | null;
    cash_total?: number | null;
    mobile_total?: number | null;
    expected_amount?: number | null;
    gap_amount?: number | null;
}

export interface CashReport
    extends Pick<CashSession, 'id' | 'number' | 'site' | 'opened_at' | 'closed_at' | 'opening_amount' | 'cashier' | 'closed_by' | 'close_reason'> {
    sales_count: number;
    cancelled_count: number;
    sales_amount: number;
    cash_sales: number;
    mobile_sales: number;
    operators: { label: string; total: number }[];
    counted_amount: number;
    /** Caisse débloquée : montant saisi à l'origine ; le détail par coupure ne vaut plus. */
    entered_amount: number | null;
    counted: { denomination: number; count: number }[];
    /** Direction seulement. */
    expected_amount?: number;
    gap_amount?: number;
}

/** Caisse bloquée, pour les vendeurs du site et qui l'a comptée : ni attendu, ni écart. */
export interface BlockedNotice {
    id: string;
    number: string;
    site_id: string;
    site: string;
    blocked_at: string;
    /** C'est le comptage de l'utilisateur. */
    mine: boolean;
    to_explain: boolean;
    /** Son propre comptage seulement. */
    counted_amount?: number;
}

/** « Caisses bloquées », pour le contrôleur du site et la Direction. */
export interface CashBlock {
    /** Identifiant de la session. */
    id: string;
    number: string;
    site: string;
    cashier: string | null;
    counted_by: string | null;
    /** Caisse oubliée, comptée par une autre personne. */
    close_reason: string | null;
    blocked_at: string;
    expected_amount: number;
    counted_amount: number;
    gap_amount: number;
    counted: { denomination: number; count: number }[];
    explanation: { kind: string; text: string; at: string } | null;
    /** Null tant que la caisse est bloquée. */
    report: { cause: string; resolution: string; final_amount: number; gap_amount: number; by: string | null; at: string } | null;
    can_release: boolean;
}

/** Caisse comptée par l'utilisateur, recette à remettre. */
export interface HandoverSession {
    id: string;
    number: string;
    site: string;
    closed_at: string;
    opening_amount: number;
    counted_amount: number;
}

/** Versement d'une remise reçue par le gérant, et pas par la Direction : chez le gérant, ou dans un versement. */
export type HandoverRemittance =
    | { status: 'to_remit' }
    | {
          status: 'pending' | 'confirmed';
          number: string;
          declared_by: string | null;
          declared_at: string;
          received_by: string | null;
          received_at: string | null;
      };

/** Deux confirmations indépendantes : le gérant du site (received_*) et la Direction (direction_*). Montants « ? » : pour la Direction seulement. */
export interface CashHandover {
    id: string;
    number: string;
    session_number: string;
    status: 'pending' | 'confirmed';
    site: string;
    declared_by: string | null;
    declared_at: string;
    received_by: string | null;
    received_at: string | null;
    direction_by: string | null;
    direction_at: string | null;
    can_confirm: boolean;
    remittance: HandoverRemittance | null;
    declared_amount?: number;
    kept_amount?: number;
    received_amount?: number | null;
    gap_amount?: number | null;
    direction_amount?: number | null;
    direction_gap?: number | null;
}

/** Remises reçues par le gérant sur un site, à verser à la Direction. Le total est ce qu'il a lui-même compté. */
export interface RemittanceToDeclare {
    site_id: string;
    site: string;
    remit_amount: number;
    handovers: { number: string; session_number: string; declared_by: string | null; received_at: string }[];
}

/** Versement du gérant à la Direction. Montants « ? » : pour la Direction seulement. */
export interface CashRemittance {
    id: string;
    number: string;
    status: 'pending' | 'confirmed';
    site: string;
    handovers: string[];
    declared_by: string | null;
    declared_at: string;
    received_by: string | null;
    received_at: string | null;
    can_confirm: boolean;
    declared_amount?: number;
    received_amount?: number | null;
    gap_amount?: number | null;
}

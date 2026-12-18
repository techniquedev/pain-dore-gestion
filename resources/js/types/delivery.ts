import { type LotOption } from './stock';

export type DeliveryStatus = 'to_prepare' | 'change_requested' | 'sent' | 'received' | 'cancelled';

interface Place {
    site: string;
    warehouse: string;
}

export interface DeliveryHeader {
    id: string;
    number: string;
    status: DeliveryStatus;
    status_label: string;
    created_at: string;
    sent_at: string | null;
    received_at: string | null;
    from: Place;
    /** Chaque article a son emplacement d'arrivée, sur sa ligne. */
    to: Pick<Place, 'site'>;
}

/** Les quantités (« ? ») n'arrivent que si l'utilisateur a le droit de les voir. */
export interface DeliveryLine {
    id: string;
    product_id: string;
    sku: string;
    name: string;
    stock_unit_short: string;
    stock_unit_plural: string;
    purchase_unit_label: string | null;
    purchase_factor: string | null;
    is_perishable: boolean;
    /** Emplacement d'arrivée sur le site destinataire. */
    location: string;
    location_label: string;
    requested?: string;
    sent?: string | null;
    /** Lots du lieu de départ, pour qui prépare l'envoi. */
    lots?: LotOption[];
    received?: string | null;
    damaged?: string | null;
    damage_reason?: string | null;
    /** Après l'envoi, une ligne par lot parti ; null : article envoyé sans lot. */
    lot_number?: string | null;
    expires_on?: string | null;
    has_photo?: boolean;
    gap?: string | null;
}

export interface DeliveryChange {
    line_id: string;
    article: string;
    stock_unit_short: string;
    stock_unit_plural: string;
    /** null : article ajouté. */
    before: string | null;
    after: string;
    /** Nouvel emplacement d'arrivée, s'il a changé. */
    location: string | null;
}

/** Motif, commentaire et quantités : direction et magasinier général seulement. */
export interface DeliveryEvent {
    id: string;
    type: 'created' | 'updated' | 'change_requested' | 'change_accepted' | 'change_refused' | 'sent' | 'received' | 'cancelled';
    label: string;
    at: string;
    author: string | null;
    reason?: string | null;
    comment?: string | null;
    changes?: DeliveryChange[];
}

export interface DeliveryDetail extends DeliveryHeader {
    /** Renvoyée avec chaque action : le serveur refuse d'agir sur un bon modifié entre-temps. */
    version: number;
    history: DeliveryEvent[];
    created_by: string | null;
    sent_by: string | null;
    received_by: string | null;
    driver_name: string | null;
    vehicle_plate: string | null;
    comment?: string | null;
    lines: DeliveryLine[];
    can: Record<'send' | 'request_change' | 'update' | 'decide' | 'cancel' | 'receive' | 'print', boolean>;
}

export interface AlertRow {
    id: string;
    number: string;
    type: string;
    type_label: string;
    severity: 'high' | 'medium';
    severity_label: string;
    status: 'new' | 'in_progress' | 'closed';
    status_label: string;
    /** Bon de livraison, lot de production, journée d'un atelier, lot en stock, session de caisse ou versement des recettes. */
    subject_type: 'transfer' | 'production_batch' | 'workshop_day' | 'stock_lot' | 'cash_session' | 'cash_remittance';
    subject_id: string;
    subject_number: string;
    /** Faux pour un lot fabriqué sur un autre site que ceux du lecteur. */
    can_open: boolean;
    site: string;
    detail: string;
    /** Ouverte, et de celles que l'utilisateur peut traiter. */
    can_handle: boolean;
    closing_comment: string | null;
    handled_by: string | null;
    created_at: string;
    closed_at: string | null;
}

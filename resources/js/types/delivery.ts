export type DeliveryStatus = 'to_prepare' | 'sent' | 'received' | 'cancelled';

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
    to: Place;
}

/** Les quantités (« ? ») n'arrivent que si l'utilisateur a le droit de les voir. */
export interface DeliveryLine {
    id: string;
    sku: string;
    name: string;
    stock_unit_short: string;
    stock_unit_plural: string;
    purchase_unit_label: string | null;
    purchase_factor: string | null;
    is_perishable: boolean;
    requested?: string;
    sent?: string | null;
    received?: string | null;
    damaged?: string | null;
    damage_reason?: string | null;
    lot_number?: string | null;
    expires_on?: string | null;
    has_photo?: boolean;
    gap?: string | null;
}

export interface DeliveryDetail extends DeliveryHeader {
    created_by: string | null;
    sent_by: string | null;
    received_by: string | null;
    driver_name: string | null;
    vehicle_plate: string | null;
    comment?: string | null;
    lines: DeliveryLine[];
    can: { send: boolean; receive: boolean; print: boolean };
}

export interface AlertRow {
    id: string;
    number: string;
    type_label: string;
    severity: 'high' | 'medium';
    severity_label: string;
    status: 'new' | 'in_progress' | 'closed';
    status_label: string;
    delivery_id: string | null;
    delivery_number: string | null;
    site: string;
    detail: string;
    closing_comment: string | null;
    handled_by: string | null;
    created_at: string;
    closed_at: string | null;
}

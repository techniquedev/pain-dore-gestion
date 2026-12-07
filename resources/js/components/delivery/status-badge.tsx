import { Badge, type BadgeVariant } from '@/shared/badge';
import { type DeliveryStatus } from '@/types/delivery';

const variants: Record<DeliveryStatus, BadgeVariant> = {
    to_prepare: 'warning',
    change_requested: 'danger',
    sent: 'info',
    received: 'success',
    cancelled: 'neutral',
};

export function DeliveryStatusBadge({ status, label }: { status: DeliveryStatus; label: string }) {
    return <Badge variant={variants[status]}>{label}</Badge>;
}

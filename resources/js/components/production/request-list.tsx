import { formatDay } from '@/components/production/batch-parts';
import { FromTo } from '@/components/production/from-to';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { Card } from '@/shared/card';
import { formatDateTime } from '@/shared/format';
import { type MaterialRequest } from '@/types/production';
import { type ReactNode } from 'react';

const variants: Record<MaterialRequest['status'], BadgeVariant> = {
    requested: 'warning',
    prepared: 'info',
    received: 'success',
    cancelled: 'neutral',
};

/** Demandes de matières en cartes : côté responsable de production et côté magasin général. */
export function RequestList({ requests, actions }: { requests: MaterialRequest[]; actions?: (request: MaterialRequest) => ReactNode }) {
    return (
        <div className="grid items-start gap-4 lg:grid-cols-2">
            {requests.map((r) => (
                <Card key={r.id} title={r.number} actions={<Badge variant={variants[r.status]}>{r.status_label}</Badge>}>
                    <FromTo from={r.from} to={`${r.workshop} · ${r.site}`} />
                    <p className="text-pd-muted mt-1 mb-3 text-[13px]">
                        Pour le {formatDay(r.needed_on)}
                        {r.days > 1 && `, ${r.days} jours`}
                        {r.issue_number && ` · bon ${r.issue_number}`}
                    </p>
                    <ul className="divide-pd-line grid divide-y">
                        {r.lines.map((l) => (
                            <li key={l.product_id} className="flex justify-between gap-3 py-2 text-[15px]">
                                <span>{l.name}</span>
                                <span className="text-right font-semibold whitespace-nowrap tabular-nums">
                                    {l.requested_label}
                                    {l.sent_label !== null && l.sent_label !== l.requested_label && (
                                        <span className="text-pd-warning block text-xs">Préparé : {l.sent_label}</span>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <p className="text-pd-muted mt-3 text-xs">
                        Demandé par {r.created_by ?? '—'} le {formatDateTime(r.created_at)}
                    </p>
                    {r.comment && <p className="mt-2 text-sm">{r.comment}</p>}
                    {r.refusal_reason && <p className="text-pd-danger mt-2 text-sm">Bon refusé par l’atelier : {r.refusal_reason}</p>}
                    {r.cancel_reason && <p className="text-pd-muted mt-2 text-sm">Motif : {r.cancel_reason}</p>}
                    {actions?.(r)}
                </Card>
            ))}
        </div>
    );
}

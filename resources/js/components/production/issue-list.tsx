import { FromTo } from '@/components/production/from-to';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { Card } from '@/shared/card';
import { formatDateTime, formatMovementQuantity } from '@/shared/format';
import { type Issue } from '@/types/production';
import { type ReactNode } from 'react';

const variants: Record<Issue['status'], BadgeVariant> = { issued: 'warning', confirmed: 'success', refused: 'danger' };

/** Bons de sortie vers les ateliers, en cartes : lisibles sur tablette des deux côtés (émission, atelier). */
export function IssueList({ issues, actions }: { issues: Issue[]; actions?: (issue: Issue) => ReactNode }) {
    return (
        <div className="grid gap-4 lg:grid-cols-2">
            {issues.map((i) => (
                <Card key={i.id} title={i.number} actions={<Badge variant={variants[i.status]}>{i.status_label}</Badge>}>
                    <FromTo from={i.from} to={`${i.workshop} · ${i.site}`} />
                    <p className="text-pd-muted mt-1 mb-3 text-[13px]">
                        {i.workshop_code}
                        {i.days > 1 && ` · pour ${i.days} jours`}
                        {i.request_number && ` · demande ${i.request_number}`}
                    </p>
                    {i.direct_reason && <p className="mb-3 text-sm">Sortie directe, sans demande. Motif : {i.direct_reason}</p>}
                    <ul className="divide-pd-line grid divide-y">
                        {i.lines.map((l) => (
                            <li key={l.name} className="flex justify-between gap-3 py-2 text-[15px]">
                                <span>
                                    {l.name}
                                    {l.lot_number && l.expires_on && (
                                        <span className="text-pd-muted block text-xs">
                                            Lot {l.lot_number} · DLC {l.expires_on.split('-').reverse().join('/')}
                                        </span>
                                    )}
                                </span>
                                <span className="font-semibold whitespace-nowrap tabular-nums">{formatMovementQuantity(l)}</span>
                            </li>
                        ))}
                    </ul>
                    <p className="text-pd-muted mt-3 text-xs">
                        Émis par {i.created_by ?? '—'} le {formatDateTime(i.created_at)}
                        {i.decided_at && (
                            <>
                                <br />
                                {i.status_label} par {i.decided_by ?? '—'} le {formatDateTime(i.decided_at)}
                            </>
                        )}
                    </p>
                    {i.refusal_reason && <p className="text-pd-danger mt-2 text-sm">Motif : {i.refusal_reason}</p>}
                    {actions?.(i)}
                </Card>
            ))}
        </div>
    );
}

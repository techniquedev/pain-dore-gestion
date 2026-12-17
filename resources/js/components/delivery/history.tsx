import { Card } from '@/shared/card';
import { formatDateTime, formatUnits } from '@/shared/format';
import { type DeliveryChange, type DeliveryEvent } from '@/types/delivery';

/** « PF-0001 · Baguette : 80 pièces → 60 pièces » ; sans avant, l'article vient d'être ajouté. */
export function ChangeList({ changes }: { changes: DeliveryChange[] }) {
    const quantity = (c: DeliveryChange, q: string) => formatUnits(q, c.stock_unit_short, c.stock_unit_plural);

    return (
        <ul className="grid gap-1 text-sm">
            {changes.map((c) => (
                <li key={c.line_id}>
                    {c.article} :{' '}
                    <span className="tabular-nums">
                        {c.before !== null && `${quantity(c, c.before)} → `}
                        <span className="font-semibold">{quantity(c, c.after)}</span>
                        {c.location && `, vers ${c.location}`}
                    </span>
                </li>
            ))}
        </ul>
    );
}

export function DeliveryHistory({ events }: { events: DeliveryEvent[] }) {
    return (
        <Card title="Historique" className="mt-5">
            <ol className="divide-pd-line grid divide-y">
                {events.map((e) => (
                    <li key={e.id} className="grid gap-1 py-3 first:pt-0 last:pb-0">
                        <p className="text-sm">
                            <span className="font-semibold">{e.label}</span>
                            <span className="text-pd-muted">
                                {' '}
                                — {formatDateTime(e.at)}
                                {e.author && ` par ${e.author}`}
                            </span>
                        </p>
                        {e.reason && <p className="text-sm">Motif : {e.reason}</p>}
                        {e.comment && <p className="text-sm whitespace-pre-line">Commentaire : {e.comment}</p>}
                        {e.changes && e.changes.length > 0 && <ChangeList changes={e.changes} />}
                    </li>
                ))}
            </ol>
        </Card>
    );
}

/** Trajet des matières, sur une demande comme sur son bon : lieu de départ, puis atelier et site d'arrivée. */
export function FromTo({ from, to }: { from: string; to: string }) {
    return (
        <dl className="grid grid-cols-[auto_1fr] gap-x-2 gap-y-0.5 text-sm">
            <dt className="text-pd-muted">Depuis :</dt>
            <dd className="text-pd-ink font-semibold">{from}</dd>
            <dt className="text-pd-muted">Vers :</dt>
            <dd className="text-pd-ink font-semibold">{to}</dd>
        </dl>
    );
}

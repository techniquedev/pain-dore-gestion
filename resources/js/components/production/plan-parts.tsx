import { pieces } from '@/components/production/batch-parts';
import { type Column } from '@/shared/data-table';
import { type PlanRow } from '@/types/production';

/** Écart réel / objectif : négatif en rouge, atteint en vert. */
export function GapValue({ row }: { row: PlanRow }) {
    return row.gap === null ? (
        <span className="text-pd-muted">—</span>
    ) : (
        <span className={`font-semibold tabular-nums ${row.gap < 0 ? 'text-pd-danger' : 'text-pd-success'}`}>
            {row.gap > 0 && '+'}
            {pieces(row.gap)}
        </span>
    );
}

export const productColumn: Column<PlanRow> = {
    key: 'product',
    header: 'Produit',
    cell: (r) => (
        <span>
            <span className="font-medium">{r.product}</span>
            <span className="text-pd-muted block text-xs">{r.line_label}</span>
        </span>
    ),
};

/** Réel, écart, en cours et commandé d'un produit, pour un jour. */
export const progressColumns: Column<PlanRow>[] = [
    {
        key: 'actual',
        header: 'Réel',
        align: 'right',
        cell: (r) => (
            <span className="tabular-nums">
                {pieces(r.actual)}
                {r.in_progress > 0 && <span className="text-pd-muted block text-xs whitespace-nowrap">{pieces(r.in_progress)} en cours</span>}
            </span>
        ),
    },
    { key: 'gap', header: 'Écart', align: 'right', cell: (r) => <GapValue row={r} /> },
    {
        key: 'ordered',
        header: 'Commandé',
        align: 'right',
        cell: (r) => <span className="tabular-nums">{r.ordered === 0 ? '—' : pieces(r.ordered)}</span>,
    },
];

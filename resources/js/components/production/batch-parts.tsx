import { Badge, type BadgeVariant } from '@/shared/badge';
import { type Column } from '@/shared/data-table';
import { formatDateTime, formatQuantity, formatUnits } from '@/shared/format';
import { type Batch, type BatchStatus, type ProductionTotal } from '@/types/production';
import { Link } from '@inertiajs/react';

const variants: Record<BatchStatus, BadgeVariant> = {
    created: 'neutral',
    handed: 'warning',
    in_oven: 'warning',
    baked: 'info',
    dispatched: 'info',
    closed: 'success',
};

export function BatchStatusBadge({ batch }: { batch: Pick<Batch, 'status' | 'status_label'> }) {
    return <Badge variant={variants[batch.status]}>{batch.status_label}</Badge>;
}

export const pieces = (n: number) => formatQuantity(String(n));
const dash = <span className="text-pd-muted">—</span>;

/** Jour AAAA-MM-JJ -> JJ/MM/AAAA, sans passer par un fuseau horaire. */
export const formatDay = (day: string | null) => (day ? day.split('-').reverse().join('/') : '—');

export const batchColumn: Column<Batch> = {
    key: 'number',
    header: 'Lot',
    cell: (b) => (
        <span className="whitespace-nowrap">
            <Link href={route('production.batches.show', b.id)} className="text-pd-accent hover:text-pd-accent-strong font-semibold">
                {b.number}
            </Link>
            <span className="text-pd-muted block text-xs tabular-nums">{formatDateTime(b.produced_at)}</span>
        </span>
    ),
};

export const productsColumn: Column<Batch> = {
    key: 'products',
    header: 'Produits',
    className: 'min-w-48',
    cell: (b) => (
        <ul className="grid gap-0.5">
            {b.lines.map((l) => (
                <li key={l.id}>
                    {l.product} <span className="text-pd-muted tabular-nums">× {pieces(l.shaped)}</span>
                </li>
            ))}
        </ul>
    ),
};

export const statusColumn: Column<Batch> = { key: 'status', header: 'Statut', cell: (b) => <BatchStatusBadge batch={b} /> };

export const resultColumn: Column<Batch> = {
    key: 'result',
    header: 'Conformes / rebuts',
    align: 'right',
    cell: (b) =>
        b.good === null ? (
            dash
        ) : (
            <span className="whitespace-nowrap tabular-nums">
                {pieces(b.good)} / {pieces(b.scrap ?? 0)}
                {b.scrap_percent !== null && (
                    <span className={b.high_scrap ? 'text-pd-danger block text-xs font-semibold' : 'text-pd-muted block text-xs'}>
                        {formatQuantity(b.scrap_percent)} % de rebuts
                    </span>
                )}
            </span>
        ),
};

export const yieldColumn: Column<Batch> = {
    key: 'yield',
    header: 'Rendement',
    align: 'right',
    cell: (b) =>
        b.yield === null || b.bags === null ? (
            dash
        ) : (
            <span className="whitespace-nowrap tabular-nums">
                <span className={b.low_yield ? 'text-pd-danger font-semibold' : undefined}>{formatQuantity(b.yield)} EPS/sac</span>
                <span className="text-pd-muted block text-xs">{formatUnits(b.bags, 'sac', 'sacs')}</span>
            </span>
        ),
};

export const peopleColumn: Column<Batch> = {
    key: 'people',
    header: 'Boulanger / enfourneur',
    cell: (b) => (
        <span>
            {b.kneaded_by ?? '—'}
            {b.line === 'bakery' && <span className="text-pd-muted block text-xs">Four : {b.baked_by ?? b.oven_by ?? 'à faire'}</span>}
        </span>
    ),
};

/** Colonnes d'un tableau de totaux (tableau de bord et écran Production). */
export function totalColumns(header: string, options: { day?: boolean; others?: boolean } = {}): Column<ProductionTotal>[] {
    return [
        {
            key: 'label',
            header,
            className: 'min-w-40',
            cell: (t) => <span className="font-medium">{options.day ? formatDay(t.label) : t.label}</span>,
        },
        { key: 'kneadings', header: 'Pétrissées', align: 'right', cell: (t) => <span className="tabular-nums">{t.kneadings}</span> },
        { key: 'shaped', header: 'Pâtons', align: 'right', cell: (t) => <span className="tabular-nums">{pieces(t.shaped)}</span> },
        {
            key: 'yield',
            header: 'Rendement',
            align: 'right',
            cell: (t) => (t.yield === null ? dash : <span className="whitespace-nowrap tabular-nums">{formatQuantity(t.yield)} EPS/sac</span>),
        },
        {
            key: 'result',
            header: 'Pains cuits / rebuts',
            align: 'right',
            cell: (t) => (
                <span className="whitespace-nowrap tabular-nums">
                    {pieces(t.good)} / {pieces(t.scrap)}
                    {t.scrap_percent !== null && <span className="text-pd-muted"> ({formatQuantity(t.scrap_percent)} %)</span>}
                </span>
            ),
        },
        ...(options.others === false
            ? []
            : [
                  {
                      key: 'others',
                      header: 'Pâtisserie, yaourts, glaces',
                      cell: (t: ProductionTotal) =>
                          t.others.length === 0 ? dash : t.others.map((o) => `${o.category} ${pieces(o.quantity)}`).join(' · '),
                  },
              ]),
    ];
}

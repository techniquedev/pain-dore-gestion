import { SCREEN_ICONS } from '@/components/app/navigation';
import { pieces } from '@/components/production/batch-parts';
import AppLayout from '@/layouts/app-layout';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { formatDateTime } from '@/shared/format';
import { KpiCard } from '@/shared/kpi-card';
import { PageHeader } from '@/shared/page-header';
import { type Scrap } from '@/types/production';
import { Link } from '@inertiajs/react';

type Row = Scrap & { batch_id: string; batch_number: string; created_at: string; product: string };

const REASONS: [Scrap['reason'], string][] = [
    ['burnt', 'Brûlé'],
    ['deformed', 'Déformé'],
    ['dropped', 'Tombé'],
    ['other', 'Autre'],
];

const columns: Column<Row>[] = [
    {
        key: 'batch',
        header: 'Lot',
        cell: (s) => (
            <span className="whitespace-nowrap">
                <Link href={route('production.batches.show', s.batch_id)} className="text-pd-accent hover:text-pd-accent-strong font-semibold">
                    {s.batch_number}
                </Link>
                <span className="text-pd-muted block text-xs tabular-nums">{formatDateTime(s.created_at)}</span>
            </span>
        ),
    },
    { key: 'product', header: 'Format', cell: (s) => s.product },
    {
        key: 'reason',
        header: 'Motif',
        cell: (s) => (
            <span>
                {s.reason_label}
                {s.note && <span className="text-pd-muted block text-xs">{s.note}</span>}
            </span>
        ),
    },
    { key: 'quantity', header: 'Quantité', align: 'right', cell: (s) => <span className="tabular-nums">{pieces(s.quantity)}</span> },
    {
        key: 'photo',
        header: 'Photo',
        cell: (s) => (
            <a
                href={route('production.batches.photo', [s.batch_id, s.id])}
                target="_blank"
                rel="noreferrer"
                className="text-pd-accent hover:text-pd-accent-strong font-semibold"
            >
                Voir
            </a>
        ),
    },
];

/** Rebuts des lots que l'opérateur a faits, reçus au four ou cuits. */
export default function Scraps({ scraps }: { scraps: Row[] }) {
    return (
        <AppLayout title="Suivi des rebuts">
            <PageHeader icon={SCREEN_ICONS.scraps} title="Suivi des rebuts" subtitle="Les rebuts des lots sur lesquels vous avez travaillé" />
            <div className="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4">
                {REASONS.map(([reason, label]) => (
                    <KpiCard
                        key={reason}
                        label={label}
                        value={pieces(scraps.filter((s) => s.reason === reason).reduce((sum, s) => sum + s.quantity, 0))}
                    />
                ))}
            </div>
            <DataTable
                columns={columns}
                rows={scraps}
                rowKey={(s) => s.id}
                empty={<EmptyState icon={SCREEN_ICONS.scraps}>Aucun rebut déclaré.</EmptyState>}
            />
        </AppLayout>
    );
}

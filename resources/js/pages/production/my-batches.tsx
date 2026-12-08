import { SCREEN_ICONS } from '@/components/app/navigation';
import { batchColumn, formatDay, productsColumn, resultColumn, statusColumn } from '@/components/production/batch-parts';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { PageHeader } from '@/shared/page-header';
import { type Batch } from '@/types/production';

/** Jours avant la date limite, d'après la date du jour à Porto-Novo. */
function daysLeft(expiresOn: string): number {
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Porto-Novo' }).format(new Date());

    return Math.round((Date.parse(expiresOn) - Date.parse(today)) / 86_400_000);
}

function Expiry({ day }: { day: string | null }) {
    if (day === null) return <>—</>;
    const left = daysLeft(day);

    return (
        <span className="grid justify-items-start gap-1 whitespace-nowrap tabular-nums">
            {formatDay(day)}
            {left < 0 ? (
                <Badge variant="danger">Périmé</Badge>
            ) : (
                left <= 2 && <Badge variant="warning">{left === 0 ? 'Aujourd’hui' : `J-${left}`}</Badge>
            )}
        </span>
    );
}

const expiryColumns: Column<Batch>[] = [
    { key: 'made', header: 'Fabriqué le', cell: (b) => <span className="tabular-nums">{formatDay(b.manufactured_on)}</span> },
    { key: 'expires', header: 'Date limite', cell: (b) => <Expiry day={b.expires_on} /> },
];

/** « Mes lots » du boulanger, « Mes lots et péremptions » du pâtissier. */
export default function MyBatches({ kind, batches }: { kind: 'bakery' | 'pastry'; batches: Batch[] }) {
    const bakery = kind === 'bakery';
    const rows = bakery ? batches : [...batches].sort((a, b) => (b.expires_on ?? '').localeCompare(a.expires_on ?? ''));

    return (
        <AppLayout title={bakery ? 'Mes lots' : 'Mes lots et péremptions'}>
            <PageHeader
                icon={bakery ? SCREEN_ICONS.my_batches : SCREEN_ICONS.expiries}
                title={bakery ? 'Mes lots' : 'Mes lots et péremptions'}
                subtitle={bakery ? 'Les lots que vous avez pétris ou cuits' : 'Les lots que vous avez fabriqués, avec leur date limite'}
            />
            <DataTable
                columns={
                    bakery ? [batchColumn, productsColumn, statusColumn, resultColumn] : [batchColumn, productsColumn, ...expiryColumns, statusColumn]
                }
                rows={rows}
                rowKey={(b) => b.id}
                empty={<EmptyState icon={SCREEN_ICONS.my_batches}>Aucun lot pour le moment.</EmptyState>}
            />
        </AppLayout>
    );
}

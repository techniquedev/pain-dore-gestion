import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { batchColumn, formatDay, productsColumn, resultColumn, statusColumn } from '@/components/production/batch-parts';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type SharedData } from '@/types';
import { type Batch } from '@/types/production';
import { router, usePage } from '@inertiajs/react';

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

/** Boulanger : remettre ses pâtons à l'enfourneur de son site. */
const handColumn: Column<Batch> = {
    key: 'hand',
    header: <span className="sr-only">Remise</span>,
    align: 'right',
    cell: (b) =>
        b.status === 'created' && (
            <OnlineOnly>
                <Button className="h-11" onClick={() => router.post(route('production.batches.hand', b.id), {}, { preserveScroll: true })}>
                    Remettre à l’enfourneur
                </Button>
            </OnlineOnly>
        ),
};

/** « Mes lots » du boulanger et de l'enfourneur, « Mes lots et péremptions » du pâtissier. */
export default function MyBatches({ kind, batches }: { kind: 'bakery' | 'oven' | 'pastry'; batches: Batch[] }) {
    const { errors } = usePage<SharedData>().props;
    const bakery = kind !== 'pastry';
    const rows = bakery ? batches : [...batches].sort((a, b) => (b.expires_on ?? '').localeCompare(a.expires_on ?? ''));

    return (
        <AppLayout title={bakery ? 'Mes lots' : 'Mes lots et péremptions'}>
            <PageHeader
                icon={bakery ? SCREEN_ICONS.my_batches : SCREEN_ICONS.expiries}
                title={bakery ? 'Mes lots' : 'Mes lots et péremptions'}
                subtitle={
                    kind === 'bakery'
                        ? 'Remettez vos pâtons à l’enfourneur dès qu’ils sont prêts'
                        : kind === 'oven'
                          ? 'Les lots que vous avez reçus au four ou cuits'
                          : 'Les lots que vous avez fabriqués, avec leur date limite'
                }
            />
            <FormError>{errors.action}</FormError>
            <DataTable
                columns={
                    bakery
                        ? [batchColumn, productsColumn, statusColumn, resultColumn, ...(kind === 'bakery' ? [handColumn] : [])]
                        : [batchColumn, productsColumn, ...expiryColumns, statusColumn]
                }
                rows={rows}
                rowKey={(b) => b.id}
                empty={<EmptyState icon={SCREEN_ICONS.my_batches}>Aucun lot pour le moment.</EmptyState>}
            />
        </AppLayout>
    );
}

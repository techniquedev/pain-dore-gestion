import { SCREEN_ICONS } from '@/components/app/navigation';
import { batchColumn, productsColumn, resultColumn, yieldColumn } from '@/components/production/batch-parts';
import AppLayout from '@/layouts/app-layout';
import { DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { PageHeader } from '@/shared/page-header';
import { type Batch } from '@/types/production';

/** Historique et rendement du boulanger : une ligne par pétrissée. */
export default function Yields({ batches }: { batches: Batch[] }) {
    return (
        <AppLayout title="Historique et rendement">
            <PageHeader
                icon={SCREEN_ICONS.yields}
                title="Historique et rendement"
                subtitle="Rendement = équivalents pain standard (146 g de pâte) par sac de farine de 50 kg"
            />
            <DataTable
                columns={[batchColumn, productsColumn, yieldColumn, resultColumn]}
                rows={batches}
                rowKey={(b) => b.id}
                empty={<EmptyState icon={SCREEN_ICONS.yields}>Aucune pétrissée pour le moment.</EmptyState>}
            />
        </AppLayout>
    );
}

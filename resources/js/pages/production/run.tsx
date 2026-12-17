import { SCREEN_ICONS } from '@/components/app/navigation';
import { WorkshopSelect } from '@/components/production/run-fields';
import { RunForm } from '@/components/production/run-form';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type Option } from '@/types';
import { type ProductionForm } from '@/types/production';
import { useState } from 'react';

/** Pâtissier, producteur laitier : le choix de la catégorie donne l'atelier, ses matières et les produits à déclarer. */
export default function Run({ form, reasons }: { form: ProductionForm; reasons: Option[] }) {
    const categories = [...new Map(form.products.map((p) => [p.category_id ?? '', p])).values()].filter((p) =>
        form.workshops.some((w) => w.line === p.line),
    );
    const [category, setCategory] = useState(categories[0]?.category_id ?? '');
    const [workshopId, setWorkshopId] = useState('');
    const products = form.products.filter((p) => (p.category_id ?? '') === category);
    const workshops = form.workshops.filter((w) => w.line === products[0]?.line);
    const workshop = workshops.find((w) => w.id === workshopId) ?? workshops[0];

    return (
        <AppLayout title="Nouvelle production">
            <PageHeader
                icon={SCREEN_ICONS.workshop_run}
                title="Nouvelle production"
                subtitle="Un lot est créé par produit ; vous le répartissez ensuite par site"
            />
            {workshop ? (
                <div className="grid gap-5">
                    <div className="overflow-x-auto">
                        <SegmentedControl
                            label="Catégorie"
                            options={categories.map((c) => ({ value: c.category_id ?? '', label: c.category ?? 'Autres' }))}
                            value={category}
                            onChange={setCategory}
                        />
                    </div>
                    <WorkshopSelect workshops={workshops} value={workshop.id} onChange={setWorkshopId} />
                    <RunForm
                        key={`${category}-${workshop.id}`}
                        url={route('production.run.store')}
                        workshop={workshop}
                        products={products}
                        productsTitle="Pièces conformes et rebuts"
                        reasons={reasons}
                        productHint={(p) =>
                            p.shelf_life_days === null ? null : `Se conserve ${p.shelf_life_days} ${p.shelf_life_days >= 2 ? 'jours' : 'jour'}`
                        }
                        expiries={workshop.line === 'dairy'}
                        submitLabel="Valider la production"
                    />
                </div>
            ) : (
                <Card>
                    <EmptyState icon={SCREEN_ICONS.workshop_run}>Aucun atelier ou aucun produit disponible pour votre site.</EmptyState>
                </Card>
            )}
        </AppLayout>
    );
}

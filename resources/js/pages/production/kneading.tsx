import { SCREEN_ICONS } from '@/components/app/navigation';
import { type MaterialEntries, type ProductEntries, WorkshopSelect } from '@/components/production/run-fields';
import { RunForm } from '@/components/production/run-form';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { formatQuantity } from '@/shared/format';
import { PageHeader } from '@/shared/page-header';
import { type ProductionForm, type Workshop, type WorkshopProduct } from '@/types/production';
import { useState } from 'react';

const EPS_GRAMS = 146;
const BAG_GRAMS = 50_000;

const grams = (value: string) => Math.round(Number(value.replace(',', '.')) * 1000) || 0;

/** Aperçu du calcul (RG-01) ; le serveur refait le calcul exact à la validation. */
function preview(workshop: Workshop, products: WorkshopProduct[], materials: MaterialEntries, made: ProductEntries) {
    const dough = products.reduce((sum, p) => sum + Number(made[p.id] || 0) * Number(p.grams ?? 0), 0);
    const flour = workshop.materials
        .filter((m) => m.is_flour)
        .reduce((sum, m) => {
            const entry = materials[m.id];
            const base = entry ? grams(entry.quantity) * (entry.unit === 'purchase' ? Number(m.purchase_factor ?? 1) : 1) : 0;

            return sum + (m.stock_unit_code === 'g' ? base / 1000 : base);
        }, 0);

    return {
        pieces: products.reduce((sum, p) => sum + Number(made[p.id] || 0), 0),
        dough: (dough / 1000).toFixed(1),
        eps: (dough / EPS_GRAMS).toFixed(0),
        perBag: flour > 0 ? (dough / EPS_GRAMS / (flour / BAG_GRAMS)).toFixed(0) : null,
    };
}

/** Boulanger : matières consommées et baguettes façonnées par format. */
export default function Kneading({ form }: { form: ProductionForm }) {
    const [workshopId, setWorkshopId] = useState(form.workshops[0]?.id ?? '');
    const workshop = form.workshops.find((w) => w.id === workshopId);
    const products = form.products.filter((p) => p.grams !== null);

    return (
        <AppLayout title="Nouvelle pétrissée">
            <PageHeader
                icon={SCREEN_ICONS.kneading}
                title="Nouvelle pétrissée"
                subtitle="Les matières utilisées, puis les baguettes façonnées par format"
            />
            {workshop ? (
                <div className="grid gap-5">
                    <WorkshopSelect workshops={form.workshops} value={workshopId} onChange={setWorkshopId} />
                    <RunForm
                        key={workshop.id}
                        url={route('production.kneading.store')}
                        workshop={workshop}
                        products={products}
                        productsTitle="Baguettes façonnées"
                        productHint={(p) => `${formatQuantity(p.grams ?? '0')} g de pâte`}
                        submitLabel="Valider la pétrissée"
                        summary={(materials, made) => {
                            const s = preview(workshop, products, materials, made);

                            return (
                                <dl className="border-pd-line grid grid-cols-2 gap-4 rounded-[14px] border bg-white px-6 py-5 sm:grid-cols-4">
                                    <Figure label="Baguettes façonnées" value={formatQuantity(String(s.pieces))} />
                                    <Figure label="Poids de pâte" value={formatQuantity(s.dough, 'kg')} />
                                    <Figure label="Équivalent pain standard" value={formatQuantity(s.eps, 'EPS')} />
                                    <Figure label="Rendement" value={s.perBag === null ? '—' : formatQuantity(s.perBag, 'EPS/sac')} />
                                </dl>
                            );
                        }}
                    />
                </div>
            ) : (
                <Card>
                    <EmptyState icon={SCREEN_ICONS.kneading}>Votre site n’a pas d’atelier boulangerie actif.</EmptyState>
                </Card>
            )}
        </AppLayout>
    );
}

function Figure({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <dt className="text-pd-muted text-[13px]">{label}</dt>
            <dd className="text-pd-ink text-xl font-bold tabular-nums">{value}</dd>
        </div>
    );
}

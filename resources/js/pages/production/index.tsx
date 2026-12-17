import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import {
    batchColumn,
    peopleColumn,
    productsColumn,
    resultColumn,
    statusColumn,
    totalColumns,
    yieldColumn,
} from '@/components/production/batch-parts';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { Field, NativeSelect } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type Batch, type ProductionTotal, type ThresholdKey, type ThresholdValues } from '@/types/production';
import { type SiteOption } from '@/types/stock';
import { router, useForm } from '@inertiajs/react';
import { SlidersHorizontal } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type By = 'site' | 'day' | 'baker';

interface ThresholdData {
    /** Valeurs appliquées à un site sans réglage propre. */
    defaults: Record<ThresholdKey, string>;
    global: ThresholdValues;
    sites: { id: string; values: ThresholdValues }[];
}

interface Props {
    filters: { site: string | null; baker: string | null; from: string; to: string };
    sites: SiteOption[];
    bakers: { id: string; name: string }[];
    totals: Record<By, ProductionTotal[]>;
    batches: Batch[];
    /** Direction seulement. */
    thresholds: ThresholdData | null;
}

const TOTALS: Record<By, { label: string; columns: Column<ProductionTotal>[] }> = {
    site: { label: 'Par site', columns: totalColumns('Site') },
    day: { label: 'Par jour', columns: totalColumns('Jour', { day: true }) },
    baker: { label: 'Par boulanger', columns: totalColumns('Boulanger (pétrissée)', { others: false }) },
};

const siteColumn: Column<Batch> = { key: 'site', header: 'Site', cell: (b) => <span className="whitespace-nowrap">{b.site}</span> };

/** Production en lecture : direction et responsable de production (tous les sites), gérant (le sien). */
export default function ProductionIndex({ filters, sites, bakers, totals, batches, thresholds }: Props) {
    const [by, setBy] = useState<By>('site');
    const [editing, setEditing] = useState(false);
    const visit = (patch: Partial<Props['filters']>) =>
        router.get(route('production.index'), Object.fromEntries(Object.entries({ ...filters, ...patch }).filter(([, v]) => v)), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

    return (
        <AppLayout title="Production">
            <PageHeader
                icon={SCREEN_ICONS.production}
                title="Production"
                subtitle="Lots, rendements et rebuts"
                actions={
                    thresholds && (
                        <Button variant="outline" onClick={() => setEditing(true)}>
                            <SlidersHorizontal className="size-4" /> Seuils de contrôle
                        </Button>
                    )
                }
            />
            <div className="mb-6 flex flex-wrap items-end gap-3">
                {sites.length > 1 && (
                    <Field id="f-site" label="Site">
                        <NativeSelect id="f-site" value={filters.site ?? ''} onChange={(e) => visit({ site: e.target.value || null })}>
                            <option value="">Tous les sites</option>
                            {sites.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.code} · {s.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                )}
                <Field id="f-from" label="Du">
                    <Input id="f-from" type="date" value={filters.from} onChange={(e) => e.target.value && visit({ from: e.target.value })} />
                </Field>
                <Field id="f-to" label="Au">
                    <Input id="f-to" type="date" value={filters.to} onChange={(e) => e.target.value && visit({ to: e.target.value })} />
                </Field>
                <Field id="f-baker" label="Boulanger">
                    <NativeSelect id="f-baker" value={filters.baker ?? ''} onChange={(e) => visit({ baker: e.target.value || null })}>
                        <option value="">Tous</option>
                        {bakers.map((b) => (
                            <option key={b.id} value={b.id}>
                                {b.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>

            <section>
                <SegmentedControl
                    label="Regrouper"
                    className="mb-3"
                    options={(Object.keys(TOTALS) as By[]).map((value) => ({ value, label: TOTALS[value].label }))}
                    value={by}
                    onChange={setBy}
                />
                <DataTable columns={TOTALS[by].columns} rows={totals[by]} rowKey={(t) => t.key} empty="Aucune production sur la période." />
            </section>

            <section className="mt-8">
                <h2 className="text-pd-ink mb-3 text-base font-semibold">Lots</h2>
                <DataTable
                    columns={[
                        batchColumn,
                        ...(sites.length > 1 ? [siteColumn] : []),
                        productsColumn,
                        peopleColumn,
                        yieldColumn,
                        resultColumn,
                        statusColumn,
                    ]}
                    rows={batches}
                    rowKey={(b) => b.id}
                    rowTone={(b) => (b.low_yield || b.high_scrap ? 'danger' : null)}
                    empty={<EmptyState icon={SCREEN_ICONS.production}>Aucun lot sur la période.</EmptyState>}
                />
            </section>
            {editing && thresholds && <ThresholdDialog data={thresholds} sites={sites} onClose={() => setEditing(false)} />}
        </AppLayout>
    );
}

const FIELDS: { key: ThresholdKey; label: string; hint: string }[] = [
    { key: 'min_eps_per_bag', label: 'Rendement minimum (EPS par sac)', hint: 'Alerte en dessous.' },
    { key: 'max_scrap_percent', label: 'Taux de rebut maximum (%)', hint: 'Alerte au-dessus, par lot.' },
    { key: 'max_recipe_gap_percent', label: 'Écart maximum avec la recette (%)', hint: 'Pâtisserie, yaourts et glaces, par matière.' },
    { key: 'max_consumption_gap_percent', label: 'Écart maximum sorti / consommé (%)', hint: 'Contrôle de fin de journée, par matière.' },
    {
        key: 'max_cash_gap',
        label: 'Écart de caisse toléré (FCFA)',
        hint: 'À la clôture d’une caisse. Alerte au-dessus, en manquant comme en excédent.',
    },
];

function ThresholdDialog({ data: thresholds, sites, onClose }: { data: ThresholdData; sites: SiteOption[]; onClose: () => void }) {
    const valuesOf = (siteId: string) => {
        const values = siteId === '' ? thresholds.global : thresholds.sites.find((s) => s.id === siteId)?.values;

        return Object.fromEntries(FIELDS.map(({ key }) => [key, values?.[key] ?? ''])) as Record<ThresholdKey, string>;
    };
    const { data, setData, post, processing, errors } = useForm({ site_id: '', ...valuesOf('') });
    const formErrors = errors as Record<string, string | undefined>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('production.thresholds'), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92dvh] overflow-y-auto">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Seuils de contrôle</DialogTitle>
                        <DialogDescription>
                            Un champ vide reprend la valeur indiquée en gris. Les lots et les caisses déjà enregistrés ne changent pas.
                        </DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <Field id="t-site" label="S’applique à">
                            <NativeSelect
                                id="t-site"
                                value={data.site_id}
                                onChange={(e) => setData({ site_id: e.target.value, ...valuesOf(e.target.value) })}
                            >
                                <option value="">Tous les sites</option>
                                {sites.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.code} · {s.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        {FIELDS.map((f) => (
                            <Field key={f.key} id={f.key} label={f.label} hint={f.hint} error={formErrors[f.key]}>
                                <Input
                                    id={f.key}
                                    inputMode="decimal"
                                    placeholder={thresholds.defaults[f.key]}
                                    value={data[f.key]}
                                    onChange={(e) => setData(f.key, e.target.value.replace(/[^\d.,]/g, ''))}
                                />
                            </Field>
                        ))}
                        <FormError>{formErrors.action}</FormError>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                Enregistrer
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

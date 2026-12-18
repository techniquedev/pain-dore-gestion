import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { productColumn, progressColumns } from '@/components/production/plan-parts';
import { digits } from '@/components/production/result-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { Field } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type PlanSite } from '@/types/production';
import { router, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

/** Responsable de production (son site) ou direction (tous) : objectif par site et par produit, comparé aux pièces conformes du jour. */
export default function Targets({ day, today, sites }: { day: string; today: string; sites: PlanSite[] }) {
    return (
        <AppLayout title="Objectifs du jour">
            <PageHeader
                icon={SCREEN_ICONS.targets}
                title="Objectifs du jour"
                subtitle="Par site de production et par produit. Le réel compte les pièces conformes déclarées."
                actions={
                    <Field id="day" label="Jour">
                        <Input
                            id="day"
                            type="date"
                            value={day}
                            onChange={(e) =>
                                e.target.value && router.get(route('production.targets'), { date: e.target.value }, { preserveScroll: true })
                            }
                        />
                    </Field>
                }
            />
            {sites.length === 0 ? (
                <Card>
                    <EmptyState icon={SCREEN_ICONS.targets}>Aucun site de production. La Direction les choisit dans Sites & emplacements.</EmptyState>
                </Card>
            ) : (
                <div className="grid gap-8">
                    {sites.map((s) => (
                        <SiteTargets key={`${s.id}-${day}-${s.rows.map((r) => r.target).join('-')}`} site={s} day={day} editable={day >= today} />
                    ))}
                </div>
            )}
        </AppLayout>
    );
}

function SiteTargets({ site, day, editable }: { site: PlanSite; day: string; editable: boolean }) {
    const { data, setData, post, processing, errors, isDirty } = useForm({
        site_id: site.id,
        date: day,
        targets: site.rows.map((r) => ({ product_id: r.product_id, quantity: r.target === 0 ? '' : String(r.target) })),
    });
    const quantity = (id: string) => data.targets.find((t) => t.product_id === id)?.quantity ?? '';
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('production.targets.store'), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit}>
            <OnlineFieldset>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-pd-ink text-base font-semibold">{site.label}</h2>
                    {editable && (
                        <OnlineOnly>
                            <Button type="submit" disabled={processing || !isDirty}>
                                Enregistrer les objectifs
                            </Button>
                        </OnlineOnly>
                    )}
                </div>
                <FormError>{(errors as Record<string, string | undefined>).action ?? Object.values(errors)[0]}</FormError>
                <DataTable
                    columns={[
                        productColumn,
                        {
                            key: 'target',
                            header: 'Objectif',
                            align: 'right',
                            cell: (r) => (
                                <Input
                                    aria-label={`Objectif de ${r.product}, ${site.label}`}
                                    inputMode="numeric"
                                    placeholder="0"
                                    disabled={!editable}
                                    value={quantity(r.product_id)}
                                    onChange={(e) =>
                                        setData(
                                            'targets',
                                            data.targets.map((t) => (t.product_id === r.product_id ? { ...t, quantity: digits(e.target.value) } : t)),
                                        )
                                    }
                                    className="ml-auto w-28 text-right tabular-nums"
                                />
                            ),
                        },
                        ...progressColumns,
                    ]}
                    rows={site.rows}
                    rowKey={(r) => r.product_id}
                />
            </OnlineFieldset>
        </form>
    );
}

import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { formatDay, pieces } from '@/components/production/batch-parts';
import { productColumn, progressColumns } from '@/components/production/plan-parts';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { Card } from '@/shared/card';
import { DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type SharedData } from '@/types';
import { type Order, type PlanSite } from '@/types/production';
import { router, usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';

/** Boulanger, pâtissier : objectifs du jour de leur site et commandes à préparer. */
export default function Todo({ day, sites, orders }: { day: string; sites: PlanSite[]; orders: Order[] }) {
    const { errors } = usePage<SharedData>().props;
    const [processing, setProcessing] = useState(false);
    const ready = (line: string) =>
        router.post(
            route('production.orders.ready', line),
            {},
            { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) },
        );

    return (
        <AppLayout title="À produire">
            <PageHeader icon={SCREEN_ICONS.todo} title="À produire" subtitle={`Objectifs du ${formatDay(day)} et commandes à préparer`} />
            <FormError>{errors.action}</FormError>
            <div className="grid gap-8">
                {sites.map((s) => (
                    <section key={s.id}>
                        <h2 className="text-pd-ink mb-3 text-base font-semibold">Objectifs · {s.label}</h2>
                        <DataTable
                            columns={[
                                productColumn,
                                {
                                    key: 'target',
                                    header: 'Objectif',
                                    align: 'right',
                                    cell: (r) => <span className="text-lg font-bold tabular-nums">{r.target === 0 ? '—' : pieces(r.target)}</span>,
                                },
                                ...progressColumns,
                            ]}
                            rows={s.rows}
                            rowKey={(r) => r.product_id}
                            empty="Aucun objectif fixé pour aujourd’hui."
                        />
                    </section>
                ))}
                <section>
                    <h2 className="text-pd-ink mb-3 text-base font-semibold">Commandes</h2>
                    {orders.length === 0 ? (
                        <Card>
                            <EmptyState icon={SCREEN_ICONS.orders}>Aucune commande à préparer.</EmptyState>
                        </Card>
                    ) : (
                        <div className="grid items-start gap-4 lg:grid-cols-2">
                            {orders.map((o) => (
                                <Card
                                    key={o.id}
                                    title={`${o.number} · ${o.customer}`}
                                    actions={<Badge variant={o.deliver_on <= day ? 'danger' : 'warning'}>Pour le {formatDay(o.deliver_on)}</Badge>}
                                >
                                    {o.comment && <p className="text-pd-muted -mt-2 mb-3 text-sm">{o.comment}</p>}
                                    <ul className="divide-pd-line grid divide-y">
                                        {o.lines.map((l) => (
                                            <li key={l.id} className="flex items-center justify-between gap-3 py-2 text-[15px]">
                                                <span>
                                                    {l.product} <strong className="tabular-nums">× {pieces(l.quantity)}</strong>
                                                </span>
                                                {l.ready ? (
                                                    <Badge variant="success">Prête</Badge>
                                                ) : (
                                                    <OnlineOnly>
                                                        <Button variant="outline" className="h-12" disabled={processing} onClick={() => ready(l.id)}>
                                                            <Check className="size-4" /> C’est prêt
                                                        </Button>
                                                    </OnlineOnly>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                </Card>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}

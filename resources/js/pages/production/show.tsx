import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { BatchStatusBadge, formatDay, pieces } from '@/components/production/batch-parts';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { DataTable } from '@/shared/data-table';
import { formatDateTime, formatQuantity, formatUnits } from '@/shared/format';
import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type SharedData } from '@/types';
import { type BatchDetail } from '@/types/production';
import { Link, router, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

/** Fiche d'un lot : qui, quoi, matières, rendement, rebuts avec photos. */
export default function BatchShow({ batch }: { batch: BatchDetail }) {
    const { errors } = usePage<SharedData>().props;
    const bakery = batch.line === 'bakery';
    const pendingQuantity = batch.expected_pieces !== null && batch.good === null;
    const hasExpected = batch.materials.some((m) => m.expected !== undefined);
    const hasUnissued = batch.materials.some((m) => m.unissued !== undefined);
    const facts: [string, ReactNode][] = [
        ['Site', batch.site],
        [bakery ? 'Pétrissée' : 'Fabrication', `${batch.kneaded_by ?? '—'}, ${formatDateTime(batch.produced_at)}`],
        ...(bakery
            ? ([
                  ['Mise au four', formatDateTime(batch.oven_at)],
                  ['Cuisson', batch.baked_at ? `${batch.baked_by ?? '—'}, ${formatDateTime(batch.baked_at)}` : '—'],
                  [
                      'Rendement',
                      batch.yield && batch.bags && batch.eps ? (
                          <span className={batch.low_yield ? 'text-pd-danger font-semibold' : undefined}>
                              {formatQuantity(batch.yield)} EPS/sac ({formatQuantity(batch.eps)} EPS, {formatUnits(batch.bags, 'sac', 'sacs')})
                          </span>
                      ) : (
                          '—'
                      ),
                  ],
                  [
                      'Taux de rebut',
                      batch.scrap_percent === null ? (
                          '—'
                      ) : (
                          <span className={batch.high_scrap ? 'text-pd-danger font-semibold' : undefined}>
                              {formatQuantity(batch.scrap_percent)} %
                          </span>
                      ),
                  ],
              ] as [string, ReactNode][])
            : ([
                  ['Fabriqué le', formatDay(batch.manufactured_on)],
                  ['Date limite', formatDay(batch.expires_on)],
              ] as [string, ReactNode][])),
        ...(batch.expected_pieces === null ? [] : ([['Pains attendus', pieces(batch.expected_pieces)]] as [string, ReactNode][])),
        ...(batch.comment ? ([['Commentaire', batch.comment]] as [string, ReactNode][]) : []),
    ];

    return (
        <AppLayout title={batch.number}>
            <PageHeader
                icon={SCREEN_ICONS.production}
                title={batch.number}
                subtitle={
                    <span className="flex items-center gap-2">
                        {batch.category} <BatchStatusBadge batch={batch} />
                    </span>
                }
                actions={
                    <>
                        {batch.can.oven && (
                            <OnlineOnly>
                                <Button
                                    size="lg"
                                    onClick={() => router.post(route('production.batches.oven', batch.id), {}, { preserveScroll: true })}
                                >
                                    Mettre au four
                                </Button>
                            </OnlineOnly>
                        )}
                        {batch.can.bake && (
                            <Button size="lg" asChild>
                                <Link href={route('production.batches.bake', batch.id)}>Déclarer la cuisson</Link>
                            </Button>
                        )}
                    </>
                }
            />
            <FormError>{errors.action}</FormError>
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <Card title="Lot">
                    <dl className="grid gap-3 text-sm">
                        {facts.map(([label, value]) => (
                            <div key={label} className="grid grid-cols-[9rem_1fr] gap-3">
                                <dt className="text-pd-muted">{label}</dt>
                                <dd>{value}</dd>
                            </div>
                        ))}
                    </dl>
                    {batch.other_batches.length > 0 && (
                        <p className="text-pd-muted mt-4 text-[13px]">
                            Même fabrication, matières communes :{' '}
                            {batch.other_batches.map((o) => (
                                <Link key={o.id} href={route('production.batches.show', o.id)} className="text-pd-accent mr-2 font-semibold">
                                    {o.number}
                                </Link>
                            ))}
                        </p>
                    )}
                </Card>
                <div className="grid gap-5">
                    <DataTable
                        columns={[
                            { key: 'product', header: 'Produit', cell: (l) => l.product },
                            ...(bakery
                                ? [
                                      {
                                          key: 'shaped',
                                          header: pendingQuantity ? 'Attendues' : 'Façonnées',
                                          align: 'right' as const,
                                          cell: (l: BatchDetail['lines'][number]) => pieces(l.shaped),
                                      },
                                  ]
                                : []),
                            {
                                key: 'good',
                                header: bakery ? 'Cuites conformes' : 'Produites',
                                align: 'right',
                                cell: (l) => (l.good === null ? '—' : pieces(l.good)),
                            },
                        ]}
                        rows={batch.lines}
                        rowKey={(l) => l.id}
                    />
                    <DataTable
                        columns={[
                            { key: 'name', header: 'Matière consommée', cell: (m) => m.name },
                            { key: 'quantity', header: 'Quantité', align: 'right', cell: (m) => m.quantity },
                            ...(hasExpected
                                ? [
                                      {
                                          key: 'expected',
                                          header: 'Recette',
                                          align: 'right' as const,
                                          cell: (m: BatchDetail['materials'][number]) => m.expected ?? '—',
                                      },
                                  ]
                                : []),
                            ...(hasUnissued
                                ? [
                                      {
                                          key: 'unissued',
                                          header: 'Consommé sans sortie',
                                          align: 'right' as const,
                                          cell: (m: BatchDetail['materials'][number]) => m.unissued ?? '—',
                                      },
                                  ]
                                : []),
                        ]}
                        rows={batch.materials}
                        rowKey={(m) => m.name}
                    />
                </div>
            </div>
            {batch.scraps.length > 0 && (
                <section className="mt-8">
                    <h2 className="text-pd-ink mb-3 text-base font-semibold">Rebuts</h2>
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        {batch.scraps.map((s) => (
                            <li key={s.id} className="border-pd-line overflow-hidden rounded-[14px] border bg-white">
                                <a href={route('production.batches.photo', [batch.id, s.id])} target="_blank" rel="noreferrer">
                                    <img
                                        src={route('production.batches.photo', [batch.id, s.id])}
                                        alt={`Rebut : ${s.reason_label}`}
                                        loading="lazy"
                                        className="aspect-4/3 w-full object-cover"
                                    />
                                </a>
                                <p className="px-4 py-3 text-sm">
                                    <span className="font-semibold tabular-nums">
                                        {pieces(s.quantity)} · {s.reason_label}
                                    </span>
                                    <span className="text-pd-muted block text-xs">{batch.lines.find((l) => l.id === s.line_id)?.product}</span>
                                    {s.note && <span className="block text-xs">{s.note}</span>}
                                </p>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </AppLayout>
    );
}

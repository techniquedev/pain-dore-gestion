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
    const hasExpected = batch.materials.some((m) => m.expected !== undefined);
    const hasUnissued = batch.materials.some((m) => m.unissued !== undefined);
    const facts: [string, ReactNode][] = [
        ['Site', batch.site],
        [bakery ? 'Pétrissée' : 'Fabrication', `${batch.kneaded_by ?? '—'}, ${formatDateTime(batch.produced_at)}`],
        ...(bakery
            ? ([
                  ['Remise des pâtons', batch.handed_at ? formatDateTime(batch.handed_at) : '—'],
                  ['Reçus au four', batch.oven_at ? `${batch.oven_by ?? '—'}, ${formatDateTime(batch.oven_at)}` : '—'],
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
        ...(batch.expected_pieces === null ? [] : ([['Pâtons attendus (recette)', pieces(batch.expected_pieces)]] as [string, ReactNode][])),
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
                        {batch.can.hand && (
                            <OnlineOnly>
                                <Button
                                    size="lg"
                                    onClick={() => router.post(route('production.batches.hand', batch.id), {}, { preserveScroll: true })}
                                >
                                    Remettre à l’enfourneur
                                </Button>
                            </OnlineOnly>
                        )}
                        {batch.can.receive && (
                            <Button size="lg" asChild>
                                <Link href={route('production.oven')}>Confirmer les pâtons reçus</Link>
                            </Button>
                        )}
                        {batch.can.dispatch && (
                            <Button size="lg" asChild>
                                <Link href={route('production.dispatch')}>Répartir par site</Link>
                            </Button>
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
                                          header: 'Pâtons',
                                          align: 'right' as const,
                                          cell: (l: BatchDetail['lines'][number]) => pieces(l.shaped),
                                      },
                                      {
                                          key: 'received',
                                          header: 'Reçus au four',
                                          align: 'right' as const,
                                          cell: (l: BatchDetail['lines'][number]) => (l.received === null ? '—' : pieces(l.received)),
                                      },
                                  ]
                                : []),
                            {
                                key: 'good',
                                header: bakery ? 'Cuits conformes' : 'Conformes',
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
            {batch.dispatches.length > 0 && (
                <section className="mt-8">
                    <h2 className="text-pd-ink mb-3 text-base font-semibold">Répartition par site</h2>
                    <DataTable
                        columns={[
                            { key: 'number', header: 'Envoi', cell: (d) => <span className="font-medium whitespace-nowrap">{d.number}</span> },
                            { key: 'site', header: 'Site destinataire', cell: (d) => d.to_site },
                            {
                                key: 'lines',
                                header: 'Quantités',
                                className: 'min-w-56',
                                cell: (d) => (
                                    <ul className="grid gap-0.5">
                                        {d.lines.map((l) => (
                                            <li key={l.id} className="tabular-nums">
                                                {l.product}
                                                {l.sent !== undefined && ` · envoyé ${pieces(l.sent)}`}
                                                {l.received !== null && (
                                                    <span
                                                        className={
                                                            l.sent !== undefined && l.sent !== l.received ? 'text-pd-danger font-semibold' : undefined
                                                        }
                                                    >
                                                        {` · reçu ${pieces(l.received)}`}
                                                    </span>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                ),
                            },
                            {
                                key: 'status',
                                header: 'Réception',
                                cell: (d) => (d.received_at ? `${d.received_by ?? '—'}, ${formatDateTime(d.received_at)}` : d.status_label),
                            },
                        ]}
                        rows={batch.dispatches}
                        rowKey={(d) => d.id}
                    />
                </section>
            )}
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

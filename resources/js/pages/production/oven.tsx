import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { BatchStatusBadge, pieces } from '@/components/production/batch-parts';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { formatDateTime } from '@/shared/format';
import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type SharedData } from '@/types';
import { type Batch } from '@/types/production';
import { Link, router, usePage } from '@inertiajs/react';
import { Flame } from 'lucide-react';
import { useState } from 'react';

/** Cuisson : lots du site à mettre au four, puis à déclarer cuits. */
export default function Oven({ batches }: { batches: Batch[] }) {
    const { errors } = usePage<SharedData>().props;
    const [processing, setProcessing] = useState(false);
    const groups = [
        { title: 'Au four', rows: batches.filter((b) => b.status === 'in_oven'), empty: 'Aucun lot au four.' },
        { title: 'À mettre au four', rows: batches.filter((b) => b.status === 'created'), empty: 'Aucun lot en attente.' },
    ];
    const toOven = (batch: Batch) =>
        router.post(
            route('production.batches.oven', batch.id),
            {},
            { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) },
        );

    return (
        <AppLayout title="Cuisson">
            <PageHeader icon={SCREEN_ICONS.oven} title="Cuisson" subtitle="Les lots de tous les boulangers de votre site" />
            <FormError>{errors.action}</FormError>
            {groups.map((g) => (
                <section key={g.title} className="mb-8">
                    <h2 className="text-pd-ink mb-3 text-base font-semibold">{g.title}</h2>
                    {g.rows.length === 0 ? (
                        <Card>
                            <EmptyState icon={Flame}>{g.empty}</EmptyState>
                        </Card>
                    ) : (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {g.rows.map((b) => (
                                <Card key={b.id} title={b.number} actions={<BatchStatusBadge batch={b} />}>
                                    <p className="text-pd-muted -mt-2 mb-3 text-[13px]">
                                        Pétrissée de {b.kneaded_by ?? '—'}, {formatDateTime(b.produced_at)}
                                    </p>
                                    <ul className="divide-pd-line grid divide-y">
                                        {b.lines.map((l) => (
                                            <li key={l.id} className="flex justify-between gap-3 py-2 text-[15px]">
                                                <span>{l.product}</span>
                                                <span className="font-semibold tabular-nums">
                                                    {pieces(l.shaped)} {b.expected_pieces === null ? 'façonnées' : 'attendues'}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                    <div className="mt-4">
                                        {b.status === 'created' ? (
                                            <OnlineOnly>
                                                <Button className="h-14 w-full text-base" disabled={processing} onClick={() => toOven(b)}>
                                                    <Flame className="size-5" /> Mettre au four
                                                </Button>
                                            </OnlineOnly>
                                        ) : (
                                            <Button asChild className="h-14 w-full text-base">
                                                <Link href={route('production.batches.bake', b.id)}>Déclarer la cuisson</Link>
                                            </Button>
                                        )}
                                    </div>
                                </Card>
                            ))}
                        </div>
                    )}
                </section>
            ))}
        </AppLayout>
    );
}

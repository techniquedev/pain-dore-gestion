import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { BatchStatusBadge, pieces } from '@/components/production/batch-parts';
import { digits } from '@/components/production/result-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { formatDateTime } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Batch } from '@/types/production';
import { Link, useForm } from '@inertiajs/react';
import { Check, Flame } from 'lucide-react';
import { type FormEventHandler, type ReactNode } from 'react';

/** Four : l'enfourneur confirme les pâtons remis par le boulanger de son site, puis déclare la cuisson. */
export default function Oven({ batches }: { batches: Batch[] }) {
    const handed = batches.filter((b) => b.status === 'handed');
    const baking = batches.filter((b) => b.status === 'in_oven');

    return (
        <AppLayout title="Four">
            <PageHeader icon={SCREEN_ICONS.oven} title="Four" subtitle="Comptez les pâtons reçus, puis déclarez les pains cuits et les rebuts" />
            <Section title="Pâtons à confirmer" empty="Aucun lot de pâtons en attente." rows={handed}>
                {(b) => <ReceiveForm batch={b} />}
            </Section>
            <Section title="Au four" empty="Aucun lot au four." rows={baking}>
                {(b) => (
                    <>
                        <ul className="divide-pd-line grid divide-y">
                            {b.lines.map((l) => (
                                <li key={l.id} className="flex justify-between gap-3 py-2 text-[15px]">
                                    <span>{l.product}</span>
                                    <span className="font-semibold tabular-nums">{pieces(l.received ?? 0)} pâtons</span>
                                </li>
                            ))}
                        </ul>
                        <Button asChild className="mt-4 h-14 w-full text-base">
                            <Link href={route('production.batches.bake', b.id)}>
                                <Flame className="size-5" /> Déclarer la cuisson
                            </Link>
                        </Button>
                    </>
                )}
            </Section>
        </AppLayout>
    );
}

function Section({ title, empty, rows, children }: { title: string; empty: string; rows: Batch[]; children: (batch: Batch) => ReactNode }) {
    return (
        <section className="mb-8">
            <h2 className="text-pd-ink mb-3 text-base font-semibold">{title}</h2>
            {rows.length === 0 ? (
                <Card>
                    <EmptyState icon={Flame}>{empty}</EmptyState>
                </Card>
            ) : (
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    {rows.map((b) => (
                        <Card key={b.id} title={b.number} actions={<BatchStatusBadge batch={b} />}>
                            <p className="text-pd-muted -mt-2 mb-3 text-[13px]">
                                {b.handed_at
                                    ? `Remis par ${b.kneaded_by ?? '—'}, ${formatDateTime(b.handed_at)}`
                                    : `Pétrissée de ${b.kneaded_by ?? '—'}, ${formatDateTime(b.produced_at)}`}
                            </p>
                            {children(b)}
                        </Card>
                    ))}
                </div>
            )}
        </section>
    );
}

function ReceiveForm({ batch }: { batch: Batch }) {
    const { data, setData, post, processing, errors } = useForm({ lines: batch.lines.map((l) => ({ id: l.id, quantity: '' })) });
    const complete = data.lines.every((l) => l.quantity !== '');
    const gap = complete && data.lines.some((l, i) => Number(l.quantity) !== batch.lines[i].shaped);
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('production.batches.receive', batch.id), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit}>
            <OnlineFieldset>
                <ul className="divide-pd-line grid divide-y">
                    {batch.lines.map((l, i) => (
                        <li key={l.id} className="grid grid-cols-[1fr_8rem] items-center gap-3 py-2">
                            <span>
                                <span className="block text-[15px] font-medium">{l.product}</span>
                                <span className="text-pd-muted block text-xs">{pieces(l.shaped)} pâtons remis</span>
                            </span>
                            <Input
                                aria-label={`Pâtons reçus de ${l.product}`}
                                inputMode="numeric"
                                placeholder="Reçus"
                                required
                                value={data.lines[i].quantity}
                                onChange={(e) =>
                                    setData({ lines: data.lines.map((x, j) => (j === i ? { ...x, quantity: digits(e.target.value) } : x)) })
                                }
                                className="h-12 text-right text-lg tabular-nums"
                            />
                        </li>
                    ))}
                </ul>
                {gap && (
                    <p role="status" className="bg-pd-warning-soft text-pd-warning rounded-md px-3 py-2 text-sm">
                        Votre compte est différent des pâtons remis : l’écart sera signalé au responsable de production et à la direction.
                    </p>
                )}
                <FormError>{(errors as Record<string, string | undefined>).action ?? Object.values(errors)[0]}</FormError>
                <OnlineOnly>
                    <Button type="submit" disabled={processing || !complete} className="h-14 w-full text-base">
                        <Check className="size-5" /> Confirmer les pâtons reçus
                    </Button>
                </OnlineOnly>
            </OnlineFieldset>
        </form>
    );
}

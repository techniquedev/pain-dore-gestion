import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { pieces } from '@/components/production/batch-parts';
import { bigNumber, digits, type ScrapEntry, ScrapFields, scrapsComplete, scrapTotal } from '@/components/production/result-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { Card } from '@/shared/card';
import { Field } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Option } from '@/types';
import { type BatchDetail } from '@/types/production';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

type Line = { id: string; good: string; scraps: ScrapEntry[] };

/** L'enfourneur déclare les pains cuits et les rebuts de chaque format ; un écart avec les pâtons reçus est accepté et signalé. */
export default function Bake({ batch, reasons }: { batch: BatchDetail; reasons: Option[] }) {
    const { data, setData, post, processing, errors } = useForm<{ lines: Line[] }>({
        lines: batch.lines.map((l) => ({ id: l.id, good: '', scraps: [] })),
    });
    const formErrors = errors as Record<string, string | undefined>;
    const setLine = (i: number, update: (line: Line) => Line) => setData((d) => ({ lines: d.lines.map((l, j) => (j === i ? update(l) : l)) }));
    const missing = data.lines.map((l, i) => (batch.lines[i].received ?? 0) - Number(l.good || 0) - scrapTotal(l.scraps));
    const complete = data.lines.every((l) => l.good !== '' && scrapsComplete(l.scraps));
    const gap = complete && missing.some((m) => m !== 0);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('production.batches.bake.store', batch.id), { forceFormData: true, preserveScroll: true });
    };

    return (
        <AppLayout title={`Cuisson ${batch.number}`}>
            <PageHeader
                icon={SCREEN_ICONS.oven}
                title={`Cuisson du lot ${batch.number}`}
                subtitle={`${pieces(batch.received ?? 0)} pâtons reçus de ${batch.kneaded_by ?? '—'}`}
            />
            <form onSubmit={submit}>
                <OnlineFieldset>
                    {batch.lines.map((line, i) => (
                        <Card
                            key={line.id}
                            title={line.product}
                            actions={
                                missing[i] === 0 ? (
                                    <Badge variant="success">Compte juste</Badge>
                                ) : (
                                    <Badge variant="warning">
                                        {missing[i] > 0 ? `${pieces(missing[i])} à déclarer` : `${pieces(-missing[i])} en trop`}
                                    </Badge>
                                )
                            }
                        >
                            <div className="grid items-end gap-4 sm:grid-cols-2">
                                <div>
                                    <span className="text-pd-muted block text-[13px]">Pâtons reçus</span>
                                    <span className="text-pd-ink text-3xl font-bold tabular-nums">{pieces(line.received ?? 0)}</span>
                                </div>
                                <Field id={`good-${i}`} label="Pains cuits conformes" error={formErrors[`lines.${i}.good`]}>
                                    <Input
                                        id={`good-${i}`}
                                        inputMode="numeric"
                                        required
                                        value={data.lines[i].good}
                                        onChange={(e) => setLine(i, (l) => ({ ...l, good: digits(e.target.value) }))}
                                        className={bigNumber}
                                    />
                                </Field>
                            </div>
                            <ScrapFields
                                id={String(i)}
                                scraps={data.lines[i].scraps}
                                reasons={reasons}
                                error={(k, key) => formErrors[`lines.${i}.scraps.${k}.${key}`]}
                                onChange={(update) => setLine(i, (l) => ({ ...l, scraps: update(l.scraps) }))}
                            />
                        </Card>
                    ))}
                    {gap && (
                        <p role="status" className="border-pd-warning bg-pd-warning-soft text-pd-warning rounded-md border px-4 py-3 text-sm">
                            Pains cuits + rebuts ne correspondent pas aux pâtons reçus. Recomptez si possible ; sinon, validez : l’écart sera signalé
                            au responsable de production et à la direction.
                        </p>
                    )}
                    <FormError>{formErrors.action ?? formErrors.lines}</FormError>
                    <div>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing || !complete} className="h-14 w-full text-base sm:w-auto sm:px-10">
                                Valider la cuisson
                            </Button>
                        </OnlineOnly>
                        {!complete && (
                            <p className="text-pd-muted mt-2 text-[13px]">
                                Pour valider : les pains cuits de chaque format, et un motif et une photo par rebut.
                            </p>
                        )}
                    </div>
                </OnlineFieldset>
            </form>
        </AppLayout>
    );
}

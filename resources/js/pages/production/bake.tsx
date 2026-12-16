import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { pieces } from '@/components/production/batch-parts';
import { shrinkPhoto } from '@/components/production/photo';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { Card } from '@/shared/card';
import { Field, NativeSelect } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Option } from '@/types';
import { type BatchDetail } from '@/types/production';
import { useForm } from '@inertiajs/react';
import { Camera, Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler } from 'react';

type ScrapEntry = { quantity: string; reason: string; note: string; photo: File | null };
type Line = { id: string; good: string; scraps: ScrapEntry[] };

const big = 'h-14 text-right text-xl tabular-nums';
const digits = (value: string) => value.replace(/\D/g, '');

/** Déclaration de cuisson : pour chaque format, façonnées = cuites conformes + rebuts (RG-02). */
export default function Bake({ batch, reasons }: { batch: BatchDetail; reasons: Option[] }) {
    const { data, setData, post, processing, errors } = useForm<{ lines: Line[] }>({
        lines: batch.lines.map((l) => ({ id: l.id, good: '', scraps: [] })),
    });
    const formErrors = errors as Record<string, string | undefined>;
    const setLine = (i: number, patch: Partial<Line>) => setData((d) => ({ lines: d.lines.map((l, j) => (j === i ? { ...l, ...patch } : l)) }));
    const setScrap = (i: number, k: number, patch: Partial<ScrapEntry>) =>
        setData((d) => ({
            lines: d.lines.map((l, j) => (j === i ? { ...l, scraps: l.scraps.map((s, n) => (n === k ? { ...s, ...patch } : s)) } : l)),
        }));
    const missing = data.lines.map(
        (l, i) => batch.lines[i].shaped - Number(l.good || 0) - l.scraps.reduce((sum, s) => sum + Number(s.quantity || 0), 0),
    );
    const estimated = batch.expected_pieces !== null;
    const complete =
        (estimated || missing.every((m) => m === 0)) &&
        data.lines.every(
            (l) => l.good !== '' && l.scraps.every((s) => Number(s.quantity) > 0 && s.reason && s.photo && (s.reason !== 'other' || s.note.trim())),
        );

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('production.batches.bake.store', batch.id), { forceFormData: true, preserveScroll: true });
    };

    return (
        <AppLayout title={`Cuisson ${batch.number}`}>
            <PageHeader
                icon={SCREEN_ICONS.oven}
                title={`Cuisson du lot ${batch.number}`}
                subtitle={
                    estimated
                        ? `${pieces(batch.shaped)} baguettes attendues`
                        : `${pieces(batch.shaped)} baguettes façonnées par ${batch.kneaded_by ?? '—'}`
                }
            />
            <form onSubmit={submit}>
                <OnlineFieldset>
                    {batch.lines.map((line, i) => {
                        const entry = data.lines[i];

                        return (
                            <Card
                                key={line.id}
                                title={line.product}
                                actions={
                                    estimated ? null : missing[i] === 0 ? (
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
                                        <span className="text-pd-muted block text-[13px]">
                                            {estimated ? 'Baguettes attendues' : 'Baguettes façonnées'}
                                        </span>
                                        <span className="text-pd-ink text-3xl font-bold tabular-nums">{pieces(line.shaped)}</span>
                                    </div>
                                    <Field id={`good-${i}`} label="Baguettes cuites conformes" error={formErrors[`lines.${i}.good`]}>
                                        <Input
                                            id={`good-${i}`}
                                            inputMode="numeric"
                                            required
                                            value={entry.good}
                                            onChange={(e) => setLine(i, { good: digits(e.target.value) })}
                                            className={big}
                                        />
                                    </Field>
                                </div>
                                {entry.scraps.map((scrap, k) => {
                                    const error = (key: string) => formErrors[`lines.${i}.scraps.${k}.${key}`];

                                    return (
                                        <div key={k} className="border-pd-line mt-4 grid gap-4 rounded-[10px] border p-4">
                                            <div className="grid grid-cols-[1fr_1fr_auto] items-end gap-3">
                                                <Field id={`scrap-${i}-${k}`} label="Rebuts" error={error('quantity')}>
                                                    <Input
                                                        id={`scrap-${i}-${k}`}
                                                        inputMode="numeric"
                                                        required
                                                        value={scrap.quantity}
                                                        onChange={(e) => setScrap(i, k, { quantity: digits(e.target.value) })}
                                                        className={big}
                                                    />
                                                </Field>
                                                <Field id={`reason-${i}-${k}`} label="Motif" error={error('reason')}>
                                                    <NativeSelect
                                                        id={`reason-${i}-${k}`}
                                                        required
                                                        value={scrap.reason}
                                                        onChange={(e) => setScrap(i, k, { reason: e.target.value })}
                                                        className="h-14 text-base"
                                                    >
                                                        <option value="">Choisir…</option>
                                                        {reasons.map((r) => (
                                                            <option key={r.value} value={r.value}>
                                                                {r.label}
                                                            </option>
                                                        ))}
                                                    </NativeSelect>
                                                </Field>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    className="size-14"
                                                    aria-label="Retirer ce rebut"
                                                    onClick={() => setLine(i, { scraps: entry.scraps.filter((_, n) => n !== k) })}
                                                >
                                                    <Trash2 className="size-5" />
                                                </Button>
                                            </div>
                                            {scrap.reason === 'other' && (
                                                <Field id={`note-${i}-${k}`} label="Précisez" error={error('note')}>
                                                    <Input
                                                        id={`note-${i}-${k}`}
                                                        required
                                                        maxLength={200}
                                                        value={scrap.note}
                                                        onChange={(e) => setScrap(i, k, { note: e.target.value })}
                                                        className="h-12 text-base"
                                                    />
                                                </Field>
                                            )}
                                            <div>
                                                <label className="border-pd-accent text-pd-accent-strong focus-within:ring-pd-accent flex h-14 cursor-pointer items-center justify-center gap-2 rounded-md border text-base font-semibold focus-within:ring-2">
                                                    <Camera className="size-5" aria-hidden />
                                                    {scrap.photo ? 'Photo prise — reprendre' : 'Prendre la photo (obligatoire)'}
                                                    <input
                                                        type="file"
                                                        accept="image/jpeg,image/png,image/webp"
                                                        capture="environment"
                                                        className="sr-only"
                                                        onChange={async (e) => {
                                                            const file = e.target.files?.[0];
                                                            if (file) setScrap(i, k, { photo: await shrinkPhoto(file) });
                                                        }}
                                                    />
                                                </label>
                                                {error('photo') && <p className="text-pd-danger mt-1 text-xs font-medium">{error('photo')}</p>}
                                            </div>
                                        </div>
                                    );
                                })}
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="mt-4 h-12"
                                    disabled={entry.scraps.length >= 10}
                                    onClick={() => setLine(i, { scraps: [...entry.scraps, { quantity: '', reason: '', note: '', photo: null }] })}
                                >
                                    <Plus className="size-4" /> Ajouter un rebut
                                </Button>
                            </Card>
                        );
                    })}
                    <FormError>{formErrors.action ?? formErrors.lines}</FormError>
                    <div>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing || !complete} className="h-14 w-full text-base sm:w-auto sm:px-10">
                                Valider la cuisson
                            </Button>
                        </OnlineOnly>
                        {!estimated && !complete && (
                            <p className="text-pd-muted mt-2 text-[13px]">
                                Pour valider : baguettes façonnées = baguettes cuites conformes + rebuts, avec un motif et une photo par rebut.
                            </p>
                        )}
                    </div>
                </OnlineFieldset>
            </form>
        </AppLayout>
    );
}

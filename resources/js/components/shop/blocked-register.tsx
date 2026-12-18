import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import { Card } from '@/shared/card';
import { Field, NativeSelect } from '@/shared/form';
import { formatDateTime, formatFcfa } from '@/shared/format';
import { OnlineFieldset } from '@/shared/online-only';
import { type Option } from '@/types';
import { type BlockedNotice } from '@/types/sales';
import { useForm } from '@inertiajs/react';
import { LockKeyhole } from 'lucide-react';
import { type FormEventHandler } from 'react';

export const TEXTAREA =
    'border-input text-pd-ink focus-visible:ring-pd-accent w-full rounded-md border bg-white px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-none';

/** Caisse bloquée, vue par un vendeur : pourquoi, et l'explication à donner si c'est son comptage. Ni attendu, ni écart. */
export function BlockedRegister({ block, reasons }: { block: BlockedNotice; reasons: Option[] }) {
    return (
        <section aria-label={`Caisse bloquée ${block.number}`} className="mb-6 grid max-w-2xl gap-4">
            <div role="alert" className="bg-pd-danger-soft text-pd-danger flex gap-4 rounded-[14px] px-6 py-4">
                <LockKeyhole className="mt-1 size-6 shrink-0" aria-hidden />
                <div className="grid gap-1 text-sm">
                    <p className="text-lg font-bold">{block.mine ? 'Montant non conforme : caisse bloquée' : 'Caisse bloquée'}</p>
                    <p>
                        {block.site} · session {block.number}, bloquée le {formatDateTime(block.blocked_at)}
                        {block.counted_amount !== undefined && ` · montant saisi : ${formatFcfa(block.counted_amount)}`}
                    </p>
                    <p>
                        Aucune ouverture, vente ni remise n’est possible sur cette caisse.{' '}
                        {block.to_explain
                            ? 'Donnez votre explication ci-dessous, puis appelez le contrôleur du site.'
                            : 'Appelez le contrôleur du site : lui seul peut la débloquer.'}
                    </p>
                </div>
            </div>
            {block.to_explain && <ExplanationForm block={block} reasons={reasons} />}
        </section>
    );
}

function ExplanationForm({ block, reasons }: { block: BlockedNotice; reasons: Option[] }) {
    const { data, setData, post, processing, errors } = useForm({ kind: '', explanation: '' });
    const formErrors = errors as Partial<Record<'kind' | 'explanation' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('shop.blocks.explain', block.id), { preserveScroll: true });
    };

    return (
        <Card title="Votre explication (obligatoire)">
            <form onSubmit={submit}>
                <OnlineFieldset>
                    <FormError>{formErrors.action}</FormError>
                    <Field id={`kind-${block.id}`} label="Type d’erreur" error={formErrors.kind}>
                        <NativeSelect id={`kind-${block.id}`} required value={data.kind} onChange={(e) => setData('kind', e.target.value)}>
                            <option value="">Choisir</option>
                            {reasons.map((r) => (
                                <option key={r.value} value={r.value}>
                                    {r.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        id={`explanation-${block.id}`}
                        label="Que s’est-il passé ?"
                        hint="Une explication envoyée ne se modifie plus."
                        error={formErrors.explanation}
                    >
                        <textarea
                            id={`explanation-${block.id}`}
                            rows={3}
                            maxLength={1000}
                            required
                            value={data.explanation}
                            onChange={(e) => setData('explanation', e.target.value)}
                            className={TEXTAREA}
                        />
                    </Field>
                    <Button type="submit" disabled={processing} className="justify-self-start">
                        Envoyer l’explication
                    </Button>
                </OnlineFieldset>
            </form>
        </Card>
    );
}

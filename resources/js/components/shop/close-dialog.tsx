import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Field } from '@/shared/form';
import { formatFcfa } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { type CashSession } from '@/types/sales';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

/** Comptage des espèces et transmission de la recette de sa propre caisse. */
export function CloseDialog({
    denominations,
    session,
    ownSession,
    onClose,
}: {
    denominations: number[];
    /** Caisse oubliée d'un autre vendeur : motif obligatoire. Absent : sa propre caisse. */
    session?: CashSession;
    ownSession?: { opening_amount: number; expected_amount: number };
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm<{ counts: Record<string, string>; reason: string; kept_amount?: string }>({
        reason: '',
        ...(ownSession ? { kept_amount: String(ownSession.opening_amount) } : {}),
        counts: Object.fromEntries(denominations.map((d) => [d, ''])),
    });
    const total = denominations.reduce((sum, d) => sum + d * (Number(data.counts[d]) || 0), 0);

    const kept = Number(data.kept_amount ?? 0);
    const keptTooHigh = kept > total;
    // Un comptage différent de l'attendu part quand même : il bloque la caisse, sans recette à remettre.
    const canSend = !ownSession || (data.kept_amount !== '' && (!keptTooHigh || total !== ownSession.expected_amount));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (session) post(route('shop.sessions.close', session.id), { preserveScroll: true, onSuccess: onClose });
        else post(route('shop.register.close'));
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92dvh] gap-0 overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{session ? `Clôturer la caisse de ${session.cashier ?? 'ce vendeur'}` : 'Clôturer ma caisse'}</DialogTitle>
                        <DialogDescription>
                            Comptez toutes les espèces du tiroir, fond de caisse compris, et vérifiez avant de valider. Si le montant diffère de
                            l’attendu, même d’1 FCFA, la caisse est bloquée jusqu’au passage du contrôleur du site.
                        </DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <FormError>{Object.values(errors)[0]}</FormError>
                        {session && (
                            <Field id="close-reason" label="Motif">
                                <Input
                                    id="close-reason"
                                    required
                                    maxLength={500}
                                    placeholder="Vendeur parti sans clôturer…"
                                    value={data.reason}
                                    onChange={(e) => setData('reason', e.target.value)}
                                />
                            </Field>
                        )}
                        {ownSession && (
                            <dl className="border-pd-line bg-pd-cream grid gap-2 rounded-xl border p-4 text-sm tabular-nums">
                                <div className="flex justify-between">
                                    <dt>Fond initial</dt>
                                    <dd>{formatFcfa(ownSession.opening_amount)}</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt>Ventes en espèces</dt>
                                    <dd>{formatFcfa(ownSession.expected_amount - ownSession.opening_amount)}</dd>
                                </div>
                                <div className="border-pd-line flex flex-wrap items-baseline justify-between gap-x-3 border-t pt-2 font-semibold">
                                    <dt>Disponible théorique</dt>
                                    <dd className="text-pd-accent-strong text-xl">{formatFcfa(ownSession.expected_amount)}</dd>
                                </div>
                            </dl>
                        )}
                        <fieldset className="border-pd-line rounded-xl border px-3 pb-3 sm:px-4">
                            <legend className="px-2 text-sm font-semibold">Comptage des espèces</legend>
                            <div className="grid grid-cols-2 gap-2 sm:gap-x-5">
                                {denominations.map((d) => (
                                    <label key={d} className="flex min-w-0 flex-wrap items-center justify-between gap-x-2 gap-y-1 text-sm">
                                        <span className="tabular-nums">{formatFcfa(d)} ×</span>
                                        <Input
                                            type="number"
                                            inputMode="numeric"
                                            min={0}
                                            step={1}
                                            placeholder="0"
                                            className="w-full text-right tabular-nums sm:w-20"
                                            value={data.counts[d]}
                                            onChange={(e) => setData('counts', { ...data.counts, [d]: e.target.value })}
                                        />
                                    </label>
                                ))}
                            </div>
                            <p
                                className="border-pd-line mt-3 flex flex-wrap items-baseline justify-between gap-x-3 border-t pt-3 text-sm font-medium"
                                aria-live="polite"
                            >
                                Total compté <span className="text-xl font-bold tabular-nums">{formatFcfa(total)}</span>
                            </p>
                        </fieldset>
                        {ownSession && (
                            <>
                                <Field
                                    id="close-kept"
                                    label="Fond laissé dans le tiroir (FCFA)"
                                    error={errors.kept_amount}
                                    hint={keptTooHigh ? 'Le fond conservé doit être inférieur ou égal au montant compté.' : undefined}
                                >
                                    <Input
                                        id="close-kept"
                                        type="number"
                                        inputMode="numeric"
                                        min={0}
                                        step={1}
                                        required
                                        value={data.kept_amount}
                                        onChange={(event) => setData('kept_amount', event.target.value)}
                                    />
                                </Field>
                                <dl
                                    className="border-pd-accent/25 bg-pd-cream grid gap-2 rounded-xl border p-4 text-sm tabular-nums"
                                    aria-live="polite"
                                >
                                    <div className="flex justify-between">
                                        <dt>Recette théorique à reverser</dt>
                                        <dd>{formatFcfa(Math.max(0, ownSession.expected_amount - kept))}</dd>
                                    </div>
                                    <div className="border-pd-line flex flex-wrap items-baseline justify-between gap-x-3 border-t pt-2 font-semibold">
                                        <dt>Recette réelle à transmettre</dt>
                                        <dd className="text-pd-accent-strong text-xl">
                                            {keptTooHigh || data.kept_amount === '' ? '—' : formatFcfa(total - kept)}
                                        </dd>
                                    </div>
                                </dl>
                            </>
                        )}
                    </OnlineFieldset>
                    <DialogFooter className="border-pd-line gap-2 border-t pt-4">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing || !canSend}>
                                {ownSession ? 'Clôturer et transmettre la recette' : 'Clôturer la caisse'}
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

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

/** Clôture à l'aveugle : comptage par coupure, sans montant attendu. */
export function CloseDialog({
    denominations,
    session,
    onClose,
}: {
    denominations: number[];
    /** Caisse oubliée d'un autre vendeur : motif obligatoire. Absent : sa propre caisse. */
    session?: CashSession;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm<{ counts: Record<string, string>; reason: string }>({
        reason: '',
        counts: Object.fromEntries(denominations.map((d) => [d, ''])),
    });
    const total = denominations.reduce((sum, d) => sum + d * (Number(data.counts[d]) || 0), 0);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (session) post(route('shop.sessions.close', session.id), { preserveScroll: true, onSuccess: onClose });
        else post(route('shop.register.close'));
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{session ? `Clôturer la caisse de ${session.cashier ?? 'ce vendeur'}` : 'Clôturer ma caisse'}</DialogTitle>
                        <DialogDescription>
                            Comptez toutes les espèces du tiroir, fond de caisse compris. Une caisse clôturée ne se rouvre pas.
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
                        <div className="grid grid-cols-2 gap-x-6 gap-y-2 max-sm:grid-cols-1">
                            {denominations.map((d) => (
                                <label key={d} className="flex items-center justify-between gap-3 text-sm">
                                    <span className="tabular-nums">{formatFcfa(d)} ×</span>
                                    <Input
                                        type="number"
                                        inputMode="numeric"
                                        min={0}
                                        step={1}
                                        placeholder="0"
                                        className="w-24 text-right"
                                        value={data.counts[d]}
                                        onChange={(e) => setData('counts', { ...data.counts, [d]: e.target.value })}
                                    />
                                </label>
                            ))}
                        </div>
                        <p className="border-pd-line flex items-baseline justify-between border-t pt-3 text-sm font-medium" aria-live="polite">
                            Total compté <span className="text-xl font-bold tabular-nums">{formatFcfa(total)}</span>
                        </p>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                Clôturer la caisse
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

import { FormError } from '@/components/delivery/form-error';
import { type EditableLine, LinesEditor } from '@/components/delivery/lines-editor';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Field } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { type DeliveryDetail } from '@/types/delivery';
import { type ProductOption } from '@/types/stock';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

/** Direction : articles, quantités et emplacements d'arrivée d'un bon « À préparer ». */
export function EditDialog({ delivery, products, onClose }: { delivery: DeliveryDetail; products: ProductOption[]; onClose: () => void }) {
    const { data, setData, put, processing, errors } = useForm({
        version: delivery.version,
        reason: '',
        lines: delivery.lines.map(
            (l): EditableLine => ({ product_id: l.product_id, quantity: l.requested ?? '', unit: 'stock', location: l.location }),
        ),
    });
    const formErrors = errors as Record<string, string | undefined>;
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('stocks.deliveries.update', delivery.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92dvh] max-w-2xl overflow-y-auto">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Modifier le bon {delivery.number}</DialogTitle>
                        <DialogDescription>L’ancienne et la nouvelle quantité restent dans l’historique du bon.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <LinesEditor
                            chooseLocation
                            lines={data.lines}
                            products={products}
                            errors={formErrors}
                            onChange={(lines) => setData('lines', lines)}
                        />
                        <Field id="edit-reason" label="Motif" error={formErrors.reason}>
                            <Input
                                id="edit-reason"
                                required
                                maxLength={500}
                                value={data.reason}
                                onChange={(e) => setData('reason', e.target.value)}
                            />
                        </Field>
                        <FormError>{formErrors.action ?? formErrors.lines}</FormError>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Fermer
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                Enregistrer
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Direction : annulation (motif) ou refus d'une modification (commentaire) ; les deux annulent le bon. */
export function CancelDialog({ delivery, mode, onClose }: { delivery: DeliveryDetail; mode: 'cancel' | 'refuse'; onClose: () => void }) {
    const refuse = mode === 'refuse';
    const { data, setData, post, processing, errors } = useForm({ version: delivery.version, reason: '', comment: '' });
    const formErrors = errors as Record<string, string | undefined>;
    const key = refuse ? 'comment' : 'reason';
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route(refuse ? 'stocks.deliveries.change.refuse' : 'stocks.deliveries.cancel', delivery.id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>
                            {refuse ? `Refuser la modification du bon ${delivery.number}` : `Annuler le bon ${delivery.number}`}
                        </DialogTitle>
                        <DialogDescription>
                            {delivery.status === 'sent'
                                ? 'Les quantités envoyées reviennent à leur lieu de départ. Le bon passe « Annulé ».'
                                : 'Le bon passe « Annulé » et ne peut plus être envoyé.'}
                        </DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <Field id="cancel-text" label={refuse ? 'Commentaire' : 'Motif'} error={formErrors[key]}>
                            <Input
                                id="cancel-text"
                                required
                                maxLength={refuse ? 2000 : 500}
                                value={data[key]}
                                onChange={(e) => setData(key, e.target.value)}
                            />
                        </Field>
                        <FormError>{formErrors.action}</FormError>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Fermer
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" variant="destructive" disabled={processing}>
                                {refuse ? 'Refuser et annuler le bon' : 'Annuler le bon'}
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

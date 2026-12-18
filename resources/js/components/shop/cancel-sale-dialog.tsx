import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Field } from '@/shared/form';
import { formatFcfa } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { type Sale } from '@/types/sales';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

/** Annulation d'un ticket : motif obligatoire. Depuis la liste et la fiche. */
export function CancelSaleDialog({ sale, onClose }: { sale: Sale; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({ reason: '' });
    const formErrors = errors as Partial<Record<'reason' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('shop.sales.cancel', sale.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Annuler le ticket {sale.number}</DialogTitle>
                        <DialogDescription>
                            Les articles reviennent en stock. Le client doit être remboursé de {formatFcfa(sale.total_amount)} ({sale.payment}).
                        </DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <FormError>{formErrors.action}</FormError>
                        <Field id="cancel-reason" label="Motif" error={formErrors.reason}>
                            <Input
                                id="cancel-reason"
                                required
                                maxLength={500}
                                value={data.reason}
                                onChange={(e) => setData('reason', e.target.value)}
                            />
                        </Field>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Garder le ticket
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                Annuler le ticket
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Field } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

/** Annulation avec motif obligatoire (demande de matières, commande). */
export function ReasonDialog({
    title,
    description,
    url,
    submitLabel,
    onClose,
}: {
    title: string;
    description: string;
    url: string;
    submitLabel: string;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({ reason: '' });
    const formErrors = errors as Partial<Record<'reason' | 'action', string>>;
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(url, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>{description}</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <Field id="reason" label="Motif" error={formErrors.reason ?? formErrors.action}>
                            <textarea
                                id="reason"
                                rows={3}
                                maxLength={500}
                                required
                                value={data.reason}
                                onChange={(e) => setData('reason', e.target.value)}
                                className="border-input text-pd-ink focus-visible:ring-pd-accent w-full rounded-md border bg-white px-3 py-2 text-base focus-visible:ring-2 focus-visible:outline-none"
                            />
                        </Field>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" size="lg" variant="outline" onClick={onClose}>
                            Retour
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" size="lg" disabled={processing}>
                                {submitLabel}
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

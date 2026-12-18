import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { OnlineOnly } from '@/shared/online-only';
import { useForm } from '@inertiajs/react';

export interface RemovalTarget {
    id: string;
    sku: string;
    name: string;
    is_active: boolean;
}

/** Supprimer un article, avec confirmation. S'il a déjà servi, le serveur refuse et l'écran propose de l'archiver. */
export function ProductRemovalDialog({ product, onClose }: { product: RemovalTarget; onClose: () => void }) {
    const { delete: destroy, processing, errors } = useForm({});
    const formErrors = errors as Partial<Record<'in_use' | 'action', string>>;
    const archiving = useForm({});
    const archiveError = (archiving.errors as Partial<Record<'action', string>>).action;
    const used = formErrors.in_use !== undefined;
    const busy = processing || archiving.processing;
    const options = { preserveScroll: true, onSuccess: onClose };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {used && product.is_active ? 'Archiver' : 'Supprimer'} {product.sku} · {product.name}
                    </DialogTitle>
                    <DialogDescription>
                        {used && product.is_active
                            ? 'L’article disparaît des listes et des choix. Son historique reste, et la direction peut le réactiver.'
                            : 'L’article est supprimé définitivement. Son code ne sera jamais réutilisé.'}
                    </DialogDescription>
                </DialogHeader>
                {used && (
                    <p role="alert" className="bg-pd-warning-soft text-pd-warning rounded-[10px] px-4 py-2.5 text-sm font-medium">
                        {product.is_active ? formErrors.in_use : 'Cet article a déjà été utilisé : il ne peut pas être supprimé. Il reste archivé.'}
                    </p>
                )}
                <FormError>{archiveError ?? formErrors.action}</FormError>
                <DialogFooter className="gap-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        {used && !product.is_active ? 'Fermer' : 'Annuler'}
                    </Button>
                    {used && product.is_active && (
                        <OnlineOnly>
                            <Button
                                type="button"
                                disabled={busy}
                                onClick={() => archiving.post(route('admin.products.archive', product.id), options)}
                            >
                                Archiver
                            </Button>
                        </OnlineOnly>
                    )}
                    {!used && (
                        <OnlineOnly>
                            <Button
                                type="button"
                                variant="destructive"
                                disabled={busy}
                                onClick={() => destroy(route('admin.products.destroy', product.id), options)}
                            >
                                Supprimer
                            </Button>
                        </OnlineOnly>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

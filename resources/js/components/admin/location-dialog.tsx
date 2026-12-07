import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Field, NativeSelect } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { type Option } from '@/types';
import { router, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

export interface LocationRow {
    id: string;
    code: string;
    name: string;
    type: string;
    type_label: string;
    is_active: boolean;
}

type LocationForm = { name: string; type: string };

interface Props {
    site: { id: string; code: string };
    location: LocationRow | null;
    types: Option[];
    onClose: () => void;
}

/** Ajout ou modification d'un emplacement ; désactivation et réactivation (jamais de suppression). */
export function LocationDialog({ site, location, types, onClose }: Props) {
    const { data, setData, post, put, processing, errors, transform } = useForm<LocationForm>({
        name: location?.name ?? '',
        type: location?.type ?? 'raw_materials',
    });
    const formErrors = errors as Partial<Record<keyof LocationForm | 'site_id' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (location === null) {
            transform((d) => ({ ...d, site_id: site.id }));
            post(route('admin.warehouses.store'), options);
        } else {
            put(route('admin.warehouses.update', location.id), options);
        }
    };

    const toggle = () => {
        if (location === null) return;
        router.post(
            route(location.is_active ? 'admin.warehouses.deactivate' : 'admin.warehouses.reactivate', location.id),
            {},
            { preserveScroll: true, onSuccess: onClose },
        );
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{location ? `Emplacement ${location.code}` : `Nouvel emplacement — ${site.code}`}</DialogTitle>
                        <DialogDescription>
                            Le code est attribué automatiquement. Un emplacement ne change pas de site et n’est jamais supprimé : il peut être
                            désactivé.
                        </DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        {(formErrors.action ?? formErrors.site_id) && (
                            <p className="text-pd-danger text-sm font-medium">{formErrors.action ?? formErrors.site_id}</p>
                        )}
                        <Field id="loc-name" label="Libellé" error={formErrors.name}>
                            <Input id="loc-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        </Field>
                        <Field id="loc-type" label="Type" error={formErrors.type}>
                            <NativeSelect id="loc-type" value={data.type} onChange={(e) => setData('type', e.target.value)}>
                                {types.map((t) => (
                                    <option key={t.value} value={t.value}>
                                        {t.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2 sm:justify-between">
                        {location ? (
                            <OnlineOnly>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={toggle}
                                    className={location.is_active ? 'text-pd-danger hover:bg-pd-danger-soft hover:text-pd-danger' : undefined}
                                >
                                    {location.is_active ? 'Désactiver' : 'Réactiver'}
                                </Button>
                            </OnlineOnly>
                        ) : (
                            <span />
                        )}
                        <span className="flex gap-2">
                            <Button type="button" variant="outline" onClick={onClose}>
                                Annuler
                            </Button>
                            <OnlineOnly>
                                <Button type="submit" disabled={processing}>
                                    Enregistrer
                                </Button>
                            </OnlineOnly>
                        </span>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

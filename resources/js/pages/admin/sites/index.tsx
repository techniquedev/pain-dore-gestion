import { LocationDialog, type LocationRow } from '@/components/admin/location-dialog';
import { SCREEN_ICONS } from '@/components/app/navigation';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { Field, NativeSelect } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Option, type SharedData } from '@/types';
import { router, useForm, usePage } from '@inertiajs/react';
import { MapPin, Plus, Warehouse } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type Location = LocationRow;

interface Site {
    id: string;
    code: string;
    name: string;
    type: string;
    type_label: string;
    type_short_label: string;
    address: string | null;
    is_active: boolean;
    locations: Location[];
}

type SiteForm = { code: string; name: string; type: string; address: string };

export default function SitesIndex({
    sites,
    types,
    locationTypes,
    can,
}: {
    sites: Site[];
    types: Option[];
    locationTypes: Option[];
    can: { manage: boolean };
}) {
    const { errors } = usePage<SharedData>().props;
    const [editing, setEditing] = useState<Site | 'new' | null>(null);
    const [toggling, setToggling] = useState<Site | null>(null);
    const [location, setLocation] = useState<{ site: Site; location: Location | null } | null>(null);

    return (
        <AppLayout title="Sites & emplacements">
            <PageHeader
                icon={SCREEN_ICONS.sites}
                title="Sites & emplacements"
                subtitle="Chaque site et ses emplacements de stockage. Un site désactivé garde son historique."
                actions={
                    can.manage && (
                        <OnlineOnly>
                            <Button onClick={() => setEditing('new')}>
                                <Plus className="size-4" /> Nouveau site
                            </Button>
                        </OnlineOnly>
                    )
                }
            />

            {errors.action && <p className="bg-pd-danger-soft text-pd-danger mb-4 rounded-[10px] px-4 py-2.5 text-sm font-medium">{errors.action}</p>}

            <div className="grid items-start gap-4 xl:grid-cols-2">
                {sites.map((site) => (
                    <Card
                        key={site.id}
                        className={site.is_active ? undefined : 'opacity-75'}
                        title={
                            <span className="flex flex-wrap items-center gap-2">
                                <span className="text-pd-muted">{site.code}</span>
                                <span>{site.name}</span>
                            </span>
                        }
                        actions={
                            <>
                                <Badge variant="info">{site.type_short_label}</Badge>
                                {site.is_active ? <Badge variant="success">Actif</Badge> : <Badge variant="neutral">Désactivé</Badge>}
                            </>
                        }
                    >
                        {site.address && (
                            <p className="text-pd-muted -mt-2 mb-4 flex items-center gap-1.5 text-sm">
                                <MapPin className="size-3.5" aria-hidden /> {site.address}
                            </p>
                        )}

                        {site.locations.length === 0 ? (
                            <EmptyState
                                icon={Warehouse}
                                className="border-pd-line rounded-[10px] border border-dashed"
                                action={
                                    can.manage &&
                                    site.is_active && (
                                        <OnlineOnly>
                                            <Button size="sm" variant="outline" onClick={() => setLocation({ site, location: null })}>
                                                <Plus className="size-4" /> Emplacement
                                            </Button>
                                        </OnlineOnly>
                                    )
                                }
                            >
                                Aucun emplacement.
                            </EmptyState>
                        ) : (
                            <ul className="divide-pd-line border-pd-line divide-y rounded-[10px] border">
                                {site.locations.map((l) => (
                                    <li key={l.id} className="flex items-center gap-3 px-4 py-2.5 text-sm">
                                        <span className="text-pd-ink min-w-20 shrink-0 font-semibold whitespace-nowrap">{l.code}</span>
                                        <span className="text-pd-ink flex-1">
                                            {l.name}
                                            {l.type_label !== l.name && <span className="text-pd-muted block text-xs">{l.type_label}</span>}
                                        </span>
                                        {!l.is_active && <Badge variant="neutral">Inactif</Badge>}
                                        {can.manage && (
                                            <OnlineOnly>
                                                <button
                                                    type="button"
                                                    onClick={() => setLocation({ site, location: l })}
                                                    className="text-pd-accent hover:text-pd-accent-strong text-sm font-semibold"
                                                >
                                                    Modifier
                                                </button>
                                            </OnlineOnly>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}

                        {can.manage && (
                            <div className="mt-4 flex gap-2">
                                <OnlineOnly>
                                    <Button size="sm" variant="outline" onClick={() => setEditing(site)}>
                                        Modifier le site
                                    </Button>
                                </OnlineOnly>
                                {site.is_active && site.locations.length > 0 && (
                                    <OnlineOnly>
                                        <Button size="sm" variant="outline" onClick={() => setLocation({ site, location: null })}>
                                            <Plus className="size-4" /> Emplacement
                                        </Button>
                                    </OnlineOnly>
                                )}
                                <OnlineOnly>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        className={site.is_active ? 'text-pd-danger hover:bg-pd-danger-soft hover:text-pd-danger' : undefined}
                                        onClick={() => setToggling(site)}
                                    >
                                        {site.is_active ? 'Désactiver' : 'Réactiver'}
                                    </Button>
                                </OnlineOnly>
                            </div>
                        )}
                    </Card>
                ))}
            </div>

            {location !== null && (
                <LocationDialog
                    site={location.site}
                    location={location.location}
                    sites={sites.filter((s) => s.is_active)}
                    types={locationTypes}
                    onClose={() => setLocation(null)}
                />
            )}

            {editing !== null && <SiteDialog site={editing === 'new' ? null : editing} types={types} onClose={() => setEditing(null)} />}

            <Dialog open={toggling !== null} onOpenChange={(open) => !open && setToggling(null)}>
                <DialogContent>
                    {toggling && (
                        <>
                            <DialogHeader>
                                <DialogTitle>{toggling.is_active ? 'Désactiver ce site ?' : 'Réactiver ce site ?'}</DialogTitle>
                                <DialogDescription>
                                    {toggling.is_active
                                        ? 'Les rôles attribués sur ce site ne donneront plus accès à l’application, et aucun compte ne pourra y être affecté. Rien n’est supprimé.'
                                        : 'Les rôles attribués sur ce site redonnent accès à l’application.'}
                                </DialogDescription>
                            </DialogHeader>
                            <DialogFooter className="gap-2">
                                <Button variant="outline" onClick={() => setToggling(null)}>
                                    Annuler
                                </Button>
                                <OnlineOnly>
                                    <Button
                                        variant={toggling.is_active ? 'destructive' : 'default'}
                                        onClick={() =>
                                            router.post(
                                                route(toggling.is_active ? 'admin.sites.deactivate' : 'admin.sites.reactivate', toggling.id),
                                                {},
                                                { preserveScroll: true, onFinish: () => setToggling(null) },
                                            )
                                        }
                                    >
                                        {toggling.is_active ? 'Désactiver' : 'Réactiver'}
                                    </Button>
                                </OnlineOnly>
                            </DialogFooter>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function SiteDialog({ site, types, onClose }: { site: Site | null; types: Option[]; onClose: () => void }) {
    const { data, setData, post, put, processing, errors, transform } = useForm<SiteForm>({
        code: site?.code ?? '',
        name: site?.name ?? '',
        type: site?.type ?? 'shop',
        address: site?.address ?? '',
    });
    const formErrors = errors as Partial<Record<keyof SiteForm | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (site === null) {
            post(route('admin.sites.store'), options);
        } else {
            transform(({ name, type, address }) => ({ name, type, address }));
            put(route('admin.sites.update', site.id), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{site ? `Modifier ${site.code}` : 'Nouveau site'}</DialogTitle>
                        <DialogDescription>{site ? 'Le code du site ne change pas.' : 'Le code est définitif (ex. SITE4).'}</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        {formErrors.action && <p className="text-pd-danger text-sm font-medium">{formErrors.action}</p>}
                        {site === null && (
                            <Field id="code" label="Code" error={formErrors.code}>
                                <Input
                                    id="code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                    maxLength={20}
                                    required
                                    className="w-40"
                                />
                            </Field>
                        )}
                        <Field id="site-name" label="Nom" error={formErrors.name}>
                            <Input id="site-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        </Field>
                        <Field id="type" label="Type" error={formErrors.type}>
                            <NativeSelect id="type" value={data.type} onChange={(e) => setData('type', e.target.value)}>
                                {types.map((t) => (
                                    <option key={t.value} value={t.value}>
                                        {t.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field id="address" label="Adresse (facultatif)" error={formErrors.address}>
                            <Input id="address" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                        </Field>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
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

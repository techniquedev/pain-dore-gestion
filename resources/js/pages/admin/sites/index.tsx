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

interface Location {
    id: string;
    code: string;
    name: string;
    type: string;
    type_label: string;
    is_active: boolean;
}

type Line = 'bakery' | 'pastry' | 'dairy';

const PRODUCTIONS: { line: Line; label: string; badge: string }[] = [
    { line: 'bakery', label: 'Produit de la boulangerie', badge: 'Boulangerie' },
    { line: 'pastry', label: 'Produit de la pâtisserie', badge: 'Pâtisserie' },
    { line: 'dairy', label: 'Produit des produits laitiers', badge: 'Produits laitiers' },
];

interface Site {
    id: string;
    code: string;
    name: string;
    type: string;
    type_label: string;
    type_short_label: string;
    address: string | null;
    is_active: boolean;
    produces: Line[];
    locations: Location[];
}

type SiteForm = { name: string; type: string; address: string } & Record<`produces_${Line}`, boolean>;

export default function SitesIndex({ sites, types, can }: { sites: Site[]; types: Option[]; can: { manage: boolean } }) {
    const { errors } = usePage<SharedData>().props;
    const [editing, setEditing] = useState<Site | 'new' | null>(null);
    const [toggling, setToggling] = useState<Site | null>(null);

    return (
        <AppLayout title="Sites & emplacements">
            <PageHeader
                icon={SCREEN_ICONS.sites}
                title="Sites & emplacements"
                subtitle="Chaque site a les trois mêmes emplacements. Le magasin général est unique, sur le site principal."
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

                        <p className="mb-4 flex flex-wrap items-center gap-2 text-sm">
                            <span className="text-pd-muted">Production :</span>
                            {site.produces.length === 0
                                ? 'aucune'
                                : PRODUCTIONS.filter((p) => site.produces.includes(p.line)).map((p) => (
                                      <Badge key={p.line} variant="success">
                                          {p.badge}
                                      </Badge>
                                  ))}
                        </p>

                        {site.locations.length === 0 ? (
                            <EmptyState icon={Warehouse} className="border-pd-line rounded-[10px] border border-dashed">
                                Aucun emplacement : ce site ne tient pas de stock.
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
    const { data, setData, post, put, processing, errors } = useForm<SiteForm>({
        name: site?.name ?? '',
        type: site?.type ?? 'shop',
        address: site?.address ?? '',
        produces_bakery: site?.produces.includes('bakery') ?? false,
        produces_pastry: site?.produces.includes('pastry') ?? false,
        produces_dairy: site?.produces.includes('dairy') ?? false,
    });
    const formErrors = errors as Partial<Record<keyof SiteForm | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (site === null) {
            post(route('admin.sites.store'), options);
        } else {
            put(route('admin.sites.update', site.id), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{site ? `Modifier ${site.code}` : 'Nouveau site'}</DialogTitle>
                        <DialogDescription>
                            {site ? 'Le code du site ne change pas.' : 'Le code est attribué automatiquement et ne change plus.'}
                        </DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        {formErrors.action && <p className="text-pd-danger text-sm font-medium">{formErrors.action}</p>}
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
                        <fieldset className="grid gap-2.5">
                            <legend className="text-pd-neutral mb-2 text-[13px] font-medium">Ce site</legend>
                            {PRODUCTIONS.map((p) => (
                                <label key={p.line} className="flex items-center gap-2.5 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={data[`produces_${p.line}`]}
                                        onChange={(e) => setData(`produces_${p.line}`, e.target.checked)}
                                        className="accent-pd-accent size-4"
                                    />
                                    {p.label}
                                </label>
                            ))}
                            <p className="text-pd-muted text-xs">
                                Une case cochée crée l’atelier du site. Pour la décocher, l’atelier doit être vide.
                            </p>
                        </fieldset>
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

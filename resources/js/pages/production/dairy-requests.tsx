import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { pieces } from '@/components/production/batch-parts';
import { ReasonDialog } from '@/components/production/reason-dialog';
import { digits } from '@/components/production/result-fields';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { FilterTabs } from '@/shared/filter-tabs';
import { Field, NativeSelect } from '@/shared/form';
import { formatDateTime } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type SharedData } from '@/types';
import { type DairyRequest } from '@/types/production';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type Status = DairyRequest['status'];

interface DairyForm {
    /** Sites du gérant ; vide pour les autres postes. */
    sites: { id: string; label: string }[];
    products: { id: string; title: string }[];
}

interface Props {
    requests: DairyRequest[];
    form: DairyForm;
    toProduce: { product_id: string; product: string; quantity: number }[];
    can: { create: boolean; decide: boolean; produce: boolean };
}

const TABS: Record<Status, string> = {
    requested: 'À valider',
    approved: 'Validées',
    done: 'Terminées',
    refused: 'Refusées',
    cancelled: 'Annulées',
};

const variants: Record<Status, BadgeVariant> = {
    requested: 'warning',
    approved: 'info',
    done: 'success',
    refused: 'danger',
    cancelled: 'neutral',
};

/** Étapes qui demandent un motif. */
const REASONS = {
    cancel: { title: 'Annuler', description: 'La direction ne la verra plus à valider.', submit: 'Annuler la demande' },
    refuse: { title: 'Refuser', description: 'Le gérant verra ce motif.', submit: 'Refuser la demande' },
    close: { title: 'Terminer', description: 'Le reste de la demande ne sera pas livré.', submit: 'Terminer sans livrer le reste' },
} as const;

/** Produits laitiers : le gérant demande pour son site, la direction décide, le producteur laitier produit et livre. */
export default function DairyRequests({ requests, form, toProduce, can }: Props) {
    const { errors } = usePage<SharedData>().props;
    const onlyProduces = can.produce && !can.create && !can.decide;
    const statuses = (Object.keys(TABS) as Status[]).filter((s) => !onlyProduces || s === 'approved' || s === 'done');
    const [status, setStatus] = useState<Status>(statuses[0]);
    const [creating, setCreating] = useState(false);
    const [asking, setAsking] = useState<{ step: keyof typeof REASONS; request: DairyRequest } | null>(null);
    const rows = requests.filter((r) => r.status === status);

    return (
        <AppLayout title="Demandes de produits laitiers">
            <PageHeader
                icon={SCREEN_ICONS.dairy_requests}
                title="Demandes de produits laitiers"
                subtitle={
                    can.produce
                        ? 'Les demandes validées de tous les sites'
                        : can.decide
                          ? 'Validez ou refusez les demandes des sites'
                          : 'La direction valide votre demande, le producteur laitier la prépare'
                }
                actions={
                    can.create && (
                        <OnlineOnly>
                            <Button size="lg" onClick={() => setCreating(true)}>
                                <Plus className="size-4" /> Nouvelle demande
                            </Button>
                        </OnlineOnly>
                    )
                }
            />
            <FormError>{errors.action}</FormError>
            {can.produce && (
                <Card title="À produire, tous sites" className="mb-5">
                    {toProduce.length === 0 ? (
                        <p className="text-pd-muted text-sm">Aucune demande validée en attente.</p>
                    ) : (
                        <>
                            <ul className="divide-pd-line grid divide-y">
                                {toProduce.map((p) => (
                                    <li key={p.product_id} className="flex justify-between gap-3 py-2 text-[15px]">
                                        <span>{p.product}</span>
                                        <span className="font-semibold tabular-nums">{pieces(p.quantity)}</span>
                                    </li>
                                ))}
                            </ul>
                            <div className="mt-4 flex flex-wrap gap-3">
                                <Button asChild>
                                    <Link href={route('production.run')}>Déclarer une production</Link>
                                </Button>
                                <Button asChild variant="outline">
                                    <Link href={route('production.dispatch')}>Livrer aux sites</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Card>
            )}
            <FilterTabs
                label="Filtrer par statut"
                options={statuses.map((value) => ({ value, label: TABS[value], count: requests.filter((r) => r.status === value).length }))}
                value={status}
                onChange={setStatus}
            />
            {rows.length === 0 ? (
                <Card>
                    <EmptyState icon={SCREEN_ICONS.dairy_requests}>Aucune demande dans ce statut.</EmptyState>
                </Card>
            ) : (
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    {rows.map((r) => (
                        <Card key={r.id} title={r.number} actions={<Badge variant={variants[r.status]}>{r.status_label}</Badge>}>
                            <p className="text-pd-muted -mt-2 mb-3 text-[13px]">{r.site}</p>
                            <ul className="divide-pd-line grid divide-y">
                                {r.lines.map((l) => (
                                    <li key={l.product_id} className="flex justify-between gap-3 py-2 text-[15px]">
                                        <span>{l.product}</span>
                                        <span className="text-right font-semibold whitespace-nowrap tabular-nums">
                                            {pieces(l.quantity)}
                                            {l.delivered !== undefined && (r.status === 'approved' || r.status === 'done') && (
                                                <span className="text-pd-muted block text-xs font-normal">{pieces(l.delivered)} livrés</span>
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <p className="text-pd-muted mt-3 text-xs">
                                Demandé par {r.created_by ?? '—'} le {formatDateTime(r.created_at)}
                                {r.decided_at && (
                                    <>
                                        <br />
                                        {r.status === 'refused' ? 'Refusé' : 'Validé'} par {r.decided_by ?? '—'} le {formatDateTime(r.decided_at)}
                                    </>
                                )}
                            </p>
                            {r.comment && <p className="mt-2 text-sm">{r.comment}</p>}
                            {r.reason && <p className="text-pd-muted mt-2 text-sm">Motif : {r.reason}</p>}
                            <div className="mt-4 flex flex-wrap gap-3 empty:hidden">
                                {can.decide && r.status === 'requested' && (
                                    <>
                                        <OnlineOnly>
                                            <Button
                                                onClick={() => router.post(route('production.dairy.approve', r.id), {}, { preserveScroll: true })}
                                            >
                                                Valider
                                            </Button>
                                        </OnlineOnly>
                                        <OnlineOnly>
                                            <Button variant="outline" onClick={() => setAsking({ step: 'refuse', request: r })}>
                                                Refuser
                                            </Button>
                                        </OnlineOnly>
                                    </>
                                )}
                                {can.create && r.status === 'requested' && (
                                    <OnlineOnly>
                                        <Button variant="outline" onClick={() => setAsking({ step: 'cancel', request: r })}>
                                            Annuler la demande
                                        </Button>
                                    </OnlineOnly>
                                )}
                                {can.produce && r.status === 'approved' && (
                                    <OnlineOnly>
                                        <Button variant="outline" onClick={() => setAsking({ step: 'close', request: r })}>
                                            Ne pas livrer le reste
                                        </Button>
                                    </OnlineOnly>
                                )}
                            </div>
                        </Card>
                    ))}
                </div>
            )}
            {creating && <CreateDialog form={form} onClose={() => setCreating(false)} />}
            {asking && (
                <ReasonDialog
                    title={`${REASONS[asking.step].title} ${asking.request.number}`}
                    description={REASONS[asking.step].description}
                    url={route(`production.dairy.${asking.step}`, asking.request.id)}
                    submitLabel={REASONS[asking.step].submit}
                    onClose={() => setAsking(null)}
                />
            )}
        </AppLayout>
    );
}

function CreateDialog({ form, onClose }: { form: DairyForm; onClose: () => void }) {
    const { data, setData, transform, post, processing, errors } = useForm({
        site_id: form.sites[0]?.id ?? '',
        comment: '',
        quantities: {} as Record<string, string>,
    });
    const formErrors = errors as Record<string, string | undefined>;
    const filled = Object.values(data.quantities).some((q) => Number(q) > 0);
    transform(({ quantities, ...rest }) => ({
        ...rest,
        lines: Object.entries(quantities)
            .filter(([, quantity]) => Number(quantity) > 0)
            .map(([product_id, quantity]) => ({ product_id, quantity })),
    }));
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('production.dairy.store'), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92dvh] max-w-xl overflow-y-auto">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Nouvelle demande de produits laitiers</DialogTitle>
                        <DialogDescription>Indiquez les quantités voulues. Laissez vide ce dont vous n’avez pas besoin.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        {form.sites.length > 1 && (
                            <Field id="site" label="Site" error={formErrors.site_id}>
                                <NativeSelect id="site" required value={data.site_id} onChange={(e) => setData('site_id', e.target.value)}>
                                    {form.sites.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        )}
                        <ul className="divide-pd-line grid divide-y">
                            {form.products.map((p) => (
                                <li key={p.id} className="grid grid-cols-[1fr_7rem] items-center gap-3 py-2">
                                    <span className="text-[15px]">{p.title}</span>
                                    <Input
                                        aria-label={`Quantité de ${p.title}`}
                                        inputMode="numeric"
                                        placeholder="0"
                                        value={data.quantities[p.id] ?? ''}
                                        onChange={(e) => setData('quantities', { ...data.quantities, [p.id]: digits(e.target.value) })}
                                        className="h-12 text-right text-lg tabular-nums"
                                    />
                                </li>
                            ))}
                        </ul>
                        <Field id="comment" label="Commentaire (facultatif)" error={formErrors.comment}>
                            <Input id="comment" maxLength={500} value={data.comment} onChange={(e) => setData('comment', e.target.value)} />
                        </Field>
                        <FormError>{formErrors.action ?? Object.values(formErrors)[0]}</FormError>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" size="lg" variant="outline" onClick={onClose}>
                            Fermer
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" size="lg" disabled={processing || !filled}>
                                Envoyer à la direction
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

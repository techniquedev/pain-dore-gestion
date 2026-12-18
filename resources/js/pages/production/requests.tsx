import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { type EditableLine, LinesEditor } from '@/components/delivery/lines-editor';
import { FromTo } from '@/components/production/from-to';
import { ReasonDialog } from '@/components/production/reason-dialog';
import { RequestList } from '@/components/production/request-list';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { FilterTabs } from '@/shared/filter-tabs';
import { Field, NativeSelect } from '@/shared/form';
import { formatUnits } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type MaterialRequest } from '@/types/production';
import { type ProductOption } from '@/types/stock';
import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface RequestFormData {
    /** Lieu de départ : le magasin général. */
    from: string;
    /** Ateliers des sites de l'utilisateur (tous pour la direction), avec ce qu'il leur reste. */
    workshops: { id: string; code: string; name: string; site: string; levels: Record<string, string> }[];
    products: ProductOption[];
}

const TABS: Record<MaterialRequest['status'], string> = {
    requested: 'À préparer',
    prepared: 'Bon envoyé',
    received: 'Reçues',
    cancelled: 'Annulées',
};

/** Responsable de production pour son site, ou direction en son absence : demander des matières pour un atelier. Le magasinier général prépare le bon. */
export default function Requests({ requests, form }: { requests: MaterialRequest[]; form: RequestFormData }) {
    const [status, setStatus] = useState<MaterialRequest['status']>('requested');
    const [creating, setCreating] = useState(false);
    const [cancelling, setCancelling] = useState<MaterialRequest | null>(null);
    const rows = requests.filter((r) => r.status === status);

    return (
        <AppLayout title="Demandes de matières">
            <PageHeader
                icon={SCREEN_ICONS.material_requests}
                title="Demandes de matières"
                subtitle="Le magasinier général prépare le bon, l’atelier confirme sa réception"
                actions={
                    <OnlineOnly>
                        <Button size="lg" onClick={() => setCreating(true)}>
                            <Plus className="size-4" /> Nouvelle demande
                        </Button>
                    </OnlineOnly>
                }
            />
            <FilterTabs
                label="Filtrer par statut"
                options={(Object.keys(TABS) as MaterialRequest['status'][]).map((value) => ({
                    value,
                    label: TABS[value],
                    count: requests.filter((r) => r.status === value).length,
                }))}
                value={status}
                onChange={setStatus}
            />
            {rows.length === 0 ? (
                <Card>
                    <EmptyState icon={SCREEN_ICONS.material_requests}>Aucune demande dans ce statut.</EmptyState>
                </Card>
            ) : (
                <RequestList
                    requests={rows}
                    actions={(r) =>
                        r.status === 'requested' && (
                            <OnlineOnly>
                                <Button variant="outline" className="mt-4" onClick={() => setCancelling(r)}>
                                    Annuler la demande
                                </Button>
                            </OnlineOnly>
                        )
                    }
                />
            )}
            {creating && <CreateDialog form={form} onClose={() => setCreating(false)} />}
            {cancelling && (
                <ReasonDialog
                    title={`Annuler ${cancelling.number}`}
                    description="Le magasinier général ne la préparera pas."
                    url={route('production.requests.cancel', cancelling.id)}
                    submitLabel="Annuler la demande"
                    onClose={() => setCancelling(null)}
                />
            )}
        </AppLayout>
    );
}

function CreateDialog({ form, onClose }: { form: RequestFormData; onClose: () => void }) {
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Porto-Novo' }).format(new Date());
    const { data, setData, post, processing, errors } = useForm({
        workshop_id: '',
        needed_on: today,
        days: '1',
        comment: '',
        lines: [{ product_id: '', quantity: '', unit: 'stock' }] as EditableLine[],
    });
    const formErrors = errors as Record<string, string | undefined>;
    const workshop = form.workshops.find((w) => w.id === data.workshop_id);
    const chosen = form.products.filter((p) => data.lines.some((l) => l.product_id === p.id));
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('production.requests.store'), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92dvh] max-w-2xl overflow-y-auto">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Nouvelle demande de matières</DialogTitle>
                        <DialogDescription>Indiquez les quantités totales, pour tous les jours couverts.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <Field id="workshop" label="Atelier" error={formErrors.workshop_id}>
                            <NativeSelect id="workshop" required value={data.workshop_id} onChange={(e) => setData('workshop_id', e.target.value)}>
                                <option value="">Choisir…</option>
                                {form.workshops.map((w) => (
                                    <option key={w.id} value={w.id}>
                                        {w.name} · {w.site}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <FromTo from={form.from} to={workshop ? `${workshop.name} · ${workshop.site}` : 'atelier à choisir'} />
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field id="needed" label="Pour le" error={formErrors.needed_on}>
                                <Input
                                    id="needed"
                                    type="date"
                                    required
                                    min={today}
                                    value={data.needed_on}
                                    onChange={(e) => setData('needed_on', e.target.value)}
                                />
                            </Field>
                            <Field id="days" label="Nombre de jours couverts" error={formErrors.days}>
                                <Input
                                    id="days"
                                    type="number"
                                    min={1}
                                    max={31}
                                    required
                                    value={data.days}
                                    onChange={(e) => setData('days', e.target.value)}
                                />
                            </Field>
                        </div>
                        <LinesEditor
                            label="Matières et quantités"
                            lines={data.lines}
                            products={form.products}
                            errors={formErrors}
                            onChange={(lines) => setData('lines', lines)}
                        />
                        {workshop && chosen.length > 0 && (
                            <p className="text-pd-muted text-[13px]">
                                Déjà dans l’atelier :{' '}
                                {chosen
                                    .map((p) => `${p.name} ${formatUnits(workshop.levels[p.id] ?? '0', p.stock_unit_short, p.stock_unit_plural)}`)
                                    .join(' · ')}
                            </p>
                        )}
                        <Field id="comment" label="Commentaire (facultatif)" error={formErrors.comment}>
                            <Input id="comment" maxLength={500} value={data.comment} onChange={(e) => setData('comment', e.target.value)} />
                        </Field>
                        <FormError>{formErrors.action ?? formErrors.lines}</FormError>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" size="lg" variant="outline" onClick={onClose}>
                            Fermer
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" size="lg" disabled={processing}>
                                Envoyer la demande
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

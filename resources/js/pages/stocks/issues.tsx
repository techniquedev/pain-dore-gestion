import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { type EditableLine, LinesEditor } from '@/components/delivery/lines-editor';
import { FromTo } from '@/components/production/from-to';
import { IssueList } from '@/components/production/issue-list';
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
import { type Issue, type MaterialRequest } from '@/types/production';
import { type LotsByWarehouse, type ProductOption, type Warehouse } from '@/types/stock';
import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface IssueForm {
    /** Sortie sans demande : direction seulement. */
    direct: boolean;
    stores: Warehouse[];
    workshops: Warehouse[];
    products: ProductOption[];
    /** Lieu de départ => matière => quantité disponible. */
    levels: Record<string, Record<string, string>>;
    lots: LotsByWarehouse;
}

const TABS: Record<Issue['status'], string> = { issued: 'À confirmer', confirmed: 'Confirmés', refused: 'Refusés' };

/** Stocks › Sorties vers les ateliers : le magasinier général prépare les demandes de matières, l'atelier confirme. La direction seule peut sortir sans demande, avec un motif. */
export default function Issues({ issues, requests, form }: { issues: Issue[]; requests: MaterialRequest[]; form: IssueForm }) {
    const [status, setStatus] = useState<Issue['status']>('issued');
    const [creating, setCreating] = useState<MaterialRequest | 'direct' | null>(null);
    const rows = issues.filter((i) => i.status === status);

    return (
        <AppLayout title="Sorties vers les ateliers">
            <PageHeader
                icon={SCREEN_ICONS.issues}
                title="Sorties vers les ateliers"
                subtitle="Le stock bouge quand l’atelier confirme"
                actions={
                    form.direct && (
                        <OnlineOnly>
                            <Button size="lg" onClick={() => setCreating('direct')}>
                                <Plus className="size-4" /> Sortie directe
                            </Button>
                        </OnlineOnly>
                    )
                }
            />
            {requests.length > 0 && (
                <section className="mb-8">
                    <h2 className="text-pd-ink mb-3 text-base font-semibold">Demandes à préparer au magasin général</h2>
                    <RequestList
                        requests={requests}
                        actions={(r) => (
                            <OnlineOnly>
                                <Button className="mt-4 h-12" onClick={() => setCreating(r)}>
                                    Préparer le bon
                                </Button>
                            </OnlineOnly>
                        )}
                    />
                </section>
            )}
            <FilterTabs
                label="Filtrer par statut"
                options={(Object.keys(TABS) as Issue['status'][]).map((value) => ({
                    value,
                    label: TABS[value],
                    count: issues.filter((i) => i.status === value).length,
                }))}
                value={status}
                onChange={setStatus}
            />
            {rows.length === 0 ? (
                <Card>
                    <EmptyState icon={SCREEN_ICONS.issues}>Aucun bon de sortie dans ce statut.</EmptyState>
                </Card>
            ) : (
                <IssueList issues={rows} />
            )}
            {creating && <CreateDialog form={form} request={creating === 'direct' ? null : creating} onClose={() => setCreating(null)} />}
        </AppLayout>
    );
}

/** Bon pour une demande, ou sortie directe de la direction : du magasin général vers tout atelier, d'un emplacement vers un atelier du même site. */
function CreateDialog({ form, request, onClose }: { form: IssueForm; request: MaterialRequest | null; onClose: () => void }) {
    const stores = form.stores.filter((s) => request === null || s.type === 'central_store');
    const { data, setData, post, processing, errors } = useForm({
        from_warehouse_id: stores[0]?.id ?? '',
        workshop_id: request?.workshop_id ?? '',
        request_id: request?.id ?? null,
        reason: '',
        days: String(request?.days ?? 1),
        lines: (request?.lines.map((l) => ({ product_id: l.product_id, quantity: l.quantity, unit: 'stock' })) ?? [
            { product_id: '', quantity: '', unit: 'stock' },
        ]) as EditableLine[],
    });
    const formErrors = errors as Record<string, string | undefined>;
    const store = stores.find((s) => s.id === data.from_warehouse_id);
    const workshops = form.workshops.filter((w) => store?.type === 'central_store' || w.site_id === store?.site_id);
    const levels = form.levels[data.from_warehouse_id] ?? {};
    const asked = request?.lines.map((l) => l.product_id);
    const available = form.products.filter((p) => (asked ? asked.includes(p.id) : levels[p.id]));
    const chosen = available.filter((p) => data.lines.some((l) => l.product_id === p.id));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('stocks.issues.store'), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92dvh] max-w-2xl overflow-y-auto">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{request ? `Bon pour la demande ${request.number}` : 'Sortie directe vers un atelier'}</DialogTitle>
                        <DialogDescription>
                            {request
                                ? 'Ajustez les quantités si le stock ne suffit pas.'
                                : 'Cas exceptionnel, sans demande de matières. L’atelier devra confirmer les quantités reçues.'}
                        </DialogDescription>
                    </DialogHeader>
                    {request && <FromTo from={request.from} to={`${request.workshop} · ${request.site}`} />}
                    <OnlineFieldset>
                        {request === null && (
                            <div className="grid gap-5 sm:grid-cols-2">
                                <Field id="bs-from" label="Lieu de départ" error={formErrors.from_warehouse_id}>
                                    <NativeSelect
                                        id="bs-from"
                                        required
                                        value={data.from_warehouse_id}
                                        onChange={(e) =>
                                            setData({
                                                ...data,
                                                from_warehouse_id: e.target.value,
                                                workshop_id: '',
                                                lines: [{ product_id: '', quantity: '', unit: 'stock' }],
                                            })
                                        }
                                    >
                                        {stores.map((w) => (
                                            <option key={w.id} value={w.id}>
                                                {w.code} · {w.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                <Field id="bs-to" label="Atelier destinataire" error={formErrors.workshop_id}>
                                    <NativeSelect
                                        id="bs-to"
                                        required
                                        value={data.workshop_id}
                                        onChange={(e) => setData('workshop_id', e.target.value)}
                                    >
                                        <option value="">Choisir…</option>
                                        {workshops.map((w) => (
                                            <option key={w.id} value={w.id}>
                                                {w.code} · {w.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                <Field id="bs-reason" label="Motif de la sortie sans demande" error={formErrors.reason} className="sm:col-span-2">
                                    <Input
                                        id="bs-reason"
                                        required
                                        maxLength={500}
                                        value={data.reason}
                                        onChange={(e) => setData('reason', e.target.value)}
                                    />
                                </Field>
                            </div>
                        )}
                        <Field id="bs-days" label="Jours couverts par le bon" error={formErrors.days} className="sm:w-60">
                            <Input
                                id="bs-days"
                                type="number"
                                min={1}
                                max={31}
                                required
                                value={data.days}
                                onChange={(e) => setData('days', e.target.value)}
                            />
                        </Field>
                        <LinesEditor
                            label="Matières et quantités"
                            lines={data.lines}
                            products={available}
                            lots={form.lots[data.from_warehouse_id]}
                            errors={formErrors}
                            onChange={(lines) => setData('lines', lines)}
                        />
                        {chosen.length > 0 && (
                            <p className="text-pd-muted text-[13px]">
                                Disponible :{' '}
                                {chosen
                                    .map((p) => `${p.name} ${formatUnits(levels[p.id] ?? '0', p.stock_unit_short, p.stock_unit_plural)}`)
                                    .join(' · ')}
                            </p>
                        )}
                        <FormError>{formErrors.action ?? formErrors.lines}</FormError>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" size="lg" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" size="lg" disabled={processing}>
                                Émettre le bon
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

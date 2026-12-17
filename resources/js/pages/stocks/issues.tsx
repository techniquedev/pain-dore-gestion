import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { type EditableLine, LinesEditor } from '@/components/delivery/lines-editor';
import { IssueList } from '@/components/production/issue-list';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { FilterTabs } from '@/shared/filter-tabs';
import { Field, NativeSelect } from '@/shared/form';
import { formatUnits } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Issue } from '@/types/production';
import { type LotsByWarehouse, type ProductOption, type Warehouse } from '@/types/stock';
import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface IssueForm {
    stores: Warehouse[];
    workshops: Warehouse[];
    products: ProductOption[];
    /** Lieu de départ => matière => quantité disponible. */
    levels: Record<string, Record<string, string>>;
    lots: LotsByWarehouse;
}

const TABS: Record<Issue['status'], string> = { issued: 'À confirmer', confirmed: 'Confirmés', refused: 'Refusés' };

/** Stocks › Sorties vers les ateliers : le magasinier général ou le gérant émet, l'atelier confirme. */
export default function Issues({ issues, form }: { issues: Issue[]; form: IssueForm }) {
    const [status, setStatus] = useState<Issue['status']>('issued');
    const [creating, setCreating] = useState(false);
    const rows = issues.filter((i) => i.status === status);

    return (
        <AppLayout title="Sorties vers les ateliers">
            <PageHeader
                icon={SCREEN_ICONS.issues}
                title="Sorties vers les ateliers"
                subtitle="Le stock bouge quand l’atelier confirme"
                actions={
                    <OnlineOnly>
                        <Button size="lg" onClick={() => setCreating(true)}>
                            <Plus className="size-4" /> Nouvelle sortie
                        </Button>
                    </OnlineOnly>
                }
            />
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
            {creating && <CreateDialog form={form} onClose={() => setCreating(false)} />}
        </AppLayout>
    );
}

function CreateDialog({ form, onClose }: { form: IssueForm; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({
        from_warehouse_id: form.stores[0]?.id ?? '',
        workshop_id: '',
        lines: [{ product_id: '', quantity: '', unit: 'stock' }] as EditableLine[],
    });
    const formErrors = errors as Record<string, string | undefined>;
    const site = form.stores.find((s) => s.id === data.from_warehouse_id)?.site_id;
    const levels = form.levels[data.from_warehouse_id] ?? {};
    const available = form.products.filter((p) => levels[p.id]);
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
                        <DialogTitle>Nouvelle sortie vers un atelier</DialogTitle>
                        <DialogDescription>L’atelier devra confirmer les quantités reçues.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field id="bs-from" label="Lieu de départ" error={formErrors.from_warehouse_id}>
                                <NativeSelect
                                    id="bs-from"
                                    required
                                    value={data.from_warehouse_id}
                                    onChange={(e) =>
                                        setData({
                                            from_warehouse_id: e.target.value,
                                            workshop_id: '',
                                            lines: [{ product_id: '', quantity: '', unit: 'stock' }],
                                        })
                                    }
                                >
                                    {form.stores.map((w) => (
                                        <option key={w.id} value={w.id}>
                                            {w.code} · {w.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field id="bs-to" label="Atelier destinataire" error={formErrors.workshop_id}>
                                <NativeSelect id="bs-to" required value={data.workshop_id} onChange={(e) => setData('workshop_id', e.target.value)}>
                                    <option value="">Choisir…</option>
                                    {form.workshops
                                        .filter((w) => w.site_id === site)
                                        .map((w) => (
                                            <option key={w.id} value={w.id}>
                                                {w.code} · {w.name}
                                            </option>
                                        ))}
                                </NativeSelect>
                            </Field>
                        </div>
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
                                {chosen.map((p) => `${p.name} ${formatUnits(levels[p.id], p.stock_unit_short, p.stock_unit_plural)}`).join(' · ')}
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

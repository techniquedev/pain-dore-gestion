import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { type EditableLine, LinesEditor } from '@/components/delivery/lines-editor';
import { DeliveryStatusBadge } from '@/components/delivery/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { FilterTabs } from '@/shared/filter-tabs';
import { Field, NativeSelect } from '@/shared/form';
import { formatDateTime } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type DeliveryHeader, type DeliveryStatus } from '@/types/delivery';
import { type ProductOption, type SiteOption, type Warehouse } from '@/types/stock';
import { Link, router, useForm } from '@inertiajs/react';
import { Plus, Truck } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type Row = DeliveryHeader & { lines_count: number };

interface DeliveryForm {
    sites: SiteOption[];
    from: Warehouse[];
    to: Warehouse[];
    products: ProductOption[];
}

const TABS: Record<DeliveryStatus, string> = {
    to_prepare: 'À préparer',
    change_requested: 'Modification demandée',
    sent: 'En cours de livraison',
    received: 'Réceptionnés',
    cancelled: 'Annulés',
};

const columns: Column<Row>[] = [
    {
        key: 'number',
        header: 'Bon',
        cell: (d) => (
            <Link href={route('stocks.deliveries.show', d.id)} className="text-pd-accent hover:text-pd-accent-strong font-semibold whitespace-nowrap">
                {d.number}
            </Link>
        ),
    },
    { key: 'status', header: 'Statut', cell: (d) => <DeliveryStatusBadge status={d.status} label={d.status_label} /> },
    {
        key: 'from',
        header: 'Provenance',
        cell: (d) => (
            <span>
                {d.from.site}
                <span className="text-pd-muted block text-xs">{d.from.warehouse}</span>
            </span>
        ),
    },
    {
        key: 'to',
        header: 'Destination',
        cell: (d) => (
            <span>
                {d.to.site}
                <span className="text-pd-muted block text-xs">{d.to.warehouse}</span>
            </span>
        ),
    },
    { key: 'lines', header: 'Articles', align: 'right', cell: (d) => <span className="tabular-nums">{d.lines_count}</span> },
    { key: 'sent', header: 'Envoyé le', cell: (d) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(d.sent_at)}</span> },
    { key: 'received', header: 'Reçu le', cell: (d) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(d.received_at)}</span> },
];

interface Props {
    status: DeliveryStatus;
    /** Seulement les statuts que l'utilisateur peut voir. */
    counts: Partial<Record<DeliveryStatus, number>>;
    deliveries: Row[];
    form: DeliveryForm | null;
}

export default function DeliveriesIndex({ status, counts, deliveries, form }: Props) {
    const [creating, setCreating] = useState(false);

    return (
        <AppLayout title="Bons de livraison">
            <PageHeader
                icon={SCREEN_ICONS.deliveries}
                title="Bons de livraison"
                subtitle="Du magasin central vers les sites — une seule réception par bon"
                actions={
                    form && (
                        <OnlineOnly>
                            <Button onClick={() => setCreating(true)}>
                                <Plus className="size-4" /> Nouveau bon
                            </Button>
                        </OnlineOnly>
                    )
                }
            />
            <FilterTabs<DeliveryStatus>
                label="Filtrer par statut"
                options={(Object.keys(TABS) as DeliveryStatus[]).flatMap((value) => {
                    const count = counts[value];

                    return count === undefined ? [] : [{ value, label: TABS[value], count }];
                })}
                value={status}
                onChange={(value) => router.get(route('stocks.deliveries.index'), { status: value }, { preserveState: true, replace: true })}
            />
            <DataTable
                columns={columns}
                rows={deliveries}
                rowKey={(d) => d.id}
                empty={<EmptyState icon={Truck}>Aucun bon de livraison dans ce statut.</EmptyState>}
            />
            {creating && form && <CreateDialog form={form} onClose={() => setCreating(false)} />}
        </AppLayout>
    );
}

function CreateDialog({ form, onClose }: { form: DeliveryForm; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({
        to_site_id: '',
        from_warehouse_id: form.from[0]?.id ?? '',
        to_warehouse_id: '',
        lines: [{ product_id: '', quantity: '', unit: 'stock' }] as EditableLine[],
    });
    const formErrors = errors as Record<string, string | undefined>;
    const arrivals = form.to.filter((w) => w.site_id === data.to_site_id && w.id !== data.from_warehouse_id);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('stocks.deliveries.store'));
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92dvh] max-w-2xl overflow-y-auto">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Nouveau bon de livraison</DialogTitle>
                        <DialogDescription>Le magasinier central enverra exactement ces quantités, ou demandera une modification.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <Field id="bl-from" label="Emplacement de départ" error={formErrors.from_warehouse_id}>
                            <NativeSelect id="bl-from" value={data.from_warehouse_id} onChange={(e) => setData('from_warehouse_id', e.target.value)}>
                                {form.from.map((w) => (
                                    <option key={w.id} value={w.id}>
                                        {w.code} · {w.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field id="bl-site" label="Site destinataire" error={formErrors.to_site_id}>
                                <NativeSelect
                                    id="bl-site"
                                    required
                                    value={data.to_site_id}
                                    onChange={(e) => setData((d) => ({ ...d, to_site_id: e.target.value, to_warehouse_id: '' }))}
                                >
                                    <option value="">Choisir…</option>
                                    {form.sites.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.code} · {s.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field id="bl-to" label="Emplacement d’arrivée" error={formErrors.to_warehouse_id}>
                                <NativeSelect
                                    id="bl-to"
                                    required
                                    disabled={data.to_site_id === ''}
                                    value={data.to_warehouse_id}
                                    onChange={(e) => setData('to_warehouse_id', e.target.value)}
                                >
                                    <option value="">Choisir…</option>
                                    {arrivals.map((w) => (
                                        <option key={w.id} value={w.id}>
                                            {w.code} · {w.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        </div>
                        <LinesEditor lines={data.lines} products={form.products} errors={formErrors} onChange={(lines) => setData('lines', lines)} />
                        <FormError>{formErrors.action ?? formErrors.lines}</FormError>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                Créer le bon
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

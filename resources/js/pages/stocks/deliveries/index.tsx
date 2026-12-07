import { SCREEN_ICONS } from '@/components/app/navigation';
import { ProductOptions } from '@/components/stock/product-options';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { FilterTabs } from '@/shared/filter-tabs';
import { Field, NativeSelect } from '@/shared/form';
import { formatDateTime } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type DeliveryHeader, type DeliveryStatus } from '@/types/delivery';
import { type ProductOption, type SiteOption, type Warehouse } from '@/types/stock';
import { Link, useForm } from '@inertiajs/react';
import { Plus, Trash2, Truck } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type Row = DeliveryHeader & { lines_count: number };
type Filter = 'all' | 'to_prepare' | 'sent' | 'received';

interface DeliveryForm {
    sites: SiteOption[];
    from: Warehouse[];
    to: Warehouse[];
    products: ProductOption[];
}

const statusVariant: Record<DeliveryStatus, BadgeVariant> = { to_prepare: 'warning', sent: 'info', received: 'success', cancelled: 'neutral' };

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
    { key: 'status', header: 'Statut', cell: (d) => <Badge variant={statusVariant[d.status]}>{d.status_label}</Badge> },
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

export default function DeliveriesIndex({ deliveries, form }: { deliveries: Row[]; form: DeliveryForm | null }) {
    const [filter, setFilter] = useState<Filter>('all');
    const [creating, setCreating] = useState(false);
    const count = (status: DeliveryStatus) => deliveries.filter((d) => d.status === status).length;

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
            <FilterTabs<Filter>
                label="Filtrer par statut"
                options={[
                    { value: 'all', label: 'Tous', count: deliveries.length },
                    { value: 'to_prepare', label: 'À préparer', count: count('to_prepare') },
                    { value: 'sent', label: 'En cours de livraison', count: count('sent') },
                    { value: 'received', label: 'Réceptionnés', count: count('received') },
                ]}
                value={filter}
                onChange={setFilter}
            />
            <DataTable
                columns={columns}
                rows={deliveries.filter((d) => filter === 'all' || d.status === filter)}
                rowKey={(d) => d.id}
                empty={<EmptyState icon={Truck}>Aucun bon de livraison{filter === 'all' ? ' pour le moment' : ' dans ce statut'}.</EmptyState>}
            />
            {creating && form && <CreateDialog form={form} onClose={() => setCreating(false)} />}
        </AppLayout>
    );
}

type Line = { product_id: string; quantity: string; unit: 'stock' | 'purchase' };

function CreateDialog({ form, onClose }: { form: DeliveryForm; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({
        to_site_id: '',
        from_warehouse_id: form.from[0]?.id ?? '',
        to_warehouse_id: '',
        lines: [{ product_id: '', quantity: '', unit: 'stock' }] as Line[],
    });
    const formErrors = errors as Record<string, string | undefined>;
    const arrivals = form.to.filter((w) => w.site_id === data.to_site_id && w.id !== data.from_warehouse_id);
    const setLine = (i: number, patch: Partial<Line>) =>
        setData(
            'lines',
            data.lines.map((l, j) => (j === i ? { ...l, ...patch } : l)),
        );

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
                        <DialogDescription>Le magasinier central saisira ensuite les quantités réellement envoyées.</DialogDescription>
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
                        <div className="grid gap-3">
                            <span className="text-pd-neutral text-[13px] font-medium">Articles et quantités demandées</span>
                            {data.lines.map((line, i) => {
                                const product = form.products.find((p) => p.id === line.product_id);
                                const error =
                                    formErrors[`lines.${i}.product_id`] ?? formErrors[`lines.${i}.quantity`] ?? formErrors[`lines.${i}.unit`];

                                return (
                                    <div key={i} className="grid gap-2">
                                        <div className="grid items-start gap-2 sm:grid-cols-[1fr_7rem_11rem_auto]">
                                            <NativeSelect
                                                aria-label={`Article ligne ${i + 1}`}
                                                required
                                                value={line.product_id}
                                                onChange={(e) => setLine(i, { product_id: e.target.value, unit: 'stock' })}
                                            >
                                                <option value="">Article…</option>
                                                <ProductOptions products={form.products} />
                                            </NativeSelect>
                                            <Input
                                                aria-label={`Quantité demandée ligne ${i + 1}`}
                                                inputMode="decimal"
                                                placeholder="Quantité"
                                                required
                                                value={line.quantity}
                                                onChange={(e) => setLine(i, { quantity: e.target.value })}
                                            />
                                            <NativeSelect
                                                aria-label={`Unité ligne ${i + 1}`}
                                                value={line.unit}
                                                onChange={(e) => setLine(i, { unit: e.target.value as Line['unit'] })}
                                            >
                                                <option value="stock">{product ? product.stock_unit_plural : 'Unité de stock'}</option>
                                                {product?.purchase_unit_label && <option value="purchase">{product.purchase_unit_label}</option>}
                                            </NativeSelect>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Retirer la ligne ${i + 1}`}
                                                disabled={data.lines.length === 1}
                                                onClick={() =>
                                                    setData(
                                                        'lines',
                                                        data.lines.filter((_, j) => j !== i),
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                        {error && <p className="text-pd-danger text-xs font-medium">{error}</p>}
                                    </div>
                                );
                            })}
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setData('lines', [...data.lines, { product_id: '', quantity: '', unit: 'stock' }])}
                                >
                                    <Plus className="size-4" /> Article
                                </Button>
                            </div>
                        </div>
                        {(formErrors.action || formErrors.lines) && (
                            <p role="alert" className="bg-pd-danger-soft text-pd-danger rounded-[10px] px-4 py-2.5 text-sm font-medium">
                                {formErrors.action ?? formErrors.lines}
                            </p>
                        )}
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

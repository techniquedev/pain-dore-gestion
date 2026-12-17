import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { formatDay, pieces } from '@/components/production/batch-parts';
import { ReasonDialog } from '@/components/production/reason-dialog';
import { digits } from '@/components/production/result-fields';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { FilterTabs } from '@/shared/filter-tabs';
import { Field, NativeSelect } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Order } from '@/types/production';
import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface OrderFormData {
    sites: { id: string; label: string; lines: string[] }[];
    products: { id: string; title: string; line: string }[];
}

const TABS: Record<Order['status'], string> = { open: 'À préparer', ready: 'Prêtes', cancelled: 'Annulées' };
const variants: Record<Order['status'], BadgeVariant> = { open: 'warning', ready: 'success', cancelled: 'neutral' };

/** Commandes des clients : le responsable de production les gère ; une caissière en saisit quand il est absent. */
export default function Orders({ orders, form, today, can }: { orders: Order[]; form: OrderFormData; today: string; can: { manage: boolean } }) {
    const [status, setStatus] = useState<Order['status']>('open');
    const [editing, setEditing] = useState<Order | 'new' | null>(null);
    const [cancelling, setCancelling] = useState<Order | null>(null);

    const columns: Column<Order>[] = [
        {
            key: 'number',
            header: 'Commande',
            cell: (o) => (
                <span>
                    <span className="font-medium whitespace-nowrap">{o.number}</span>
                    <span className="block">{o.customer}</span>
                </span>
            ),
        },
        { key: 'deliver', header: 'Livraison', cell: (o) => <span className="whitespace-nowrap tabular-nums">{formatDay(o.deliver_on)}</span> },
        { key: 'site', header: 'Site de production', cell: (o) => o.site },
        {
            key: 'lines',
            header: 'Produits',
            className: 'min-w-52',
            cell: (o) => (
                <ul className="grid gap-0.5">
                    {o.lines.map((l) => (
                        <li key={l.id}>
                            {l.product} <span className="text-pd-muted tabular-nums">× {pieces(l.quantity)}</span>
                            {l.ready && <span className="text-pd-success text-xs font-semibold"> prêt</span>}
                        </li>
                    ))}
                    {o.comment && <li className="text-pd-muted text-xs">{o.comment}</li>}
                </ul>
            ),
        },
        {
            key: 'status',
            header: 'Statut',
            cell: (o) => (
                <span className="grid justify-items-start gap-1">
                    <Badge variant={variants[o.status]}>{o.status_label}</Badge>
                    <span className="text-pd-muted text-xs">
                        Saisie par {o.created_by ?? '—'}
                        {o.manager_absent && ', responsable absent'}
                    </span>
                    {o.cancel_reason && <span className="text-xs">Motif : {o.cancel_reason}</span>}
                </span>
            ),
        },
        ...(can.manage
            ? [
                  {
                      key: 'actions',
                      header: <span className="sr-only">Actions</span>,
                      align: 'right' as const,
                      cell: (o: Order) =>
                          o.status !== 'cancelled' && (
                              <OnlineOnly>
                                  <span className="flex justify-end gap-2">
                                      <Button size="sm" variant="outline" onClick={() => setEditing(o)}>
                                          Modifier
                                      </Button>
                                      <Button size="sm" variant="outline" onClick={() => setCancelling(o)}>
                                          Annuler
                                      </Button>
                                  </span>
                              </OnlineOnly>
                          ),
                  },
              ]
            : []),
    ];

    return (
        <AppLayout title="Commandes">
            <PageHeader
                icon={SCREEN_ICONS.orders}
                title="Commandes"
                subtitle={
                    can.manage
                        ? 'Transmises au boulanger ou au pâtissier du site choisi'
                        : 'Celles que vous avez saisies en l’absence du responsable de production'
                }
                actions={
                    <OnlineOnly>
                        <Button size="lg" onClick={() => setEditing('new')}>
                            <Plus className="size-4" /> Nouvelle commande
                        </Button>
                    </OnlineOnly>
                }
            />
            <FilterTabs
                label="Filtrer par statut"
                options={(Object.keys(TABS) as Order['status'][]).map((value) => ({
                    value,
                    label: TABS[value],
                    count: orders.filter((o) => o.status === value).length,
                }))}
                value={status}
                onChange={setStatus}
            />
            <DataTable
                columns={columns}
                rows={orders.filter((o) => o.status === status)}
                rowKey={(o) => o.id}
                empty={<EmptyState icon={SCREEN_ICONS.orders}>Aucune commande dans ce statut.</EmptyState>}
            />
            {editing && (
                <OrderDialog
                    order={editing === 'new' ? null : editing}
                    form={form}
                    today={today}
                    manages={can.manage}
                    onClose={() => setEditing(null)}
                />
            )}
            {cancelling && (
                <ReasonDialog
                    title={`Annuler ${cancelling.number}`}
                    description="L’atelier ne la verra plus dans sa liste à produire."
                    url={route('production.orders.cancel', cancelling.id)}
                    submitLabel="Annuler la commande"
                    onClose={() => setCancelling(null)}
                />
            )}
        </AppLayout>
    );
}

function OrderDialog({
    order,
    form,
    today,
    manages,
    onClose,
}: {
    order: Order | null;
    form: OrderFormData;
    today: string;
    manages: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        site_id: order?.site_id ?? (form.sites.length === 1 ? form.sites[0].id : ''),
        customer: order?.customer ?? '',
        deliver_on: order?.deliver_on ?? today,
        comment: order?.comment ?? '',
        manager_absent: false as boolean,
        lines: order?.lines.map((l) => ({ product_id: l.product_id, quantity: String(l.quantity) })) ?? [{ product_id: '', quantity: '' }],
    });
    const formErrors = errors as Record<string, string | undefined>;
    const site = form.sites.find((s) => s.id === data.site_id);
    const products = form.products.filter((p) => site?.lines.includes(p.line));
    const setLine = (i: number, patch: Partial<(typeof data.lines)[number]>) =>
        setData(
            'lines',
            data.lines.map((l, j) => (j === i ? { ...l, ...patch } : l)),
        );
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (order) put(route('production.orders.update', order.id), options);
        else post(route('production.orders.store'), options);
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92dvh] max-w-2xl overflow-y-auto">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{order ? `Modifier ${order.number}` : 'Nouvelle commande'}</DialogTitle>
                        <DialogDescription>Elle apparaît dans « À produire » du boulanger ou du pâtissier du site.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field id="customer" label="Client" error={formErrors.customer}>
                                <Input
                                    id="customer"
                                    required
                                    maxLength={150}
                                    value={data.customer}
                                    onChange={(e) => setData('customer', e.target.value)}
                                />
                            </Field>
                            <Field id="deliver" label="Date de livraison" error={formErrors.deliver_on}>
                                <Input
                                    id="deliver"
                                    type="date"
                                    required
                                    min={order && order.deliver_on < today ? order.deliver_on : today}
                                    value={data.deliver_on}
                                    onChange={(e) => setData('deliver_on', e.target.value)}
                                />
                            </Field>
                        </div>
                        <Field id="site" label="Site de production" error={formErrors.site_id}>
                            <NativeSelect id="site" required value={data.site_id} onChange={(e) => setData('site_id', e.target.value)}>
                                <option value="">Choisir…</option>
                                {form.sites.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <div className="grid gap-3">
                            <span className="text-pd-neutral text-[13px] font-medium">Produits et quantités</span>
                            {data.lines.map((line, i) => (
                                <div key={i} className="grid gap-1">
                                    <div className="grid grid-cols-[1fr_7rem_auto] gap-2">
                                        <NativeSelect
                                            aria-label={`Produit ligne ${i + 1}`}
                                            required
                                            value={line.product_id}
                                            onChange={(e) => setLine(i, { product_id: e.target.value })}
                                        >
                                            <option value="">{site ? 'Produit…' : 'Choisir d’abord le site'}</option>
                                            {products.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.title}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        <Input
                                            aria-label={`Quantité ligne ${i + 1}`}
                                            inputMode="numeric"
                                            placeholder="Pièces"
                                            required
                                            value={line.quantity}
                                            onChange={(e) => setLine(i, { quantity: digits(e.target.value) })}
                                        />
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
                                    {(formErrors[`lines.${i}.product_id`] ?? formErrors[`lines.${i}.quantity`]) && (
                                        <p className="text-pd-danger text-xs font-medium">
                                            {formErrors[`lines.${i}.product_id`] ?? formErrors[`lines.${i}.quantity`]}
                                        </p>
                                    )}
                                </div>
                            ))}
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setData('lines', [...data.lines, { product_id: '', quantity: '' }])}
                                >
                                    <Plus className="size-4" /> Produit
                                </Button>
                            </div>
                        </div>
                        <Field id="comment" label="Précision pour l’atelier (facultatif)" error={formErrors.comment}>
                            <Input id="comment" maxLength={500} value={data.comment} onChange={(e) => setData('comment', e.target.value)} />
                        </Field>
                        {!manages && (
                            <label className="flex items-center gap-3 text-sm">
                                <input
                                    type="checkbox"
                                    required
                                    checked={data.manager_absent}
                                    onChange={(e) => setData('manager_absent', e.target.checked)}
                                    className="accent-pd-accent size-5"
                                />
                                Responsable de production absent : je saisis la commande à sa place
                            </label>
                        )}
                        <FormError>{formErrors.action ?? formErrors.lines}</FormError>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" size="lg" variant="outline" onClick={onClose}>
                            Fermer
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" size="lg" disabled={processing}>
                                {order ? 'Enregistrer' : 'Transmettre à l’atelier'}
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

import { MovementDialog } from '@/components/stock/movement-dialog';
import { StockCards } from '@/components/stock/stock-cards';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { Field } from '@/shared/form';
import { formatFcfa, formatUnits } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import {
    type CentralRow,
    type MaterialIdentity,
    type MovementForm,
    type StockCell,
    type StockOverviewData,
    type StockState,
    siteLabel,
} from '@/types/stock';
import { router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Props {
    overview: StockOverviewData;
    sites: { id: string; code: string; name: string }[];
    selectedSite: string | null;
    consolidated: boolean;
    movementForm: MovementForm | null;
    can: { minimum: boolean };
}

const stateBadge: Record<StockState, { label: string; variant: 'success' | 'warning' | 'danger' }> = {
    ok: { label: 'Disponible', variant: 'success' },
    below: { label: 'Sous le minimum', variant: 'warning' },
    out: { label: 'Rupture', variant: 'danger' },
};

function purchase(m: MaterialIdentity, cell: StockCell, which: 'stock' | 'minimum'): string {
    const p = which === 'stock' ? cell.stock_purchase : cell.minimum_purchase;
    if (p !== null && m.purchase_unit_short && m.purchase_unit_plural) {
        return formatUnits(p, m.purchase_unit_short, m.purchase_unit_plural);
    }

    return formatUnits(which === 'stock' ? cell.stock : cell.minimum, m.stock_unit_short, m.stock_unit_plural);
}

const centralColumns: Column<CentralRow>[] = [
    { key: 'sku', header: 'Code', cell: (r) => <span className="font-medium">{r.sku}</span> },
    { key: 'name', header: 'Matière', cell: (r) => r.name },
    { key: 'unit', header: 'Unité d’achat', cell: (r) => r.purchase_unit_label ?? r.stock_unit_plural },
    {
        key: 'stock',
        header: 'Stock',
        align: 'right',
        cell: (r) => (
            <span className="whitespace-nowrap tabular-nums" title={formatUnits(r.stock, r.stock_unit_short, r.stock_unit_plural)}>
                {purchase(r, r, 'stock')}
                {r.stock_purchase !== null && (
                    <span className="text-pd-muted block text-xs">{formatUnits(r.stock, r.stock_unit_short, r.stock_unit_plural)}</span>
                )}
            </span>
        ),
    },
    {
        key: 'minimum',
        header: 'Minimum',
        align: 'right',
        cell: (r) => <span className="whitespace-nowrap tabular-nums">{purchase(r, r, 'minimum')}</span>,
    },
    {
        key: 'cost',
        header: 'Coût de référence',
        align: 'right',
        cell: (r) => <span className="whitespace-nowrap tabular-nums">{r.reference_cost === null ? '—' : formatFcfa(r.reference_cost)}</span>,
    },
    { key: 'value', header: 'Valeur', align: 'right', cell: (r) => <span className="whitespace-nowrap tabular-nums">{formatFcfa(r.value)}</span> },
    { key: 'state', header: 'État', cell: (r) => <Badge variant={stateBadge[r.state].variant}>{stateBadge[r.state].label}</Badge> },
];

export default function StocksIndex({ overview, sites, selectedSite, consolidated, movementForm, can }: Props) {
    const [moving, setMoving] = useState(false);
    const [editing, setEditing] = useState<{ siteId: string; siteCode: string; material: MaterialIdentity; cell: StockCell } | null>(null);

    const siteColumns: Column<StockOverviewData['site_rows'][number]>[] = [
        { key: 'name', header: 'Matière', cell: (r) => <span className="font-medium">{r.name}</span> },
        ...overview.sites.map((s) => ({
            key: s.id,
            header: siteLabel(s.code),
            align: 'right' as const,
            cell: (r: StockOverviewData['site_rows'][number]) => {
                const cell = r.cells[s.id];

                return (
                    <span className="whitespace-nowrap tabular-nums">
                        <span
                            className={
                                cell.state === 'ok'
                                    ? undefined
                                    : cell.state === 'out'
                                      ? 'text-pd-danger font-semibold'
                                      : 'text-pd-warning font-semibold'
                            }
                        >
                            {formatUnits(cell.stock, r.stock_unit_short, r.stock_unit_plural)}
                        </span>
                        <OnlineOnly>
                            <button
                                type="button"
                                disabled={!can.minimum}
                                onClick={() => setEditing({ siteId: s.id, siteCode: s.code, material: r, cell })}
                                className="text-pd-muted enabled:hover:text-pd-accent-strong block w-full text-right text-xs"
                                title={can.minimum ? 'Modifier le minimum de ce site' : undefined}
                            >
                                min {formatUnits(cell.minimum, r.stock_unit_short, r.stock_unit_plural)}
                                {cell.overridden && ' (site)'}
                            </button>
                        </OnlineOnly>
                    </span>
                );
            },
        })),
    ];

    return (
        <AppLayout title="Magasin & stocks">
            <PageHeader
                title="Magasin et stocks"
                subtitle="Magasin central (MAG-MP) et magasins des sites — stocks valorisés au coût de référence"
                actions={
                    movementForm && (
                        <OnlineOnly>
                            <Button onClick={() => setMoving(true)}>
                                <Plus className="size-4" /> Nouveau mouvement
                            </Button>
                        </OnlineOnly>
                    )
                }
            />

            {sites.length > 1 && (
                <SegmentedControl
                    label="Sites"
                    className="mb-5"
                    options={[
                        { value: 'all', label: consolidated ? `Vue consolidée (${sites.length} sites)` : 'Tous mes sites' },
                        ...sites.map((s) => ({ value: s.id, label: siteLabel(s.code) })),
                    ]}
                    value={selectedSite ?? 'all'}
                    onChange={(value) =>
                        router.get(route('stocks.index'), value === 'all' ? {} : { site: value }, { preserveState: true, replace: true })
                    }
                />
            )}

            <StockCards overview={overview} />

            {overview.central.map((c) => (
                <section key={c.id} className="mt-8">
                    <h2 className="text-pd-ink mb-3 text-base font-semibold">Magasin central ({c.code}) — matières premières</h2>
                    <DataTable columns={centralColumns} rows={c.rows} rowKey={(r) => r.product_id} />
                </section>
            ))}

            <section className="mt-8">
                <h2 className="text-pd-ink text-base font-semibold">Magasins de site — stock disponible</h2>
                <p className="text-pd-muted mb-3 text-[13px]">
                    Calculé à partir des mouvements de chaque site. Minimum par site{can.minimum && ' (cliquer pour le modifier)'}.
                </p>
                <DataTable
                    columns={siteColumns}
                    rows={overview.site_rows}
                    rowKey={(r) => r.product_id}
                    empty="Aucun magasin de site dans ce périmètre."
                />
            </section>

            {moving && movementForm && <MovementDialog form={movementForm} onClose={() => setMoving(false)} />}
            {editing && <MinimumDialog {...editing} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}

function MinimumDialog({
    siteId,
    siteCode,
    material,
    cell,
    onClose,
}: {
    siteId: string;
    siteCode: string;
    material: MaterialIdentity;
    cell: StockCell;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        site_id: siteId,
        product_id: material.product_id,
        quantity: cell.overridden ? cell.minimum : '',
    });
    const formErrors = errors as Record<string, string | undefined>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('stocks.minimums.store'), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>
                            Minimum de {material.name} — {siteLabel(siteCode)}
                        </DialogTitle>
                        <DialogDescription>
                            Laisser vide pour appliquer le minimum global de la matière. La modification est tracée dans le journal d’audit.
                        </DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        {formErrors.action && <p className="text-pd-danger text-sm font-medium">{formErrors.action}</p>}
                        <Field id="min-qty" label={`Minimum (${material.stock_unit_plural})`} error={formErrors.quantity}>
                            <Input
                                id="min-qty"
                                inputMode="decimal"
                                value={data.quantity}
                                onChange={(e) => setData('quantity', e.target.value)}
                                className="w-40"
                            />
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

import { SCREEN_ICONS } from '@/components/app/navigation';
import { MovementDialog } from '@/components/stock/movement-dialog';
import { StockCards } from '@/components/stock/stock-cards';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { FilterTabs } from '@/shared/filter-tabs';
import { Field } from '@/shared/form';
import { formatFcfa, formatUnits } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type Tone } from '@/shared/tone';
import { type CentralRow, type MaterialIdentity, type MovementForm, type StockCell, type StockOverviewData, type StockState } from '@/types/stock';
import { router, useForm } from '@inertiajs/react';
import { PackageOpen, Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Props {
    tab: 'raw' | 'finished';
    overview: StockOverviewData;
    sites: { id: string; code: string; name: string }[];
    selectedSite: string | null;
    consolidated: boolean;
    movementForm: MovementForm | null;
    can: { minimum: boolean; view_values: boolean; view_finished: boolean };
}

const stateBadge: Record<StockState, { label: string; variant: 'success' | 'warning' | 'danger' }> = {
    ok: { label: 'Disponible', variant: 'success' },
    below: { label: 'Sous le minimum', variant: 'warning' },
    out: { label: 'Rupture', variant: 'danger' },
};

type StateFilter = 'all' | 'below' | 'out';

const stateTone: Record<StockState, Tone> = { ok: 'success', below: 'warning', out: 'danger' };

/** État d'une ligne multi-sites : le pire de ses cellules (rupture > sous le minimum > disponible). */
function worstState(cells: Record<string, StockCell>): StockState {
    const states = Object.values(cells).map((c) => c.state);

    return states.includes('out') ? 'out' : states.includes('below') ? 'below' : 'ok';
}

function stateTabs(states: StockState[]): { value: StateFilter; label: string; count: number }[] {
    return [
        { value: 'all', label: 'Toutes', count: states.length },
        { value: 'below', label: 'Sous le minimum', count: states.filter((st) => st === 'below').length },
        { value: 'out', label: 'Rupture', count: states.filter((st) => st === 'out').length },
    ];
}

const keep = (filter: StateFilter, state: StockState) => filter === 'all' || filter === state;

function purchase(m: MaterialIdentity, cell: StockCell, which: 'stock' | 'minimum'): string {
    const p = which === 'stock' ? cell.stock_purchase : cell.minimum_purchase;
    if (p !== null && m.purchase_unit_short && m.purchase_unit_plural) {
        return formatUnits(p, m.purchase_unit_short, m.purchase_unit_plural);
    }

    return formatUnits(which === 'stock' ? cell.stock : cell.minimum, m.stock_unit_short, m.stock_unit_plural);
}

const centralColumns: Column<CentralRow>[] = [
    { key: 'sku', header: 'Code', cell: (r) => <span className="font-medium whitespace-nowrap">{r.sku}</span> },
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
        cell: (r) => <span className="whitespace-nowrap tabular-nums">{r.reference_cost == null ? '—' : formatFcfa(r.reference_cost)}</span>,
    },
    {
        key: 'value',
        header: 'Valeur',
        align: 'right',
        cell: (r) => <span className="whitespace-nowrap tabular-nums">{formatFcfa(r.value ?? 0)}</span>,
    },
    { key: 'state', header: 'État', cell: (r) => <Badge variant={stateBadge[r.state].variant}>{stateBadge[r.state].label}</Badge> },
];

export default function StocksIndex({ tab, overview, sites, selectedSite, consolidated, movementForm, can }: Props) {
    const finished = tab === 'finished';
    const visit = (next: { tab?: string; site?: string | null }) => {
        const query = { tab, site: selectedSite, ...next };
        router.get(
            route('stocks.index'),
            { ...(query.tab === 'finished' ? { tab: 'finished' } : {}), ...(query.site ? { site: query.site } : {}) },
            { preserveState: true, replace: true },
        );
    };
    const [moving, setMoving] = useState(false);
    const [editing, setEditing] = useState<{ siteId: string; siteCode: string; material: MaterialIdentity; cell: StockCell } | null>(null);
    const [centralFilter, setCentralFilter] = useState<StateFilter>('all');
    const [siteFilter, setSiteFilter] = useState<StateFilter>('all');
    const siteStates = overview.site_rows.map((r) => worstState(r.cells));
    const newMovement = movementForm && (
        <OnlineOnly>
            <Button onClick={() => setMoving(true)}>
                <Plus className="size-4" /> Nouveau mouvement
            </Button>
        </OnlineOnly>
    );
    const filteredEmpty = <EmptyState icon={PackageOpen}>Aucune référence dans cet état.</EmptyState>;

    const siteColumns: Column<StockOverviewData['site_rows'][number]>[] = [
        { key: 'sku', header: 'Code', cell: (r) => <span className="font-medium whitespace-nowrap">{r.sku}</span> },
        { key: 'name', header: finished ? 'Produit' : 'Matière', cell: (r) => r.name },
        ...overview.sites.map((s) => ({
            key: s.id,
            header: s.code,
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
                        {cell.locations?.map((l) => (
                            <span key={l.name} className="text-pd-muted block text-xs">
                                {l.name} : {formatUnits(l.stock, r.stock_unit_short, r.stock_unit_plural)}
                            </span>
                        ))}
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
                icon={SCREEN_ICONS.stock}
                title="Magasin et stocks"
                subtitle={`Magasin général et emplacements des sites${can.view_values ? ' — stocks valorisés au coût de référence' : ' — en quantités'}`}
                actions={newMovement}
            />

            {can.view_finished && (
                <SegmentedControl
                    label="Type de produits"
                    className="mb-4"
                    options={[
                        { value: 'raw', label: 'Matières premières' },
                        { value: 'finished', label: 'Produits finis' },
                    ]}
                    value={tab}
                    onChange={(value) => visit({ tab: value })}
                />
            )}

            {sites.length > 1 && (
                <SegmentedControl
                    label="Sites"
                    className="mb-2"
                    options={[
                        { value: 'all', label: consolidated ? `Vue consolidée (${sites.length} sites)` : 'Tous mes sites' },
                        ...sites.map((s) => ({ value: s.id, label: s.code })),
                    ]}
                    value={selectedSite ?? 'all'}
                    onChange={(value) => visit({ site: value === 'all' ? null : value })}
                />
            )}
            {sites.length > 1 && <p className="text-pd-muted mb-5 text-[13px]">Seuls les sites qui ont des emplacements de stock sont listés.</p>}

            <StockCards
                overview={overview}
                finished={finished}
                scope={selectedSite ? (sites.find((s) => s.id === selectedSite)?.code ?? '') : consolidated ? 'tous sites' : 'tous mes sites'}
            />

            {overview.central.map((c) => (
                <section key={c.id} className="mt-8">
                    <h2 className="text-pd-ink mb-3 text-base font-semibold">Magasin général ({c.code}) — matières premières</h2>
                    <FilterTabs
                        label={`Filtrer le magasin général ${c.code}`}
                        options={stateTabs(c.rows.map((r) => r.state))}
                        value={centralFilter}
                        onChange={setCentralFilter}
                    />
                    <DataTable
                        columns={can.view_values ? centralColumns : centralColumns.filter((col) => col.key !== 'cost' && col.key !== 'value')}
                        rows={c.rows.filter((r) => keep(centralFilter, r.state))}
                        rowKey={(r) => r.product_id}
                        rowTone={(r) => stateTone[r.state]}
                        empty={
                            centralFilter === 'all' ? (
                                <EmptyState icon={PackageOpen} action={newMovement}>
                                    Aucune matière au magasin général pour le moment.
                                </EmptyState>
                            ) : (
                                filteredEmpty
                            )
                        }
                    />
                </section>
            ))}

            <section className="mt-8">
                <h2 className="text-pd-ink text-base font-semibold">
                    {finished ? 'Produits finis — stock disponible par site' : 'Emplacements des sites — stock disponible'}
                </h2>
                <p className="text-pd-muted mb-3 text-[13px]">
                    {finished
                        ? 'Magasin général, emplacements et ateliers de chaque site.'
                        : 'Total des trois emplacements de chaque site, avec le détail.'}{' '}
                    Minimum par site
                    {can.minimum && ' (cliquer pour le modifier)'}.
                </p>
                <FilterTabs label="Filtrer le stock des sites" options={stateTabs(siteStates)} value={siteFilter} onChange={setSiteFilter} />
                <DataTable
                    columns={siteColumns}
                    rows={overview.site_rows.filter((r) => keep(siteFilter, worstState(r.cells)))}
                    rowKey={(r) => r.product_id}
                    rowTone={(r) => stateTone[worstState(r.cells)]}
                    empty={siteFilter === 'all' ? <EmptyState icon={PackageOpen}>Aucun stock de site dans ce périmètre.</EmptyState> : filteredEmpty}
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
                            Minimum de {material.name} — {siteCode}
                        </DialogTitle>
                        <DialogDescription>
                            Laisser vide pour appliquer le minimum global du produit. La modification est tracée dans le journal d’audit.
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

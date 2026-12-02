import { MovementDialog } from '@/components/stock/movement-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { NativeSelect } from '@/shared/form';
import { formatDateTime, formatUnits } from '@/shared/format';
import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type MovementForm, siteLabel } from '@/types/stock';
import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';

interface Row {
    id: string;
    occurred_at: string;
    site_code: string;
    warehouse: string;
    warehouse_name: string;
    sku: string;
    product: string;
    unit_short: string;
    unit_plural: string;
    type: string;
    type_label: string;
    quantity: string;
    balance_after: string;
    reason: string | null;
    author: string | null;
}

type Filters = { site: string | null; warehouse: string | null; product: string | null; type: string | null; from: string | null; to: string | null };

interface Props {
    history: { rows: Row[]; page: number; last_page: number; total: number };
    filters: Filters;
    sites: { id: string; code: string; name: string }[];
    types: { value: string; label: string }[];
    movementForm: MovementForm | null;
}

const typeVariant: Record<string, BadgeVariant> = {
    in: 'success',
    out: 'neutral',
    adjustment: 'warning',
    transfer_in: 'info',
    transfer_out: 'info',
    count: 'info',
};

const columns: Column<Row>[] = [
    { key: 'date', header: 'Date', cell: (r) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(r.occurred_at)}</span> },
    {
        key: 'location',
        header: 'Emplacement',
        cell: (r) => (
            <span className="whitespace-nowrap">
                {siteLabel(r.site_code)} · {r.warehouse}
            </span>
        ),
    },
    { key: 'product', header: 'Matière', cell: (r) => r.product },
    { key: 'type', header: 'Type', cell: (r) => <Badge variant={typeVariant[r.type] ?? 'neutral'}>{r.type_label}</Badge> },
    {
        key: 'qty',
        header: 'Quantité',
        align: 'right',
        cell: (r) => (
            <span className="whitespace-nowrap tabular-nums">
                {r.quantity.startsWith('-') ? '' : '+'}
                {formatUnits(r.quantity, r.unit_short, r.unit_plural)}
            </span>
        ),
    },
    {
        key: 'balance',
        header: 'Solde après',
        align: 'right',
        cell: (r) => <span className="font-medium whitespace-nowrap tabular-nums">{formatUnits(r.balance_after, r.unit_short, r.unit_plural)}</span>,
    },
    { key: 'reason', header: 'Motif', cell: (r) => r.reason ?? <span className="text-pd-muted">—</span> },
    { key: 'author', header: 'Par', cell: (r) => r.author ?? '—' },
];

export default function Movements({ history, filters, sites, types, movementForm }: Props) {
    const [moving, setMoving] = useState(false);
    const apply = (patch: Partial<Filters> & { page?: number }) => {
        const next = { ...filters, ...patch };
        router.get(route('stocks.movements'), Object.fromEntries(Object.entries(next).filter(([, v]) => v !== null && v !== '')), {
            preserveState: true,
            replace: true,
        });
    };

    return (
        <AppLayout title="Mouvements">
            <PageHeader
                title="Mouvements de stock"
                subtitle={`Journal en ajout seul, avec le solde après chaque mouvement — ${history.total} mouvement(s)`}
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

            <div className="mb-4 flex flex-wrap items-end gap-3">
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Site
                    <NativeSelect
                        value={filters.site ?? ''}
                        onChange={(e) => apply({ site: e.target.value || null, warehouse: null })}
                        className="w-44"
                    >
                        <option value="">Tous</option>
                        {sites.map((s) => (
                            <option key={s.id} value={s.id}>
                                {siteLabel(s.code)}
                            </option>
                        ))}
                    </NativeSelect>
                </label>
                {movementForm && (
                    <>
                        <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                            Emplacement
                            <NativeSelect
                                value={filters.warehouse ?? ''}
                                onChange={(e) => apply({ warehouse: e.target.value || null })}
                                className="w-52"
                            >
                                <option value="">Tous</option>
                                {movementForm.warehouses.map((w) => (
                                    <option key={w.id} value={w.id}>
                                        {siteLabel(w.site_code)} · {w.code}
                                    </option>
                                ))}
                            </NativeSelect>
                        </label>
                        <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                            Matière
                            <NativeSelect value={filters.product ?? ''} onChange={(e) => apply({ product: e.target.value || null })} className="w-56">
                                <option value="">Toutes</option>
                                {movementForm.materials.map((m) => (
                                    <option key={m.id} value={m.id}>
                                        {m.sku} · {m.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </label>
                    </>
                )}
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Type
                    <NativeSelect value={filters.type ?? ''} onChange={(e) => apply({ type: e.target.value || null })} className="w-44">
                        <option value="">Tous</option>
                        {types.map((t) => (
                            <option key={t.value} value={t.value}>
                                {t.label}
                            </option>
                        ))}
                    </NativeSelect>
                </label>
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Du
                    <Input type="date" value={filters.from ?? ''} onChange={(e) => apply({ from: e.target.value || null })} className="w-40" />
                </label>
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Au
                    <Input type="date" value={filters.to ?? ''} onChange={(e) => apply({ to: e.target.value || null })} className="w-40" />
                </label>
            </div>

            <DataTable columns={columns} rows={history.rows} rowKey={(r) => r.id} empty="Aucun mouvement pour ces filtres." />

            {history.last_page > 1 && (
                <div className="text-pd-muted mt-4 flex items-center justify-end gap-3 text-sm">
                    <Button variant="outline" size="sm" disabled={history.page <= 1} onClick={() => apply({ page: history.page - 1 })}>
                        Précédent
                    </Button>
                    Page {history.page} / {history.last_page}
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={history.page >= history.last_page}
                        onClick={() => apply({ page: history.page + 1 })}
                    >
                        Suivant
                    </Button>
                </div>
            )}

            {moving && movementForm && <MovementDialog form={movementForm} onClose={() => setMoving(false)} />}
        </AppLayout>
    );
}

import { SCREEN_ICONS } from '@/components/app/navigation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { NativeSelect } from '@/shared/form';
import { formatDateTime, formatFcfa, formatQuantity } from '@/shared/format';
import { PageHeader } from '@/shared/page-header';
import { type SoldLine } from '@/types/sales';
import { router } from '@inertiajs/react';
import { type ReactNode } from 'react';

interface Filters {
    from: string;
    to: string;
    product: string | null;
    seller: string | null;
}

interface Option {
    id: string;
    name: string;
}

interface Total extends Option {
    quantity: number;
}

interface Props {
    history: { rows: SoldLine[]; page: number; last_page: number; total: number };
    /** Toute la période filtrée, sans les tickets annulés. */
    totals: Total[];
    filters: Filters;
    products: Option[];
    /** Null pour un vendeur : il ne voit que ses ventes. */
    sellers: Option[] | null;
}

const pieces = (quantity: number) => formatQuantity(String(quantity));

/** Texte barré quand le ticket est annulé. */
function Struck({ when, children }: { when: boolean; children: ReactNode }) {
    return when ? <s className="text-pd-muted">{children}</s> : <>{children}</>;
}

const totalColumns: Column<Total>[] = [
    { key: 'name', header: 'Produit', cell: (t) => t.name },
    {
        key: 'quantity',
        header: 'Quantité vendue',
        align: 'right',
        cell: (t) => <span className="font-semibold tabular-nums">{pieces(t.quantity)}</span>,
    },
];

/** Boutique › Mes ventes : une ligne par produit vendu, et le total des quantités par produit. */
export default function MySales({ history, totals, filters, products, sellers }: Props) {
    const apply = (patch: Partial<Filters> & { page?: number }) => {
        const next = { ...filters, ...patch };
        router.get(route('shop.my-sales'), Object.fromEntries(Object.entries(next).filter(([, v]) => v !== null && v !== '')), {
            preserveState: true,
            replace: true,
        });
    };

    const columns: Column<SoldLine>[] = [
        { key: 'sold_at', header: 'Heure', cell: (l) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(l.sold_at)}</span> },
        {
            key: 'number',
            header: 'Ticket',
            cell: (l) => (
                <a
                    href={route('shop.sales.show', l.sale_id)}
                    target="_blank"
                    rel="noreferrer"
                    className="text-pd-accent hover:text-pd-accent-strong font-semibold whitespace-nowrap"
                >
                    {l.number}
                </a>
            ),
        },
        {
            key: 'product',
            header: 'Produit',
            cell: (l) => (
                <span className="grid justify-items-start gap-1">
                    <Struck when={l.cancelled}>{l.product}</Struck>
                    {l.cancelled && (
                        <span className="flex flex-wrap items-center gap-2 text-xs">
                            <Badge variant="danger">Annulé</Badge>« {l.cancel_reason} »
                        </span>
                    )}
                </span>
            ),
        },
        {
            key: 'quantity',
            header: 'Quantité',
            align: 'right',
            cell: (l) => (
                <span className="font-semibold tabular-nums">
                    <Struck when={l.cancelled}>{pieces(l.quantity)}</Struck>
                </span>
            ),
        },
        {
            key: 'amount',
            header: 'Montant',
            align: 'right',
            cell: (l) => (
                <span className="whitespace-nowrap tabular-nums">
                    <Struck when={l.cancelled}>{formatFcfa(l.line_total)}</Struck>
                </span>
            ),
        },
        { key: 'payment', header: 'Paiement', cell: (l) => l.payment },
        ...(sellers === null
            ? []
            : [
                  {
                      key: 'cashier',
                      header: 'Vendeur',
                      cell: (l: SoldLine) => (
                          <span>
                              {l.cashier ?? '—'}
                              <span className="text-pd-muted block text-xs">{l.site_code}</span>
                          </span>
                      ),
                  },
              ]),
    ];

    return (
        <AppLayout title="Mes ventes">
            <PageHeader
                icon={SCREEN_ICONS.my_sales}
                title="Mes ventes"
                subtitle={sellers === null ? 'Les produits que vous avez vendus' : 'Produits vendus, par vendeur'}
            />
            <div className="mb-4 flex flex-wrap items-end gap-3">
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Du
                    <Input
                        type="date"
                        value={filters.from}
                        onChange={(e) => {
                            const from = e.target.value;
                            if (from) apply({ from, to: from > filters.to ? from : filters.to });
                        }}
                        className="w-44"
                    />
                </label>
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Au
                    <Input
                        type="date"
                        value={filters.to}
                        onChange={(e) => {
                            const to = e.target.value;
                            if (to) apply({ to, from: to < filters.from ? to : filters.from });
                        }}
                        className="w-44"
                    />
                </label>
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Produit
                    <NativeSelect value={filters.product ?? ''} onChange={(e) => apply({ product: e.target.value || null })} className="w-56">
                        <option value="">Tous</option>
                        {products.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </NativeSelect>
                </label>
                {sellers !== null && (
                    <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                        Vendeur
                        <NativeSelect value={filters.seller ?? ''} onChange={(e) => apply({ seller: e.target.value || null })} className="w-56">
                            <option value="">Tous</option>
                            {sellers.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </label>
                )}
            </div>

            <DataTable
                columns={columns}
                rows={history.rows}
                rowKey={(l) => l.id}
                rowTone={(l) => (l.cancelled ? 'danger' : null)}
                empty={<EmptyState icon={SCREEN_ICONS.my_sales}>Aucune vente sur cette période.</EmptyState>}
            />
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

            {totals.length > 0 && (
                <section className="mt-8 max-w-xl">
                    <h2 className="text-pd-ink mb-1 text-base font-semibold">Total par produit</h2>
                    <p className="text-pd-muted mb-3 text-sm">Sur toute la période choisie, sans les tickets annulés.</p>
                    <DataTable columns={totalColumns} rows={totals} rowKey={(t) => t.id} />
                </section>
            )}
        </AppLayout>
    );
}

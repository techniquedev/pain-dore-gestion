import { SCREEN_ICONS } from '@/components/app/navigation';
import { CancelSaleDialog } from '@/components/shop/cancel-sale-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { NativeSelect } from '@/shared/form';
import { formatDateTime, formatFcfa } from '@/shared/format';
import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Sale } from '@/types/sales';
import { type SiteOption } from '@/types/stock';
import { Link, router } from '@inertiajs/react';
import { Receipt } from 'lucide-react';
import { useState } from 'react';

interface Filters {
    date: string;
    site: string | null;
    number: string;
}

interface Props {
    history: { rows: Sale[]; page: number; last_page: number; total: number };
    filters: Filters;
    /** Vide pour un vendeur : il ne voit que ses tickets. */
    sites: SiteOption[];
}

/** Boutique › Tickets : liste du jour, accès à la fiche, annulation par le gérant ou la direction. */
export default function Sales({ history, filters, sites }: Props) {
    const [number, setNumber] = useState(filters.number);
    const [cancelling, setCancelling] = useState<Sale | null>(null);

    const apply = (patch: Partial<Filters> & { page?: number }) => {
        const next = { ...filters, ...patch };
        router.get(route('shop.sales.index'), Object.fromEntries(Object.entries(next).filter(([, v]) => v !== null && v !== '')), {
            preserveState: true,
            replace: true,
        });
    };

    const columns: Column<Sale>[] = [
        {
            key: 'number',
            header: 'Ticket',
            cell: (s) => (
                <span>
                    <Link
                        href={route('shop.sales.show', s.id)}
                        className="text-pd-accent hover:text-pd-accent-strong font-semibold whitespace-nowrap"
                    >
                        {s.number}
                    </Link>
                    <span className="text-pd-muted block text-xs tabular-nums">{formatDateTime(s.sold_at)}</span>
                </span>
            ),
        },
        {
            key: 'cashier',
            header: 'Vendeur',
            cell: (s) => (
                <span>
                    {s.cashier ?? '—'}
                    <span className="text-pd-muted block text-xs">{s.site}</span>
                </span>
            ),
        },
        {
            key: 'payment',
            header: 'Paiement',
            cell: (s) => (
                <span>
                    {s.mobile_operator ?? s.payment}
                    {s.mobile_reference && <span className="text-pd-muted block text-xs">{s.mobile_reference}</span>}
                </span>
            ),
        },
        {
            key: 'total',
            header: 'Total',
            align: 'right',
            cell: (s) => <span className="font-semibold whitespace-nowrap tabular-nums">{formatFcfa(s.total_amount)}</span>,
        },
        {
            key: 'status',
            header: 'Statut',
            cell: (s) =>
                s.status === 'completed' ? (
                    <Badge variant="success">Payé</Badge>
                ) : (
                    <span className="grid justify-items-start gap-1">
                        <Badge variant="danger">Annulé</Badge>
                        <span className="text-pd-muted text-xs">
                            par {s.cancelled_by ?? '—'}, le {formatDateTime(s.cancelled_at)}
                        </span>
                        <span className="text-xs">« {s.cancel_reason} »</span>
                    </span>
                ),
        },
        {
            key: 'actions',
            header: 'Actions',
            align: 'right',
            cell: (s) => (
                <span className="flex justify-end gap-2">
                    <Button size="sm" variant="outline" asChild>
                        <Link href={route('shop.sales.show', s.id)} aria-label={`Voir le ticket ${s.number}`}>
                            Voir
                        </Link>
                    </Button>
                    {s.can_cancel && (
                        <OnlineOnly>
                            <Button size="sm" variant="outline" aria-label={`Annuler le ticket ${s.number}`} onClick={() => setCancelling(s)}>
                                Annuler
                            </Button>
                        </OnlineOnly>
                    )}
                </span>
            ),
        },
    ];

    return (
        <AppLayout title="Tickets">
            <PageHeader icon={SCREEN_ICONS.sales} title="Tickets" subtitle={sites.length > 0 ? 'Ventes en boutique' : 'Vos ventes'} />
            <form
                className="mb-4 flex flex-wrap items-center gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    apply({ number: number.trim() });
                }}
            >
                <Input
                    type="date"
                    aria-label="Date"
                    value={filters.date}
                    onChange={(e) => {
                        if (!e.target.value) return;
                        setNumber('');
                        apply({ date: e.target.value, number: '' });
                    }}
                    className="w-44"
                />
                {sites.length > 1 && (
                    <NativeSelect
                        aria-label="Site"
                        value={filters.site ?? ''}
                        onChange={(e) => apply({ site: e.target.value || null })}
                        className="w-64"
                    >
                        <option value="">Tous les sites</option>
                        {sites.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.code} · {s.name}
                            </option>
                        ))}
                    </NativeSelect>
                )}
                <Input
                    type="search"
                    aria-label="Numéro de ticket"
                    placeholder="Numéro de ticket"
                    maxLength={30}
                    value={number}
                    onChange={(e) => setNumber(e.target.value)}
                    className="w-52"
                />
                <Button type="submit" variant="outline">
                    Rechercher
                </Button>
            </form>
            <DataTable
                columns={columns}
                rows={history.rows}
                rowKey={(s) => s.id}
                rowTone={(s) => (s.status === 'cancelled' ? 'danger' : null)}
                empty={<EmptyState icon={Receipt}>{filters.number ? 'Aucun ticket trouvé.' : 'Aucun ticket ce jour-là.'}</EmptyState>}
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
            {cancelling && <CancelSaleDialog sale={cancelling} onClose={() => setCancelling(null)} />}
        </AppLayout>
    );
}

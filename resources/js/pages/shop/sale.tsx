import { SCREEN_ICONS } from '@/components/app/navigation';
import { CancelSaleDialog } from '@/components/shop/cancel-sale-dialog';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { Card } from '@/shared/card';
import { type Column, DataTable } from '@/shared/data-table';
import { formatDateTime, formatFcfa, formatQuantity } from '@/shared/format';
import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type SaleDetail } from '@/types/sales';
import { Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { type ReactNode, useState } from 'react';

type Line = SaleDetail['lines'][number] & { key: number };

const lineColumns: Column<Line>[] = [
    { key: 'name', header: 'Produit', cell: (l) => l.name },
    { key: 'quantity', header: 'Quantité', align: 'right', cell: (l) => <span className="tabular-nums">{formatQuantity(String(l.quantity))}</span> },
    {
        key: 'unit_price',
        header: 'Prix',
        align: 'right',
        cell: (l) => <span className="whitespace-nowrap tabular-nums">{formatFcfa(l.unit_price)}</span>,
    },
    {
        key: 'line_total',
        header: 'Total',
        align: 'right',
        cell: (l) => <span className="font-semibold whitespace-nowrap tabular-nums">{formatFcfa(l.line_total)}</span>,
    },
];

function Facts({ items }: { items: [string, ReactNode][] }) {
    return (
        <dl className="grid gap-3 text-sm">
            {items.map(([label, value]) => (
                <div key={label} className="grid grid-cols-[9rem_1fr] gap-3">
                    <dt className="text-pd-muted">{label}</dt>
                    <dd className="break-words">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

/** Boutique › Tickets › fiche : lignes, paiement, état ; impression et annulation. */
export default function SaleShow({ sale }: { sale: SaleDetail }) {
    const [cancelling, setCancelling] = useState(false);
    const cancelled = sale.status === 'cancelled';

    const payment: [string, ReactNode][] = [
        ['Mode', sale.payment],
        ...(sale.mobile_operator ? ([['Opérateur', sale.mobile_operator]] as [string, ReactNode][]) : []),
        ...(sale.mobile_reference ? ([['Référence', sale.mobile_reference]] as [string, ReactNode][]) : []),
        ...(sale.cash_received !== null ? ([['Espèces reçues', formatFcfa(sale.cash_received)]] as [string, ReactNode][]) : []),
        ...(sale.cash_change !== null ? ([['Monnaie rendue', formatFcfa(sale.cash_change)]] as [string, ReactNode][]) : []),
        ['Total', <span className="text-base font-bold tabular-nums">{formatFcfa(sale.total_amount)}</span>],
    ];

    return (
        <AppLayout title={`Ticket ${sale.number}`}>
            <Link
                href={route('shop.sales.index')}
                className="text-pd-muted hover:text-pd-ink mb-4 inline-flex items-center gap-1.5 text-[13px] font-semibold"
            >
                <ArrowLeft className="size-4" /> Tickets
            </Link>
            <PageHeader
                icon={SCREEN_ICONS.sales}
                title={`Ticket ${sale.number}`}
                subtitle={formatDateTime(sale.sold_at)}
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <a href={route('shop.sales.print', sale.id)} target="_blank" rel="noreferrer">
                                <Printer className="size-4" /> Imprimer le ticket
                            </a>
                        </Button>
                        {sale.can_cancel ? (
                            <OnlineOnly>
                                <Button onClick={() => setCancelling(true)}>Annuler le ticket</Button>
                            </OnlineOnly>
                        ) : (
                            <>
                                <Button disabled aria-describedby="cancel-block">
                                    Annuler le ticket
                                </Button>
                                <p id="cancel-block" className="text-pd-muted w-full text-sm sm:text-right">
                                    {sale.cancel_block}
                                </p>
                            </>
                        )}
                    </>
                }
            />
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <div className="grid gap-5">
                    <Card title="Ticket">
                        <Facts
                            items={[
                                ['Numéro', sale.number],
                                ['Date et heure', formatDateTime(sale.sold_at)],
                                ['Site', sale.site],
                                ['Vendeur', sale.cashier ?? '—'],
                                ['État', cancelled ? <Badge variant="danger">Annulé</Badge> : <Badge variant="success">Valide</Badge>],
                                ...(cancelled
                                    ? ([
                                          ['Motif', sale.cancel_reason ?? '—'],
                                          ['Annulé par', sale.cancelled_by ?? '—'],
                                          ['Annulé le', formatDateTime(sale.cancelled_at)],
                                      ] as [string, ReactNode][])
                                    : []),
                            ]}
                        />
                    </Card>
                    <Card title="Paiement">
                        <Facts items={payment} />
                    </Card>
                </div>
                <DataTable columns={lineColumns} rows={sale.lines.map((l, key) => ({ ...l, key }))} rowKey={(l) => String(l.key)} />
            </div>
            {cancelling && <CancelSaleDialog sale={sale} onClose={() => setCancelling(false)} />}
        </AppLayout>
    );
}

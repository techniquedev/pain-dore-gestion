import { SCREEN_ICONS } from '@/components/app/navigation';
import { totalColumns } from '@/components/production/batch-parts';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { ActionCards } from '@/shared/action-cards';
import { belowMinimumCard, compact, dairyRequestsCard, lockedAccountsCard } from '@/shared/attention-cards';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { Card } from '@/shared/card';
import { type Column, DataTable } from '@/shared/data-table';
import { formatDateTime, formatFcfa, formatMovementQuantity, formatQuantity, formatUnits, type MovementQuantity } from '@/shared/format';
import { KpiCard } from '@/shared/kpi-card';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type Attention } from '@/types';
import { type AlertRow } from '@/types/delivery';
import { type ProductionTotal } from '@/types/production';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

type Mode = 'day' | 'month' | 'year';

interface SiteRow {
    id: string;
    code: string;
    name: string;
    has_stock: boolean;
    /** null : site sans emplacement de stock. */
    below_count: number | null;
    value: number | null;
}

interface SalesRow {
    id: string;
    code: string;
    name: string;
    turnover_today: number;
    turnover: number;
    tickets: number;
    cancelled: number;
}

interface MovementRow extends Omit<MovementQuantity, 'quantity'> {
    id: string;
    occurred_at: string;
    site_code: string;
    warehouse: string;
    product: string;
    unit_short: string;
    unit_plural: string;
    type: string;
    type_label: string;
    quantity: string | null;
    balance_after: string | null;
    author: string | null;
}

interface Props {
    period: { mode: Mode; date: string; label: string };
    sites: { id: string; code: string; name: string }[];
    selectedSite: string | null;
    stock: { value?: number; below_count: number; below: { name: string; location: string }[] };
    siteRows: SiteRow[];
    movements: MovementRow[];
    attention: Attention;
    production: { yield: string | null; bags: string; minimum: string; rows: ProductionTotal[] };
    sales: { turnover: number; turnover_today: number; tickets: number; rows: SalesRow[] };
    alerts: { open_count: number; latest: AlertRow[] } | null;
    /** Demandes de modification de bons en attente. */
    deliveryChanges: number | null;
    dairyRequests: number | null;
}

const productionColumns = totalColumns('Site');
const dash = <span className="text-pd-muted">—</span>;
const typeVariant: Record<string, BadgeVariant> = { in: 'success', out: 'neutral', adjustment: 'warning' };

const siteColumns: Column<SiteRow>[] = [
    {
        key: 'site',
        header: 'Site',
        className: 'min-w-60',
        // Nom du site sur 2 lignes au plus ; le code ne se coupe pas.
        cell: (s) => (
            <span className="line-clamp-2 font-medium" title={`${s.code} · ${s.name}`}>
                <span className="whitespace-nowrap">{s.code}</span> · {s.name}
            </span>
        ),
    },
    {
        key: 'below',
        header: 'Matières sous le minimum',
        align: 'right',
        cell: (s) =>
            s.below_count === null ? (
                dash
            ) : s.below_count > 0 ? (
                <Badge variant="warning">{s.below_count}</Badge>
            ) : (
                <span className="tabular-nums">0</span>
            ),
    },
    {
        key: 'value',
        header: 'Valeur du stock',
        align: 'right',
        cell: (s) =>
            s.value === null ? (
                <span className="text-pd-muted whitespace-nowrap">Aucun stock</span>
            ) : (
                <span className="tabular-nums">{formatFcfa(s.value)}</span>
            ),
    },
];

const salesColumns = (period: string): Column<SalesRow>[] => [
    {
        key: 'site',
        header: 'Site',
        cell: (s) => (
            <span className="font-medium">
                <span className="whitespace-nowrap">{s.code}</span> · {s.name}
            </span>
        ),
    },
    {
        key: 'today',
        header: 'Aujourd’hui',
        align: 'right',
        cell: (s) => <span className="whitespace-nowrap tabular-nums">{formatFcfa(s.turnover_today)}</span>,
    },
    {
        key: 'period',
        header: `Période : ${period}`,
        align: 'right',
        cell: (s) => <span className="font-semibold whitespace-nowrap tabular-nums">{formatFcfa(s.turnover)}</span>,
    },
    { key: 'tickets', header: 'Tickets de la période', align: 'right', cell: (s) => <span className="tabular-nums">{s.tickets}</span> },
    {
        key: 'cancelled',
        header: 'Tickets annulés',
        align: 'right',
        cell: (s) => (s.cancelled > 0 ? <Badge variant="warning">{s.cancelled}</Badge> : <span className="tabular-nums">0</span>),
    },
];

const movementColumns: Column<MovementRow>[] = [
    { key: 'date', header: 'Date', cell: (m) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(m.occurred_at)}</span> },
    { key: 'where', header: 'Emplacement', cell: (m) => <span className="whitespace-nowrap">{m.warehouse}</span> },
    { key: 'product', header: 'Produit', cell: (m) => m.product },
    { key: 'type', header: 'Type', cell: (m) => <Badge variant={typeVariant[m.type] ?? 'info'}>{m.type_label}</Badge> },
    {
        key: 'qty',
        header: 'Quantité',
        align: 'right',
        cell: (m) => (
            <span className="whitespace-nowrap tabular-nums">
                {m.quantity === null ? 'Masquée' : formatMovementQuantity({ ...m, quantity: m.quantity })}
            </span>
        ),
    },
    {
        key: 'balance',
        header: 'Solde après',
        align: 'right',
        cell: (m) => (
            <span className="whitespace-nowrap tabular-nums">
                {m.balance_after === null ? 'Masqué' : formatUnits(m.balance_after, m.unit_short, m.unit_plural)}
            </span>
        ),
    },
    { key: 'author', header: 'Par', cell: (m) => m.author ?? '—' },
];

export default function Overview({
    period,
    sites,
    selectedSite,
    stock,
    siteRows,
    movements,
    attention,
    production,
    sales,
    alerts,
    deliveryChanges,
    dairyRequests,
}: Props) {
    const [detail, setDetail] = useState<'sales' | 'production' | 'stock' | 'movements'>('sales');
    const site = sites.find((item) => item.id === selectedSite);
    const scope = selectedSite ? { site: selectedSite } : {};

    const stocksHref = route('stocks.index', selectedSite ? { site: selectedSite } : {});
    const cards = compact([dairyRequestsCard(dairyRequests ?? 0), belowMinimumCard(stock.below_count, stocksHref), lockedAccountsCard(attention)]);
    const visit = (patch: Record<string, string | null>) => {
        const next: Record<string, string | null> = { site: selectedSite, mode: period.mode, date: period.date, ...patch };
        router.get(
            route('overview'),
            { ...Object.fromEntries(Object.entries(next).filter(([, v]) => v)), ...(next.site ? {} : { all: '1' }) },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AppLayout title="Tableau de bord">
            <PageHeader icon={SCREEN_ICONS.overview} title="Tableau de bord" subtitle={site ? site.name : 'Tous les sites'} />
            <div className="mb-5 flex flex-wrap items-center gap-3">
                <select
                    aria-label="Site"
                    className="border-pd-line text-pd-ink h-11 w-full max-w-full rounded-xl border bg-white px-3 text-sm font-medium sm:w-auto"
                    value={selectedSite ?? ''}
                    onChange={(event) => visit({ site: event.target.value || null })}
                >
                    {sites.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.code} · {item.name}
                        </option>
                    ))}
                    <option value="">Tous les sites</option>
                </select>
                <SegmentedControl
                    label="Période"
                    options={[
                        { value: 'day', label: 'Jour' },
                        { value: 'month', label: 'Mois' },
                        { value: 'year', label: 'Année' },
                    ]}
                    value={period.mode}
                    onChange={(mode) => visit({ mode })}
                />
                <Input
                    type="date"
                    aria-label="Date"
                    value={period.date}
                    onChange={(e) => e.target.value && visit({ date: e.target.value })}
                    className="w-44"
                />
            </div>

            <div className="grid gap-3 min-[430px]:grid-cols-2 xl:grid-cols-4">
                <KpiCard
                    label="Chiffre d’affaires"
                    value={formatFcfa(sales.turnover)}
                    sub={`${sales.tickets} ${sales.tickets > 1 ? 'tickets' : 'ticket'} · ${period.label}`}
                />

                <KpiCard
                    label="Rendement boulangerie"
                    value={production.yield === null ? '—' : formatQuantity(production.yield)}
                    unit={production.yield === null ? undefined : 'EPS/sac'}
                    sub={
                        production.yield === null
                            ? 'Aucune pétrissée sur la période'
                            : `${formatUnits(production.bags, 'sac', 'sacs')} · seuil ${production.minimum}`
                    }
                />
                {alerts && (
                    <KpiCard
                        label="Alertes ouvertes"
                        value={alerts.open_count}
                        sub={
                            <Link href={route('alerts.index')} className="text-pd-accent hover:text-pd-accent-strong font-semibold">
                                Voir les alertes
                            </Link>
                        }
                    />
                )}
                {stock.value !== undefined && (
                    <KpiCard label="Valeur du stock matières" value={formatFcfa(stock.value)} sub="au coût de référence, à ce jour" />
                )}
            </div>
            <div className="mt-5">
                <ActionCards cards={cards} />
            </div>
            <div className="text-pd-accent-strong my-5 flex flex-wrap gap-3 text-sm font-semibold">
                <Link className="border-pd-line rounded-xl border bg-white px-4 py-3 hover:underline" href={route('shop.handovers.index')}>
                    Vérifier les remises
                </Link>
                {deliveryChanges !== null && deliveryChanges > 0 && (
                    <Link
                        className="border-pd-line rounded-xl border bg-white px-4 py-3 hover:underline"
                        href={route('stocks.deliveries.index', { status: 'change_requested' })}
                    >
                        Bons à modifier · {deliveryChanges} (réseau)
                    </Link>
                )}
            </div>
            <div className="overflow-x-auto">
                <SegmentedControl
                    label="Détail de l’activité"
                    className="max-sm:grid max-sm:grid-cols-2"
                    value={detail}
                    onChange={setDetail}
                    options={[
                        { value: 'sales', label: 'Ventes' },
                        { value: 'production', label: 'Production' },
                        { value: 'stock', label: 'Stocks' },
                        { value: 'movements', label: 'Mouvements' },
                    ]}
                />
            </div>
            <section hidden={detail !== 'sales'} className="mt-4">
                <div className="mb-3 flex flex-wrap items-baseline justify-between gap-3">
                    <h2 className="text-pd-ink text-base font-semibold">Ventes de la période</h2>
                    <Link
                        href={route('shop.sales.index', { ...scope, date: period.date })}
                        className="text-pd-accent hover:text-pd-accent-strong text-sm font-semibold"
                    >
                        Tickets du jour sélectionné
                    </Link>
                </div>
                <DataTable columns={salesColumns(period.label)} rows={sales.rows} rowKey={(r) => r.id} empty="Aucun site dans ce périmètre." />
            </section>

            <section hidden={detail !== 'production'} className="mt-4">
                <div className="mb-3 flex flex-wrap items-baseline justify-between gap-3">
                    <h2 className="text-pd-ink text-base font-semibold">Production</h2>
                    <Link href={route('production.index', scope)} className="text-pd-accent hover:text-pd-accent-strong text-sm font-semibold">
                        Voir les lots
                    </Link>
                </div>
                <DataTable columns={productionColumns} rows={production.rows} rowKey={(r) => r.key} empty="Aucun site dans ce périmètre." />
            </section>

            <section hidden={detail !== 'stock'} className="mt-4">
                <h2 className="text-pd-ink mb-3 text-base font-semibold">État des stocks</h2>
                <DataTable columns={siteColumns} rows={siteRows} rowKey={(s) => s.id} empty="Aucun site dans ce périmètre." />
            </section>

            <section hidden={detail !== 'movements'} className="mt-4">
                <h2 className="text-pd-ink mb-3 text-base font-semibold">Derniers mouvements de stock</h2>
                <DataTable columns={movementColumns} rows={movements} rowKey={(m) => m.id} empty="Aucun mouvement sur la période." />
            </section>

            <div className="mt-6">
                {alerts && (
                    <details>
                        <summary className="cursor-pointer font-semibold">Détail des alertes ouvertes ({alerts.open_count})</summary>
                        <Card className="mt-3">
                            {alerts.latest.length === 0 ? (
                                <p className="text-pd-muted text-sm">Aucune alerte ouverte.</p>
                            ) : (
                                <ul className="divide-pd-line grid divide-y">
                                    {alerts.latest.map((a) => (
                                        <li key={a.id} className="py-3 first:pt-0 last:pb-0">
                                            <Link href={route('alerts.index')} className="hover:text-pd-accent-strong block text-sm">
                                                <span className="mb-1 flex flex-wrap items-center gap-2">
                                                    <span className="font-semibold">{a.number}</span>
                                                    <Badge variant={a.severity === 'high' ? 'danger' : 'warning'}>{a.severity_label}</Badge>
                                                    <span className="text-pd-muted text-xs">{formatDateTime(a.created_at)}</span>
                                                </span>
                                                {a.type_label} — {a.subject_number} ({a.site})
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    </details>
                )}
            </div>
        </AppLayout>
    );
}

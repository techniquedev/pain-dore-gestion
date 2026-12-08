import { SCREEN_ICONS } from '@/components/app/navigation';
import { totalColumns } from '@/components/production/batch-parts';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { ActionCards } from '@/shared/action-cards';
import { belowMinimumCard, compact, lockedAccountsCard } from '@/shared/attention-cards';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { Card } from '@/shared/card';
import { type Column, DataTable } from '@/shared/data-table';
import { formatDateTime, formatFcfa, formatMovementQuantity, formatQuantity, formatUnits, greeting, type MovementQuantity } from '@/shared/format';
import { KpiCard } from '@/shared/kpi-card';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type Attention, type SharedData } from '@/types';
import { type AlertRow } from '@/types/delivery';
import { type ProductionTotal } from '@/types/production';
import { Link, router, usePage } from '@inertiajs/react';

type Mode = 'day' | 'month' | 'year';

interface SiteRow {
    id: string;
    code: string;
    name: string;
    has_stock: boolean;
    /** null : site sans magasin matières. */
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
        header: 'Valeur stock magasin',
        align: 'right',
        cell: (s) =>
            s.value === null ? (
                <span className="text-pd-muted whitespace-nowrap">Aucun stock</span>
            ) : (
                <span className="tabular-nums">{formatFcfa(s.value)}</span>
            ),
    },
    { key: 'orders', header: 'Bons en attente / écarts', align: 'right', cell: () => dash },
    { key: 'bdl', header: 'BDL en transit / avec écart', align: 'right', cell: () => dash },
    { key: 'out', header: 'Références en rupture', align: 'right', cell: () => dash },
    { key: 'losses', header: 'Pertes boutique', align: 'right', cell: () => dash },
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

function Upcoming({ title, when }: { title: string; when: string }) {
    return (
        <Card className="bg-pd-head" title={<span className="text-pd-muted">{title}</span>}>
            <p className="text-pd-muted text-sm font-medium">{when}</p>
        </Card>
    );
}

/** Tableau de bord Direction Générale (maquette §3) : stock, production et ventes réels, autres indicateurs annoncés par lot. */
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
}: Props) {
    const firstName = usePage<SharedData>().props.auth.user.name.split(' ')[0];
    const stocksHref = route('stocks.index', selectedSite ? { site: selectedSite } : {});
    const cards = compact([belowMinimumCard(stock.below_count, stocksHref), lockedAccountsCard(attention)]);
    const visit = (patch: Record<string, string | null>) => {
        const next: Record<string, string | null> = { site: selectedSite, mode: period.mode, date: period.date, ...patch };
        router.get(route('overview'), Object.fromEntries(Object.entries(next).filter(([, v]) => v)), { preserveState: true, replace: true });
    };

    return (
        <AppLayout title="Tableau de bord">
            <PageHeader
                icon={SCREEN_ICONS.overview}
                title={`${greeting()} ${firstName} !`}
                subtitle={`Tableau de bord — période : ${period.label}, vue consolidée des ${sites.length} sites ou par site`}
            />

            <ActionCards cards={cards} />

            <div className="mb-6 flex flex-wrap items-center gap-3">
                <SegmentedControl
                    label="Sites"
                    options={[
                        { value: 'all', label: `Vue consolidée (${sites.length} sites)` },
                        ...sites.map((s) => ({ value: s.id, label: s.code })),
                    ]}
                    value={selectedSite ?? 'all'}
                    onChange={(v) => visit({ site: v === 'all' ? null : v })}
                />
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

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <KpiCard
                    label={`Ventes boutiques, ${period.label}`}
                    value={formatFcfa(sales.turnover)}
                    sub={`${sales.tickets} ${sales.tickets > 1 ? 'tickets' : 'ticket'} · aujourd’hui ${formatFcfa(sales.turnover_today)}`}
                />
                <KpiCard label="Encaissements tournées (espèces / Mobile Money)" available={false} availableLabel="Disponible en S5" />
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
                {deliveryChanges !== null && (
                    <KpiCard
                        label="Modifications à valider"
                        value={deliveryChanges}
                        sub={
                            <Link
                                href={route('stocks.deliveries.index', { status: 'change_requested' })}
                                className="text-pd-accent hover:text-pd-accent-strong font-semibold"
                            >
                                Voir les bons concernés
                            </Link>
                        }
                    />
                )}
                <KpiCard label="Dépenses validées / en attente" available={false} availableLabel="Disponible en S6" />
                {stock.value !== undefined && (
                    <KpiCard label="Valeur du stock matières" value={formatFcfa(stock.value)} sub="au coût de référence, à ce jour" />
                )}
                <KpiCard
                    label="Matières sous le minimum"
                    value={stock.below_count}
                    sub={
                        stock.below.length === 0 ? (
                            'Aucune'
                        ) : (
                            <Link href={stocksHref} className="text-pd-accent hover:text-pd-accent-strong font-semibold">
                                Voir le magasin et les stocks
                            </Link>
                        )
                    }
                />
            </div>

            <section className="mt-8">
                <div className="mb-3 flex flex-wrap items-baseline justify-between gap-3">
                    <h2 className="text-pd-ink text-base font-semibold">Chiffre d’affaires des boutiques</h2>
                    <Link href={route('shop.sales.index')} className="text-pd-accent hover:text-pd-accent-strong text-sm font-semibold">
                        Voir les tickets
                    </Link>
                </div>
                <DataTable columns={salesColumns(period.label)} rows={sales.rows} rowKey={(r) => r.id} empty="Aucun site dans ce périmètre." />
            </section>

            <section className="mt-8">
                <div className="mb-3 flex flex-wrap items-baseline justify-between gap-3">
                    <h2 className="text-pd-ink text-base font-semibold">Production</h2>
                    <Link href={route('production.index')} className="text-pd-accent hover:text-pd-accent-strong text-sm font-semibold">
                        Voir les lots
                    </Link>
                </div>
                <DataTable columns={productionColumns} rows={production.rows} rowKey={(r) => r.key} empty="Aucun site dans ce périmètre." />
            </section>

            <section className="mt-8">
                <h2 className="text-pd-ink mb-3 text-base font-semibold">Magasins de site et boutiques</h2>
                <DataTable columns={siteColumns} rows={siteRows} rowKey={(s) => s.id} empty="Aucun site dans ce périmètre." />
            </section>

            <section className="mt-8">
                <h2 className="text-pd-ink mb-3 text-base font-semibold">Derniers mouvements de stock</h2>
                <DataTable columns={movementColumns} rows={movements} rowKey={(m) => m.id} empty="Aucun mouvement sur la période." />
            </section>

            <div className="mt-8 grid gap-4 lg:grid-cols-2">
                <Upcoming title="Tournées des livreurs" when="Disponible en S5" />
                {alerts && (
                    <Card title="Alertes ouvertes">
                        <p className="text-pd-muted -mt-2 mb-3 text-[13px]">Jamais visibles par les opérateurs concernés</p>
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
                )}
            </div>
        </AppLayout>
    );
}

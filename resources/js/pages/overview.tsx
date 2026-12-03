import { SCREEN_ICONS } from '@/components/app/navigation';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { ActionCards } from '@/shared/action-cards';
import { belowMinimumCard, compact, lockedAccountsCard } from '@/shared/attention-cards';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { Card } from '@/shared/card';
import { type Column, DataTable } from '@/shared/data-table';
import { formatDateTime, formatFcfa, formatMovementQuantity, formatUnits, greeting, type MovementQuantity } from '@/shared/format';
import { KpiCard } from '@/shared/kpi-card';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type Attention, type SharedData } from '@/types';
import { siteLabel } from '@/types/stock';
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

interface MovementRow extends MovementQuantity {
    id: string;
    occurred_at: string;
    site_code: string;
    warehouse: string;
    product: string;
    unit_short: string;
    unit_plural: string;
    type: string;
    type_label: string;
    quantity: string;
    balance_after: string;
    author: string | null;
}

interface Props {
    period: { mode: Mode; date: string; label: string };
    sites: { id: string; code: string; name: string }[];
    selectedSite: string | null;
    stock: { value: number; below_count: number; below: { name: string; location: string }[] };
    siteRows: SiteRow[];
    movements: MovementRow[];
    attention: Attention;
}

const dash = <span className="text-pd-muted">—</span>;
const typeVariant: Record<string, BadgeVariant> = { in: 'success', out: 'neutral', adjustment: 'warning' };

const siteColumns: Column<SiteRow>[] = [
    {
        key: 'site',
        header: 'Site',
        className: 'min-w-60',
        // Nom du site sur 2 lignes au plus ; le code ne se coupe pas.
        cell: (s) => (
            <span className="line-clamp-2 font-medium" title={`${siteLabel(s.code)} · ${s.name}`}>
                <span className="whitespace-nowrap">{siteLabel(s.code)}</span> · {s.name}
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

const movementColumns: Column<MovementRow>[] = [
    { key: 'date', header: 'Date', cell: (m) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(m.occurred_at)}</span> },
    { key: 'where', header: 'Emplacement', cell: (m) => <span className="whitespace-nowrap">{`${siteLabel(m.site_code)} · ${m.warehouse}`}</span> },
    { key: 'product', header: 'Matière', cell: (m) => m.product },
    { key: 'type', header: 'Type', cell: (m) => <Badge variant={typeVariant[m.type] ?? 'info'}>{m.type_label}</Badge> },
    {
        key: 'qty',
        header: 'Quantité',
        align: 'right',
        cell: (m) => <span className="whitespace-nowrap tabular-nums">{formatMovementQuantity(m)}</span>,
    },
    {
        key: 'balance',
        header: 'Solde après',
        align: 'right',
        cell: (m) => <span className="whitespace-nowrap tabular-nums">{formatUnits(m.balance_after, m.unit_short, m.unit_plural)}</span>,
    },
    { key: 'author', header: 'Par', cell: (m) => m.author ?? '—' },
];

function Upcoming({ title, subtitle, when }: { title: string; subtitle?: string; when: string }) {
    return (
        <Card className="bg-pd-head" title={<span className="text-pd-muted">{title}</span>}>
            {subtitle && <p className="text-pd-muted -mt-2 mb-2 text-[13px]">{subtitle}</p>}
            <p className="text-pd-muted text-sm font-medium">{when}</p>
        </Card>
    );
}

/** Tableau de bord Direction Générale (maquette §3) : stock réel, autres indicateurs annoncés par lot. */
export default function Overview({ period, sites, selectedSite, stock, siteRows, movements, attention }: Props) {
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
                        ...sites.map((s) => ({ value: s.id, label: siteLabel(s.code) })),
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
                <KpiCard label="Ventes boutiques" available={false} availableLabel="Disponible en S4" />
                <KpiCard label="Encaissements tournées (espèces / Mobile Money)" available={false} availableLabel="Disponible en S5" />
                <KpiCard label="Rendement boulangerie" available={false} availableLabel="Disponible en S3" />
                <KpiCard label="Alertes ouvertes" available={false} availableLabel="À venir" />
                <KpiCard label="Dépenses validées / en attente" available={false} availableLabel="Disponible en S6" />
                <KpiCard label="Valeur du stock matières" value={formatFcfa(stock.value)} sub="au coût de référence, à ce jour" />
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
                <Upcoming title="Production" subtitle="Boulangerie, pâtisserie, yaourts et crèmes glacées" when="Disponible en S3" />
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
                <Upcoming title="Alertes ouvertes" subtitle="Jamais visibles par les opérateurs concernés" when="À venir" />
            </div>
        </AppLayout>
    );
}

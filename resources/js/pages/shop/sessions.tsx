import { SCREEN_ICONS } from '@/components/app/navigation';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { formatDateTime, formatFcfa } from '@/shared/format';
import { PageHeader } from '@/shared/page-header';
import { type CashSession } from '@/types/sales';
import { Banknote } from 'lucide-react';

const amount = (value: number | null | undefined) => (
    <span className="whitespace-nowrap tabular-nums">{value === null || value === undefined ? '—' : formatFcfa(value)}</span>
);

function gap(value: number | null | undefined) {
    if (value === null || value === undefined) return '—';
    if (value === 0) return <Badge variant="success">Juste</Badge>;

    return <Badge variant="danger">{`${value > 0 ? '+' : ''}${formatFcfa(value)}`}</Badge>;
}

const session: Column<CashSession> = {
    key: 'number',
    header: 'Session',
    cell: (s) => (
        <span>
            <span className="font-medium whitespace-nowrap">{s.number}</span>
            <span className="text-pd-muted block text-xs">{s.site}</span>
        </span>
    ),
};
const dates: Column<CashSession>[] = [
    { key: 'opened', header: 'Ouverte le', cell: (s) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(s.opened_at)}</span> },
    {
        key: 'closed',
        header: 'Clôturée le',
        cell: (s) =>
            s.status === 'open' ? (
                <Badge variant="info">En cours</Badge>
            ) : (
                <span className="whitespace-nowrap tabular-nums">{formatDateTime(s.closed_at)}</span>
            ),
    },
];
const opening: Column<CashSession> = { key: 'opening', header: 'Fond', align: 'right', cell: (s) => amount(s.opening_amount) };
const counted: Column<CashSession> = { key: 'counted', header: 'Compté', align: 'right', cell: (s) => amount(s.counted_amount) };

const mine: Column<CashSession>[] = [session, ...dates, opening, counted];
const all: Column<CashSession>[] = [
    session,
    { key: 'cashier', header: 'Tenue par', cell: (s) => s.cashier ?? '—' },
    ...dates,
    {
        key: 'tickets',
        header: 'Tickets (annulés)',
        align: 'right',
        cell: (s) => (
            <span className="whitespace-nowrap tabular-nums">
                {s.sales_count === null || s.sales_count === undefined ? '—' : `${s.sales_count} (${s.cancelled_count})`}
            </span>
        ),
    },
    { key: 'mobile', header: 'Mobile Money', align: 'right', cell: (s) => amount(s.mobile_total) },
    { key: 'cash', header: 'Ventes en espèces', align: 'right', cell: (s) => amount(s.cash_total) },
    opening,
    { key: 'expected', header: 'Attendu', align: 'right', cell: (s) => amount(s.expected_amount) },
    counted,
    { key: 'gap', header: 'Écart', align: 'right', cell: (s) => gap(s.gap_amount) },
];

/** Boutique › Sessions de caisse : écarts pour la direction ; chaque vendeur ne voit que ses comptages. */
export default function Sessions({ sessions, can }: { sessions: CashSession[]; can: { view_gaps: boolean } }) {
    return (
        <AppLayout title="Sessions de caisse">
            <PageHeader
                icon={SCREEN_ICONS.cash_sessions}
                title="Sessions de caisse"
                subtitle={
                    can.view_gaps ? 'Attendu = fond de caisse + ventes en espèces. Écart = compté − attendu.' : 'Vos ouvertures et vos comptages'
                }
            />
            <DataTable
                columns={can.view_gaps ? all : mine}
                rows={sessions}
                rowKey={(s) => s.id}
                rowTone={(s) => (s.gap_amount ? 'danger' : null)}
                empty={<EmptyState icon={Banknote}>Aucune session de caisse.</EmptyState>}
            />
        </AppLayout>
    );
}

import { SCREEN_ICONS } from '@/components/app/navigation';
import { BlockedRegister } from '@/components/shop/blocked-register';
import { CloseDialog } from '@/components/shop/close-dialog';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { formatDateTime, formatFcfa } from '@/shared/format';
import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Option } from '@/types';
import { type BlockedNotice, type CashSession } from '@/types/sales';
import { Banknote, Printer } from 'lucide-react';
import { useState } from 'react';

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
            ) : s.status === 'blocked' ? (
                <Badge variant="danger">Bloquée</Badge>
            ) : (
                <span className="whitespace-nowrap tabular-nums">{formatDateTime(s.closed_at)}</span>
            ),
    },
];
const opening: Column<CashSession> = { key: 'opening', header: 'Fond', align: 'right', cell: (s) => amount(s.opening_amount) };
const counted: Column<CashSession> = {
    key: 'counted',
    header: 'Compté',
    align: 'right',
    cell: (s) => (
        <span>
            {amount(s.counted_amount)}
            {s.status === 'closed' && s.entered_amount != null && (
                <span className="text-pd-muted block text-xs whitespace-nowrap tabular-nums">
                    Saisi à la clôture : {formatFcfa(s.entered_amount)}
                </span>
            )}
        </span>
    ),
};

const cashier: Column<CashSession> = {
    key: 'cashier',
    header: 'Tenue par',
    cell: (s) => (
        <span>
            {s.cashier ?? '—'}
            {s.close_reason && (
                <span className="text-pd-muted block text-xs">
                    Clôturée par {s.closed_by ?? '—'} : « {s.close_reason} »
                </span>
            )}
        </span>
    ),
};
const direction: Column<CashSession>[] = [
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

interface Props {
    sessions: CashSession[];
    /** Comptages de l'utilisateur qui ont bloqué une caisse, à expliquer. */
    to_explain: BlockedNotice[];
    reasons: Option[];
    denominations: number[];
    can: { view_gaps: boolean; close: boolean };
}

/** Boutique › Sessions de caisse : écarts pour la direction, caisses oubliées pour le gérant, comptages pour chaque vendeur. */
export default function Sessions({ sessions, to_explain, reasons, denominations, can }: Props) {
    const [closing, setClosing] = useState<CashSession | null>(null);
    const actions: Column<CashSession> = {
        key: 'actions',
        header: <span className="sr-only">Actions</span>,
        align: 'right',
        cell: (s) =>
            s.can_close ? (
                <OnlineOnly>
                    <Button size="sm" variant="outline" onClick={() => setClosing(s)}>
                        Clôturer
                    </Button>
                </OnlineOnly>
            ) : (
                s.can_print && (
                    <Button asChild size="sm" variant="outline">
                        <a href={route('shop.sessions.report', s.id)} target="_blank" rel="noreferrer">
                            <Printer className="size-4" /> Rapport
                        </a>
                    </Button>
                )
            ),
    };

    return (
        <AppLayout title="Sessions de caisse">
            <PageHeader
                icon={SCREEN_ICONS.cash_sessions}
                title="Sessions de caisse"
                subtitle={
                    can.view_gaps
                        ? 'Attendu = fond de caisse + ventes en espèces. Écart = compté − attendu.'
                        : can.close
                          ? 'Caisses de votre site. Clôturez celle d’un vendeur qui l’a oubliée.'
                          : 'Vos ouvertures et vos comptages'
                }
            />
            {to_explain.map((b) => (
                <BlockedRegister key={b.id} block={b} reasons={reasons} />
            ))}
            <DataTable
                columns={[session, cashier, ...dates, ...(can.view_gaps ? direction : [opening, counted]), actions]}
                rows={sessions}
                rowKey={(s) => s.id}
                rowTone={(s) => (s.gap_amount ? 'danger' : null)}
                empty={<EmptyState icon={Banknote}>Aucune session de caisse.</EmptyState>}
            />
            {closing && <CloseDialog denominations={denominations} session={closing} onClose={() => setClosing(null)} />}
        </AppLayout>
    );
}

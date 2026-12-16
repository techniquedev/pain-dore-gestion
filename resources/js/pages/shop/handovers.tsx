import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { Card } from '@/shared/card';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { Field } from '@/shared/form';
import { formatDateTime, formatFcfa } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type CashHandover, type CashRemittance, type HandoverSession, type RemittanceToDeclare } from '@/types/sales';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler, type ReactNode, useState } from 'react';

interface Props {
    /** Caisses que l'utilisateur a comptées et dont la recette reste à remettre. */
    sessions: HandoverSession[];
    /** Gérant : remises reçues, à verser à la Direction, par site. */
    to_remit: RemittanceToDeclare[];
    handovers: CashHandover[];
    remittances: CashRemittance[];
    can: { view_gaps: boolean };
}

/** Ce que la personne confirme : une remise ou un versement. */
interface Confirming {
    number: string;
    url: string;
    description: string;
    /** Montant annoncé si le compte a accès à ce montant. */
    announced?: number;
}

const amount = (value: number | null | undefined) => (
    <span className="whitespace-nowrap tabular-nums">{value === null || value === undefined ? '—' : formatFcfa(value)}</span>
);

const gap = (value: number | null | undefined) =>
    value === null || value === undefined ? (
        '—'
    ) : value === 0 ? (
        <Badge variant="success">Juste</Badge>
    ) : (
        <Badge variant="danger">{`${value > 0 ? '+' : ''}${formatFcfa(value)}`}</Badge>
    );

const who = (name: string | null, date: string | null) => (
    <span>
        {name ?? '—'}
        <span className="text-pd-muted block text-xs tabular-nums">{formatDateTime(date)}</span>
    </span>
);

/** Affiche les colonnes financières auxquelles le compte a accès. */
function money<T>(show: boolean, columns: Column<T>[]): Column<T>[] {
    return show ? columns : [];
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="mb-8" aria-label={title}>
            <h2 className="text-pd-ink mb-3 text-base font-semibold">{title}</h2>
            {children}
        </section>
    );
}

/**
 * Boutique › Remise des recettes : qui a compté remet l'argent ; le gérant du site et la Direction
 * confirment chacun ce qu'ils reçoivent, dans n'importe quel ordre. Le gérant verse ensuite à la
 * Direction ce qu'elle n'a pas déjà reçu.
 */
export default function Handovers({ sessions, to_remit, handovers, remittances, can }: Props) {
    const [confirming, setConfirming] = useState<Confirming | null>(null);

    const pending = handovers.filter((handover) => handover.can_confirm);
    const history = handovers.filter((handover) => !handover.can_confirm);

    function confirmHandover(handover: CashHandover) {
        setConfirming({
            number: `la remise ${handover.number}`,
            url: route('shop.handovers.confirm', handover.id),
            description: `Comptez l’argent remis par ${handover.declared_by ?? 'le vendeur'}, puis saisissez ce que vous avez reçu.`,
            announced: handover.declared_amount,
        });
    }

    const handoverColumns: Column<CashHandover>[] = [
        {
            key: 'number',
            header: 'Remise',
            cell: (h) => (
                <span>
                    <span className="font-medium whitespace-nowrap">{h.number}</span>
                    <span className="text-pd-muted block text-xs">
                        Caisse {h.session_number} · {h.site}
                    </span>
                </span>
            ),
        },
        { key: 'declared', header: 'Remise par', cell: (h) => who(h.declared_by, h.declared_at) },
        ...money<CashHandover>(can.view_gaps, [{ key: 'kept', header: 'Fond laissé', align: 'right', cell: (h) => amount(h.kept_amount) }]),
        ...money<CashHandover>(
            handovers.some((h) => h.declared_amount !== undefined),
            [{ key: 'amount', header: 'Montant transmis', align: 'right', cell: (h) => amount(h.declared_amount) }],
        ),
        {
            key: 'received',
            header: 'Reçue par le gérant',
            cell: (h) => confirmation(h, h.received_by, h.received_at),
        },
        ...money<CashHandover>(can.view_gaps, [
            { key: 'received_amount', header: 'Montant reçu', align: 'right', cell: (h) => amount(h.received_amount) },
            { key: 'gap', header: 'Écart caissière / gérant', align: 'right', cell: (h) => gap(h.gap_amount) },
        ]),
        {
            key: 'direction',
            header: 'Reçue par la Direction',
            cell: (h) => confirmation(h, h.direction_by, h.direction_at),
        },
        ...money<CashHandover>(can.view_gaps, [
            { key: 'direction_amount', header: 'Montant reçu', align: 'right', cell: (h) => amount(h.direction_amount) },
            { key: 'direction_gap', header: 'Écart', align: 'right', cell: (h) => gap(h.direction_gap) },
        ]),
        { key: 'remittance', header: 'Versement à la Direction', cell: (h) => <RemittanceStage handover={h} /> },
    ];

    const remittanceColumns: Column<CashRemittance>[] = [
        {
            key: 'number',
            header: 'Versement',
            cell: (r) => (
                <span>
                    <span className="font-medium whitespace-nowrap">{r.number}</span>
                    <span className="text-pd-muted block text-xs">{r.site}</span>
                </span>
            ),
        },
        { key: 'handovers', header: 'Remises', className: 'min-w-40', cell: (r) => <span className="text-sm">{r.handovers.join(', ')}</span> },
        { key: 'declared', header: 'Versé par', cell: (r) => who(r.declared_by, r.declared_at) },
        ...money<CashRemittance>(can.view_gaps, [{ key: 'amount', header: 'Montant versé', align: 'right', cell: (r) => amount(r.declared_amount) }]),
        {
            key: 'received',
            header: 'Reçu par',
            cell: (r) => (r.status === 'pending' ? <Badge variant="warning">À confirmer</Badge> : who(r.received_by, r.received_at)),
        },
        ...money<CashRemittance>(can.view_gaps, [
            { key: 'received_amount', header: 'Montant reçu', align: 'right', cell: (r) => amount(r.received_amount) },
            { key: 'gap', header: 'Écart', align: 'right', cell: (r) => gap(r.gap_amount) },
        ]),
        {
            key: 'actions',
            header: <span className="sr-only">Actions</span>,
            align: 'right',
            cell: (r) =>
                r.can_confirm && (
                    <OnlineOnly>
                        <Button
                            size="sm"
                            onClick={() =>
                                setConfirming({
                                    number: `le versement ${r.number}`,
                                    url: route('shop.remittances.confirm', r.id),
                                    description: `Comptez l’argent versé par ${r.declared_by ?? 'le gérant'}, puis saisissez ce que vous avez reçu.`,
                                    announced: r.declared_amount,
                                })
                            }
                        >
                            Confirmer
                        </Button>
                    </OnlineOnly>
                ),
        },
    ];

    return (
        <AppLayout title="Remise des recettes">
            <PageHeader icon={SCREEN_ICONS.handovers} title="Remise des recettes" />
            {pending.length > 0 && (
                <Section title="Remises à confirmer">
                    <ul className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                        {pending.map((handover) => (
                            <li key={handover.id}>
                                <Card title={handover.number}>
                                    <div className="grid gap-4">
                                        <p className="text-pd-muted text-sm">
                                            {handover.site} · Caisse {handover.session_number}
                                        </p>
                                        <dl className="grid gap-2 text-sm">
                                            <div className="flex justify-between gap-3">
                                                <dt className="text-pd-muted">Transmise par</dt>
                                                <dd className="text-right">{who(handover.declared_by, handover.declared_at)}</dd>
                                            </div>
                                            {handover.declared_amount !== undefined && (
                                                <div className="border-pd-line flex flex-wrap items-baseline justify-between gap-x-3 border-t pt-2">
                                                    <dt>Montant transmis</dt>
                                                    <dd className="text-pd-accent-strong text-xl font-bold">{amount(handover.declared_amount)}</dd>
                                                </div>
                                            )}
                                            {handover.gap_amount != null && (
                                                <div className="flex justify-between gap-3">
                                                    <dt>Écart caissière / gérant</dt>
                                                    <dd>{gap(handover.gap_amount)}</dd>
                                                </div>
                                            )}
                                        </dl>
                                        <OnlineOnly>
                                            <Button className="w-full sm:w-auto sm:justify-self-start" onClick={() => confirmHandover(handover)}>
                                                Confirmer la réception
                                            </Button>
                                        </OnlineOnly>
                                    </div>
                                </Card>
                            </li>
                        ))}
                    </ul>
                </Section>
            )}
            {sessions.length > 0 && (
                <section className="mb-8 grid gap-4 lg:grid-cols-2" aria-label="Recettes à remettre">
                    {sessions.map((s) => (
                        <DeclareCard key={s.id} session={s} />
                    ))}
                </section>
            )}
            {to_remit.length > 0 && (
                <section className="mb-8 grid gap-4 lg:grid-cols-2" aria-label="Remettre à la Direction">
                    {to_remit.map((r) => (
                        <RemitCard key={r.site_id} group={r} />
                    ))}
                </section>
            )}
            {remittances.length > 0 && (
                <Section title="Versements à la Direction">
                    <DataTable
                        columns={remittanceColumns}
                        rows={remittances}
                        rowKey={(r) => r.id}
                        rowTone={(r) => (r.gap_amount ? 'danger' : r.status === 'pending' ? 'warning' : null)}
                    />
                </Section>
            )}
            <Section title="Historique des remises">
                <DataTable
                    columns={handoverColumns}
                    rows={history}
                    rowKey={(h) => h.id}
                    rowTone={(h) => (h.gap_amount || h.direction_gap ? 'danger' : h.status === 'pending' ? 'warning' : null)}
                    empty={<EmptyState icon={SCREEN_ICONS.handovers}>Aucune remise.</EmptyState>}
                />
            </Section>
            {confirming && <ConfirmDialog confirming={confirming} onClose={() => setConfirming(null)} />}
        </AppLayout>
    );
}

/** Une confirmation (gérant ou Direction) : qui et quand ; « À confirmer » tant que personne n'a confirmé. */
function confirmation(h: CashHandover, name: string | null, date: string | null) {
    if (name !== null) return who(name, date);

    return h.status === 'pending' ? <Badge variant="warning">À confirmer</Badge> : '—';
}

/** Versement d'une remise reçue par le gérant : qui a versé à la Direction, qui a reçu, quand. */
function RemittanceStage({ handover }: { handover: CashHandover }) {
    const r = handover.remittance;
    if (r === null) return '—';
    if (r.status === 'to_remit') return <Badge variant="warning">Chez le gérant</Badge>;

    return (
        <span className="text-sm">
            <span className="font-medium whitespace-nowrap">{r.number}</span>
            <span className="text-pd-muted block text-xs">
                Versé par {r.declared_by ?? '—'}, {formatDateTime(r.declared_at)}
            </span>
            {r.status === 'pending' ? (
                <Badge variant="warning">À confirmer par la Direction</Badge>
            ) : (
                <span className="text-pd-muted block text-xs">
                    Reçu par {r.received_by ?? '—'}, {formatDateTime(r.received_at)}
                </span>
            )}
        </span>
    );
}

function RemitCard({ group }: { group: RemittanceToDeclare }) {
    const { post, processing, errors } = useForm({});
    const formErrors = errors as Partial<Record<'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('shop.remittances.store', group.site_id), { preserveScroll: true });
    };

    return (
        <Card title={`Remettre à la Direction : ${group.site}`}>
            <form onSubmit={submit}>
                <OnlineFieldset>
                    <ul className="text-pd-muted grid gap-1 text-sm">
                        {group.handovers.map((h) => (
                            <li key={h.number}>
                                <span className="text-pd-ink font-medium">{h.number}</span> · caisse {h.session_number}, remise par{' '}
                                {h.declared_by ?? '—'}, reçue le {formatDateTime(h.received_at)}
                            </li>
                        ))}
                    </ul>
                    <p className="flex items-baseline justify-between text-sm font-medium">
                        Montant à remettre <span className="text-xl font-bold tabular-nums">{formatFcfa(group.remit_amount)}</span>
                    </p>
                    <FormError>{formErrors.action}</FormError>
                    <Button type="submit" disabled={processing} className="justify-self-start">
                        Remettre à la Direction
                    </Button>
                </OnlineFieldset>
            </form>
        </Card>
    );
}

function DeclareCard({ session }: { session: HandoverSession }) {
    const { data, setData, post, processing, errors } = useForm({ kept_amount: String(Math.min(session.opening_amount, session.counted_amount)) });
    const formErrors = errors as Partial<Record<'kept_amount' | 'action', string>>;
    const handed = session.counted_amount - (Number(data.kept_amount) || 0);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('shop.handovers.store', session.id), { preserveScroll: true });
    };

    return (
        <Card title={`À remettre : caisse ${session.number}`}>
            <form onSubmit={submit}>
                <OnlineFieldset>
                    <p className="text-pd-muted text-sm">
                        {session.site}, clôturée le {formatDateTime(session.closed_at)}. Compté : {formatFcfa(session.counted_amount)}.
                    </p>
                    <Field
                        id={`kept-${session.id}`}
                        label="Fond laissé dans le tiroir (FCFA)"
                        hint="Pour la prochaine ouverture. Mettre 0 si vous remettez tout."
                        error={formErrors.kept_amount}
                    >
                        <Input
                            id={`kept-${session.id}`}
                            type="number"
                            inputMode="numeric"
                            min={0}
                            max={session.counted_amount}
                            step={1}
                            required
                            value={data.kept_amount}
                            onChange={(e) => setData('kept_amount', e.target.value)}
                        />
                    </Field>
                    <p className="flex items-baseline justify-between text-sm font-medium" aria-live="polite">
                        Montant à remettre <span className="text-xl font-bold tabular-nums">{formatFcfa(Math.trunc(Math.max(handed, 0)))}</span>
                    </p>
                    <FormError>{formErrors.action}</FormError>
                    <Button type="submit" disabled={processing || handed < 0} className="justify-self-start">
                        Remettre la recette
                    </Button>
                </OnlineFieldset>
            </form>
        </Card>
    );
}

function ConfirmDialog({ confirming, onClose }: { confirming: Confirming; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({ received_amount: '' });
    const formErrors = errors as Partial<Record<'received_amount' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(confirming.url, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Confirmer {confirming.number}</DialogTitle>
                        <DialogDescription>{confirming.description} La confirmation est définitive.</DialogDescription>
                    </DialogHeader>
                    {confirming.announced !== undefined && (
                        <p className="flex items-baseline justify-between text-sm font-medium">
                            Montant annoncé <span className="text-xl font-bold tabular-nums">{formatFcfa(confirming.announced)}</span>
                        </p>
                    )}
                    <OnlineFieldset>
                        <Field id="received-amount" label="Montant reçu (FCFA)" error={formErrors.received_amount ?? formErrors.action}>
                            <Input
                                id="received-amount"
                                type="number"
                                inputMode="numeric"
                                min={0}
                                step={1}
                                required
                                value={data.received_amount}
                                onChange={(e) => setData('received_amount', e.target.value)}
                            />
                        </Field>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                Confirmer le montant reçu
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

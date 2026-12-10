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

/** Ce que la personne confirme : une remise (étape 1) ou un versement (étape 2). */
interface Confirming {
    number: string;
    url: string;
    description: string;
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

/** Colonnes de montants : la Direction seulement (le serveur ne les envoie pas aux autres). */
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
 * Boutique › Remise des recettes, en deux étapes : qui a compté remet au gérant du site, qui verse
 * à la Direction. Chacun confirme ce qu'il reçoit sans voir le montant annoncé.
 */
export default function Handovers({ sessions, to_remit, handovers, remittances, can }: Props) {
    const [confirming, setConfirming] = useState<Confirming | null>(null);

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
        ...money<CashHandover>(can.view_gaps, [
            { key: 'kept', header: 'Fond laissé', align: 'right', cell: (h) => amount(h.kept_amount) },
            { key: 'amount', header: 'Montant remis', align: 'right', cell: (h) => amount(h.declared_amount) },
        ]),
        {
            key: 'received',
            header: 'Reçue par',
            cell: (h) => (h.status === 'pending' ? <Badge variant="warning">À confirmer</Badge> : who(h.received_by, h.received_at)),
        },
        ...money<CashHandover>(can.view_gaps, [
            { key: 'received_amount', header: 'Montant reçu', align: 'right', cell: (h) => amount(h.received_amount) },
            { key: 'gap', header: 'Écart', align: 'right', cell: (h) => gap(h.gap_amount) },
        ]),
        { key: 'remittance', header: 'Versement à la Direction', cell: (h) => <RemittanceStage handover={h} /> },
        {
            key: 'actions',
            header: <span className="sr-only">Actions</span>,
            align: 'right',
            cell: (h) =>
                h.can_confirm && (
                    <OnlineOnly>
                        <Button
                            size="sm"
                            onClick={() =>
                                setConfirming({
                                    number: `la remise ${h.number}`,
                                    url: route('shop.handovers.confirm', h.id),
                                    description: `Comptez l’argent remis par ${h.declared_by ?? 'le vendeur'}, puis saisissez ce que vous avez reçu.`,
                                })
                            }
                        >
                            Confirmer
                        </Button>
                    </OnlineOnly>
                ),
        },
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
            <PageHeader
                icon={SCREEN_ICONS.handovers}
                title="Remise des recettes"
                subtitle="Après la clôture, les espèces vont au gérant du site, qui les verse à la Direction. Chacun confirme ce qu’il reçoit"
            />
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
            <Section title="Remises des vendeurs">
                <DataTable
                    columns={handoverColumns}
                    rows={handovers}
                    rowKey={(h) => h.id}
                    rowTone={(h) => (h.gap_amount ? 'danger' : h.status === 'pending' ? 'warning' : null)}
                    empty={<EmptyState icon={SCREEN_ICONS.handovers}>Aucune remise.</EmptyState>}
                />
            </Section>
            {confirming && <ConfirmDialog confirming={confirming} onClose={() => setConfirming(null)} />}
        </AppLayout>
    );
}

/** Étape 2 d'une remise : qui a versé à la Direction, qui a reçu, quand. */
function RemittanceStage({ handover }: { handover: CashHandover }) {
    const r = handover.remittance;
    if (r === null) return '—';
    if (r.status === 'direct') return <span className="text-pd-muted text-sm">Reçue par la Direction</span>;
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

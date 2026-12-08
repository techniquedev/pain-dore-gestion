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
import { type CashHandover, type HandoverSession } from '@/types/sales';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

interface Props {
    /** Caisses que l'utilisateur a comptées et dont la recette reste à remettre. */
    sessions: HandoverSession[];
    handovers: CashHandover[];
    can: { view_gaps: boolean };
}

const amount = (value: number | null | undefined) => (
    <span className="whitespace-nowrap tabular-nums">{value === null || value === undefined ? '—' : formatFcfa(value)}</span>
);

/** Boutique › Remise des recettes : qui a compté remet, le gérant ou la direction compte ce qu'il reçoit. */
export default function Handovers({ sessions, handovers, can }: Props) {
    const [confirming, setConfirming] = useState<CashHandover | null>(null);

    const columns: Column<CashHandover>[] = [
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
        {
            key: 'declared',
            header: 'Remise par',
            cell: (h) => (
                <span>
                    {h.declared_by ?? '—'}
                    <span className="text-pd-muted block text-xs tabular-nums">{formatDateTime(h.declared_at)}</span>
                </span>
            ),
        },
        ...(can.view_gaps
            ? [
                  {
                      key: 'kept',
                      header: 'Fond laissé',
                      align: 'right',
                      cell: (h: CashHandover) => amount(h.kept_amount),
                  } satisfies Column<CashHandover>,
              ]
            : []),
        { key: 'amount', header: 'Montant remis', align: 'right', cell: (h) => amount(h.declared_amount) },
        {
            key: 'received',
            header: 'Reçue par',
            cell: (h) =>
                h.status === 'pending' ? (
                    <Badge variant="warning">À confirmer</Badge>
                ) : (
                    <span>
                        {h.received_by ?? '—'}
                        <span className="text-pd-muted block text-xs tabular-nums">{formatDateTime(h.received_at)}</span>
                    </span>
                ),
        },
        { key: 'received_amount', header: 'Montant reçu', align: 'right', cell: (h) => amount(h.received_amount) },
        ...(can.view_gaps
            ? [
                  {
                      key: 'gap',
                      header: 'Écart',
                      align: 'right',
                      cell: (h: CashHandover) =>
                          h.gap_amount === null || h.gap_amount === undefined ? (
                              '—'
                          ) : h.gap_amount === 0 ? (
                              <Badge variant="success">Juste</Badge>
                          ) : (
                              <Badge variant="danger">{`${h.gap_amount > 0 ? '+' : ''}${formatFcfa(h.gap_amount)}`}</Badge>
                          ),
                  } satisfies Column<CashHandover>,
              ]
            : []),
        {
            key: 'actions',
            header: <span className="sr-only">Actions</span>,
            align: 'right',
            cell: (h) =>
                h.can_confirm && (
                    <OnlineOnly>
                        <Button size="sm" onClick={() => setConfirming(h)}>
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
                subtitle="Après la clôture, les espèces vont au gérant ou à la Direction, qui confirme ce qu’il reçoit"
            />
            {sessions.length > 0 && (
                <section className="mb-8 grid gap-4 lg:grid-cols-2" aria-label="Recettes à remettre">
                    {sessions.map((s) => (
                        <DeclareCard key={s.id} session={s} />
                    ))}
                </section>
            )}
            <DataTable
                columns={columns}
                rows={handovers}
                rowKey={(h) => h.id}
                rowTone={(h) => (h.gap_amount ? 'danger' : h.status === 'pending' ? 'warning' : null)}
                empty={<EmptyState icon={SCREEN_ICONS.handovers}>Aucune remise.</EmptyState>}
            />
            {confirming && <ConfirmDialog handover={confirming} onClose={() => setConfirming(null)} />}
        </AppLayout>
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

function ConfirmDialog({ handover, onClose }: { handover: CashHandover; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({ received_amount: '' });
    const formErrors = errors as Partial<Record<'received_amount' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('shop.handovers.confirm', handover.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Confirmer la remise {handover.number}</DialogTitle>
                        <DialogDescription>
                            Comptez l’argent remis par {handover.declared_by ?? 'le vendeur'}, puis saisissez ce que vous avez reçu. La confirmation
                            est définitive.
                        </DialogDescription>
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

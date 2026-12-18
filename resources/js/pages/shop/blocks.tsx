import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { TEXTAREA } from '@/components/shop/blocked-register';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { Field } from '@/shared/form';
import { formatDateTime, formatFcfa } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type CashBlock } from '@/types/sales';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler, type ReactNode, useState } from 'react';

const signed = (value: number) => (value === 0 ? 'Juste' : `${value > 0 ? '+' : ''}${formatFcfa(value)}`);

/** Boutique › Caisses bloquées : le contrôleur débloque celles de son site ; la Direction lit tout, sans débloquer. */
export default function Blocks({ blocks, can }: { blocks: CashBlock[]; can: { release: boolean } }) {
    const [releasing, setReleasing] = useState<CashBlock | null>(null);
    const open = blocks.filter((b) => b.report === null);
    const history = blocks.filter((b) => b.report !== null);

    return (
        <AppLayout title="Caisses bloquées">
            <PageHeader
                icon={SCREEN_ICONS.cash_blocks}
                title="Caisses bloquées"
                subtitle={
                    can.release
                        ? 'Caisses de votre site dont le comptage ne correspond pas à l’attendu'
                        : 'Tous les sites. Seul le contrôleur du site débloque une caisse.'
                }
            />
            <Section title="À débloquer">
                {open.length === 0 ? (
                    <Card>
                        <EmptyState icon={SCREEN_ICONS.cash_blocks}>Aucune caisse bloquée.</EmptyState>
                    </Card>
                ) : (
                    open.map((b) => (
                        <BlockCard
                            key={b.id}
                            block={b}
                            action={
                                b.can_release && (
                                    <OnlineOnly>
                                        <Button onClick={() => setReleasing(b)}>Débloquer</Button>
                                    </OnlineOnly>
                                )
                            }
                        />
                    ))
                )}
            </Section>
            {history.length > 0 && (
                <Section title="Historique">
                    {history.map((b) => (
                        <BlockCard key={b.id} block={b} />
                    ))}
                </Section>
            )}
            {releasing && <ReleaseDialog block={releasing} onClose={() => setReleasing(null)} />}
        </AppLayout>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="mb-8" aria-label={title}>
            <h2 className="text-pd-ink mb-3 text-base font-semibold">{title}</h2>
            <div className="grid items-start gap-4 xl:grid-cols-2">{children}</div>
        </section>
    );
}

function Amount({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex flex-wrap items-baseline justify-between gap-x-3">
            <dt className="text-pd-muted">{label}</dt>
            <dd className="font-semibold tabular-nums">{children}</dd>
        </div>
    );
}

function BlockCard({ block, action }: { block: CashBlock; action?: ReactNode }) {
    return (
        <Card
            title={
                <>
                    {block.number}
                    <span className="text-pd-muted block text-xs font-normal">{block.site}</span>
                </>
            }
            actions={<Badge variant={block.report ? 'success' : 'danger'}>{block.report ? 'Débloquée' : 'Bloquée'}</Badge>}
        >
            <div className="grid gap-4 text-sm">
                <p>
                    Tenue par {block.cashier ?? '—'}, bloquée le {formatDateTime(block.blocked_at)}
                    {block.close_reason && (
                        <span className="text-pd-muted block text-xs">
                            Caisse oubliée, comptée par {block.counted_by ?? '—'} : « {block.close_reason} »
                        </span>
                    )}
                </p>
                <dl className="border-pd-line bg-pd-cream grid gap-2 rounded-xl border p-4">
                    <Amount label="Attendu">{formatFcfa(block.expected_amount)}</Amount>
                    <Amount label="Montant saisi à la clôture">{formatFcfa(block.counted_amount)}</Amount>
                    <Amount label="Écart">
                        <Badge variant="danger">{signed(block.gap_amount)}</Badge>
                    </Amount>
                    <div className="text-pd-muted text-xs tabular-nums">
                        Détail saisi :{' '}
                        {block.counted.length === 0
                            ? 'aucune espèce'
                            : block.counted.map((c) => `${formatFcfa(c.denomination)} × ${c.count}`).join(' · ')}
                    </div>
                    {block.report && (
                        <div className="border-pd-line grid gap-2 border-t pt-2">
                            <Amount label="Montant final du contrôleur">{formatFcfa(block.report.final_amount)}</Amount>
                            <Amount label="Écart final">
                                <Badge variant={block.report.gap_amount === 0 ? 'success' : 'danger'}>{signed(block.report.gap_amount)}</Badge>
                            </Amount>
                        </div>
                    )}
                </dl>
                <div>
                    <h3 className="font-semibold">Explication{block.explanation && ` : ${block.explanation.kind}`}</h3>
                    {block.explanation ? (
                        <>
                            <p className="whitespace-pre-line">{block.explanation.text}</p>
                            <p className="text-pd-muted text-xs">
                                {block.counted_by ?? '—'}, {formatDateTime(block.explanation.at)}
                            </p>
                        </>
                    ) : (
                        <p className="text-pd-warning">
                            {block.report ? 'Aucune.' : `En attente de ${block.counted_by ?? 'la personne qui a compté'}.`}
                        </p>
                    )}
                </div>
                {block.report && (
                    <div>
                        <h3 className="font-semibold">Rapport du contrôleur</h3>
                        <p className="whitespace-pre-line">Ce qui s’est passé : {block.report.cause}</p>
                        <p className="whitespace-pre-line">Comment c’est résolu : {block.report.resolution}</p>
                        <p className="text-pd-muted text-xs">
                            {block.report.by ?? '—'}, {formatDateTime(block.report.at)}
                        </p>
                    </div>
                )}
                {action}
            </div>
        </Card>
    );
}

function ReleaseDialog({ block, onClose }: { block: CashBlock; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({ cause: '', resolution: '', final_amount: '' });
    const formErrors = errors as Partial<Record<'cause' | 'resolution' | 'final_amount' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('shop.blocks.release', block.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92dvh] overflow-y-auto">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Débloquer la caisse {block.number}</DialogTitle>
                        <DialogDescription>
                            Recomptez d’abord le tiroir avec la personne qui a tenu la caisse. Attendu : {formatFcfa(block.expected_amount)}, saisi :{' '}
                            {formatFcfa(block.counted_amount)}. Votre rapport ne se modifie plus ensuite.
                        </DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <FormError>{formErrors.action}</FormError>
                        <Field id="release-cause" label="Ce qui s’est passé" error={formErrors.cause}>
                            <textarea
                                id="release-cause"
                                rows={3}
                                maxLength={2000}
                                required
                                value={data.cause}
                                onChange={(e) => setData('cause', e.target.value)}
                                className={TEXTAREA}
                            />
                        </Field>
                        <Field id="release-resolution" label="Comment c’est résolu" error={formErrors.resolution}>
                            <textarea
                                id="release-resolution"
                                rows={3}
                                maxLength={2000}
                                required
                                value={data.resolution}
                                onChange={(e) => setData('resolution', e.target.value)}
                                className={TEXTAREA}
                            />
                        </Field>
                        <Field
                            id="release-final"
                            label="Montant final constaté (FCFA)"
                            hint="Toutes les espèces du tiroir, fond compris. La recette à remettre est calculée sur ce montant."
                            error={formErrors.final_amount}
                        >
                            <Input
                                id="release-final"
                                type="number"
                                inputMode="numeric"
                                min={0}
                                step={1}
                                required
                                value={data.final_amount}
                                onChange={(e) => setData('final_amount', e.target.value)}
                            />
                        </Field>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                Débloquer la caisse
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

import { SCREEN_ICONS } from '@/components/app/navigation';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { FilterTabs } from '@/shared/filter-tabs';
import { Field } from '@/shared/form';
import { formatDateTime } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type SharedData } from '@/types';
import { type AlertRow } from '@/types/delivery';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { BellRing } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type Filter = 'open' | 'closed' | 'all';

const statusVariant: Record<AlertRow['status'], BadgeVariant> = { new: 'danger', in_progress: 'warning', closed: 'success' };
const keep = (filter: Filter, a: AlertRow) => filter === 'all' || (filter === 'closed') === (a.status === 'closed');

/** Pilotage › Alertes : la direction les traite ; le gérant lit les péremptions et les écarts de fond de son site, le contrôleur les alertes de caisse du sien, le responsable de production lit et traite celles de production de son site. */
export default function AlertsIndex({ alerts, can }: { alerts: AlertRow[]; can: { manage: boolean; production: boolean; cash: boolean } }) {
    const { errors } = usePage<SharedData>().props;
    const [filter, setFilter] = useState<Filter>('open');
    const [closing, setClosing] = useState<AlertRow | null>(null);

    const columns: Column<AlertRow>[] = [
        {
            key: 'number',
            header: 'Alerte',
            cell: (a) => (
                <span className="whitespace-nowrap">
                    <span className="font-medium">{a.number}</span>
                    <span className="text-pd-muted block text-xs tabular-nums">{formatDateTime(a.created_at)}</span>
                </span>
            ),
        },
        {
            key: 'type',
            header: 'Type',
            cell: (a) => (
                <span className="grid justify-items-start gap-1">
                    {a.type_label}
                    <Badge variant={a.severity === 'high' ? 'danger' : 'warning'}>{a.severity_label}</Badge>
                </span>
            ),
        },
        {
            key: 'subject',
            header: 'Concerne',
            cell: (a) => (
                <span>
                    {a.can_open && (a.subject_type === 'transfer' || a.subject_type === 'production_batch') ? (
                        <Link
                            href={route(a.subject_type === 'transfer' ? 'stocks.deliveries.show' : 'production.batches.show', a.subject_id)}
                            className="text-pd-accent hover:text-pd-accent-strong font-semibold whitespace-nowrap"
                        >
                            {a.subject_number}
                        </Link>
                    ) : can.cash && !can.manage ? (
                        // Le contrôleur n'ouvre que « Caisses bloquées ».
                        a.type === 'cash_gap' ? (
                            <Link
                                href={route('shop.blocks.index')}
                                className="text-pd-accent hover:text-pd-accent-strong font-semibold whitespace-nowrap"
                            >
                                {a.subject_number}
                            </Link>
                        ) : (
                            a.subject_number
                        )
                    ) : a.subject_type === 'cash_session' || a.subject_type === 'cash_remittance' ? (
                        <Link
                            href={route(a.subject_type === 'cash_session' ? 'shop.sessions.index' : 'shop.handovers.index')}
                            className="text-pd-accent hover:text-pd-accent-strong font-semibold whitespace-nowrap"
                        >
                            {a.subject_number}
                        </Link>
                    ) : (
                        a.subject_number
                    )}
                    <span className="text-pd-muted block text-xs">{a.site}</span>
                </span>
            ),
        },
        { key: 'detail', header: 'Détail', className: 'min-w-72', cell: (a) => <span className="whitespace-pre-line">{a.detail}</span> },
        {
            key: 'status',
            header: 'Statut',
            cell: (a) => (
                <span className="grid justify-items-start gap-1">
                    <Badge variant={statusVariant[a.status]}>{a.status_label}</Badge>
                    {a.handled_by && <span className="text-pd-muted text-xs">par {a.handled_by}</span>}
                    {a.closed_at && <span className="text-pd-muted text-xs">le {formatDateTime(a.closed_at)}</span>}
                    {a.closing_comment && <span className="text-xs">« {a.closing_comment} »</span>}
                </span>
            ),
        },
        {
            key: 'actions',
            header: <span className="sr-only">Actions</span>,
            align: 'right',
            cell: (a) =>
                a.can_handle && (
                    <span className="flex justify-end gap-2">
                        {a.status === 'new' && (
                            <OnlineOnly>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => router.post(route('alerts.take', a.id), {}, { preserveScroll: true })}
                                >
                                    Traiter
                                </Button>
                            </OnlineOnly>
                        )}
                        <OnlineOnly>
                            <Button size="sm" onClick={() => setClosing(a)}>
                                Clôturer
                            </Button>
                        </OnlineOnly>
                    </span>
                ),
        },
    ];

    return (
        <AppLayout title="Alertes">
            <PageHeader
                icon={SCREEN_ICONS.alerts}
                title="Alertes"
                subtitle={
                    can.manage
                        ? 'Livraisons, rendements, rebuts, consommations, péremptions et caisses'
                        : can.production
                          ? 'Alertes de production de votre site'
                          : can.cash
                            ? 'Alertes de caisse de votre site, closes par la Direction'
                            : 'Péremptions et écarts de fond de caisse de votre site, traités par la Direction'
                }
            />
            {errors.action && !closing && (
                <p role="alert" className="bg-pd-danger-soft text-pd-danger mb-4 rounded-[10px] px-4 py-2.5 text-sm font-medium">
                    {errors.action}
                </p>
            )}
            <FilterTabs
                label="Filtrer les alertes"
                options={(
                    [
                        ['open', 'Ouvertes'],
                        ['closed', 'Closes'],
                        ['all', 'Toutes'],
                    ] as [Filter, string][]
                ).map(([value, label]) => ({ value, label, count: alerts.filter((a) => keep(value, a)).length }))}
                value={filter}
                onChange={setFilter}
            />
            <DataTable
                columns={columns}
                rows={alerts.filter((a) => keep(filter, a))}
                rowKey={(a) => a.id}
                rowTone={(a) => (a.status === 'closed' ? 'neutral' : a.severity === 'high' ? 'danger' : 'warning')}
                empty={<EmptyState icon={BellRing}>{filter === 'open' ? 'Aucune alerte ouverte.' : 'Aucune alerte.'}</EmptyState>}
            />
            {closing && <CloseDialog alert={closing} onClose={() => setClosing(null)} />}
        </AppLayout>
    );
}

function CloseDialog({ alert, onClose }: { alert: AlertRow; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({ comment: '' });
    const formErrors = errors as Partial<Record<'comment' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('alerts.close', alert.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Clôturer {alert.number}</DialogTitle>
                        <DialogDescription>Une alerte close ne se rouvre pas.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <Field id="close-comment" label="Commentaire de clôture" error={formErrors.comment ?? formErrors.action}>
                            <textarea
                                id="close-comment"
                                rows={3}
                                maxLength={2000}
                                required
                                value={data.comment}
                                onChange={(e) => setData('comment', e.target.value)}
                                className="border-input text-pd-ink focus-visible:ring-pd-accent w-full rounded-md border bg-white px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-none"
                            />
                        </Field>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                Clôturer
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { formatDay, pieces } from '@/components/production/batch-parts';
import { digits } from '@/components/production/result-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { Field } from '@/shared/form';
import { formatDateTime } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Dispatch } from '@/types/production';
import { useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { type FormEventHandler } from 'react';

/** Gérant, agent commercial : compter la production envoyée à leur site. La quantité annoncée n'est pas montrée. */
export default function Arrivals({ arrivals }: { arrivals: Dispatch[] }) {
    const pending = arrivals.filter((d) => d.status === 'sent');
    const done = arrivals.filter((d) => d.status === 'received');

    return (
        <AppLayout title="Réception de la production">
            <PageHeader
                icon={SCREEN_ICONS.arrivals}
                title="Réception de la production"
                subtitle="Comptez ce qui arrive : c’est votre compte qui entre en stock"
            />
            <h2 className="text-pd-ink mb-3 text-base font-semibold">À confirmer</h2>
            {pending.length === 0 ? (
                <Card>
                    <EmptyState icon={SCREEN_ICONS.arrivals}>Aucun envoi à réceptionner.</EmptyState>
                </Card>
            ) : (
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    {pending.map((d) => (
                        <ReceiveForm key={d.id} dispatch={d} />
                    ))}
                </div>
            )}
            {done.length > 0 && (
                <section className="mt-8">
                    <h2 className="text-pd-ink mb-3 text-base font-semibold">Reçus</h2>
                    <DataTable
                        columns={[
                            {
                                key: 'number',
                                header: 'Envoi',
                                cell: (d) => (
                                    <span className="whitespace-nowrap">
                                        <span className="font-medium">{d.number}</span>
                                        <span className="text-pd-muted block text-xs">Lot {d.batch_number}</span>
                                    </span>
                                ),
                            },
                            { key: 'from', header: 'Fabriqué à', cell: (d) => d.from_site },
                            { key: 'to', header: 'Reçu à', cell: (d) => d.to_site },
                            {
                                key: 'lines',
                                header: 'Quantités reçues',
                                className: 'min-w-48',
                                cell: (d) => (
                                    <ul className="grid gap-0.5">
                                        {d.lines.map((l) => (
                                            <li key={l.id}>
                                                {l.product} <span className="text-pd-muted tabular-nums">× {pieces(l.received ?? 0)}</span>
                                            </li>
                                        ))}
                                    </ul>
                                ),
                            },
                            {
                                key: 'by',
                                header: 'Réception',
                                cell: (d) => (
                                    <span>
                                        {d.received_by ?? '—'}
                                        <span className="text-pd-muted block text-xs tabular-nums">{formatDateTime(d.received_at)}</span>
                                    </span>
                                ),
                            },
                        ]}
                        rows={done}
                        rowKey={(d) => d.id}
                    />
                </section>
            )}
        </AppLayout>
    );
}

function ReceiveForm({ dispatch }: { dispatch: Dispatch }) {
    const { data, setData, post, processing, errors } = useForm({ lines: dispatch.lines.map((l) => ({ id: l.id, quantity: '' })), comment: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('production.dispatches.receive', dispatch.id), { preserveScroll: true });
    };

    return (
        <Card title={dispatch.number}>
            <p className="text-pd-muted -mt-2 mb-3 text-[13px]">
                {dispatch.from_site} → {dispatch.to_site}
                <br />
                Envoyé par {dispatch.sent_by ?? '—'} le {formatDateTime(dispatch.sent_at)}
                {dispatch.expires_on && ` · date limite ${formatDay(dispatch.expires_on)}`}
            </p>
            <form onSubmit={submit}>
                <OnlineFieldset>
                    <ul className="divide-pd-line grid divide-y">
                        {dispatch.lines.map((l, i) => (
                            <li key={l.id} className="grid grid-cols-[1fr_8rem] items-center gap-3 py-2">
                                <span className="text-[15px] font-medium">{l.product}</span>
                                <Input
                                    aria-label={`Quantité reçue de ${l.product}`}
                                    inputMode="numeric"
                                    placeholder="Reçus"
                                    required
                                    value={data.lines[i].quantity}
                                    onChange={(e) =>
                                        setData(
                                            'lines',
                                            data.lines.map((x, j) => (j === i ? { ...x, quantity: digits(e.target.value) } : x)),
                                        )
                                    }
                                    className="h-12 text-right text-lg tabular-nums"
                                />
                            </li>
                        ))}
                    </ul>
                    <Field id={`note-${dispatch.id}`} label="Note (facultatif)" error={errors.comment}>
                        <Input id={`note-${dispatch.id}`} maxLength={500} value={data.comment} onChange={(e) => setData('comment', e.target.value)} />
                    </Field>
                    <FormError>{(errors as Record<string, string | undefined>).action ?? Object.values(errors)[0]}</FormError>
                    <OnlineOnly>
                        <Button type="submit" disabled={processing || data.lines.some((l) => l.quantity === '')} className="h-14 w-full text-base">
                            <Check className="size-5" /> Confirmer la réception
                        </Button>
                    </OnlineOnly>
                </OnlineFieldset>
            </form>
        </Card>
    );
}

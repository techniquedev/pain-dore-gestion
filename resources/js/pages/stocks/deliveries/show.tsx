import { SCREEN_ICONS } from '@/components/app/navigation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { Card } from '@/shared/card';
import { type Column, DataTable } from '@/shared/data-table';
import { Field, NativeSelect } from '@/shared/form';
import { formatDateTime, formatUnits } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type DeliveryDetail, type DeliveryLine, type DeliveryStatus } from '@/types/delivery';
import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { type FormEventHandler } from 'react';

const statusVariant: Record<DeliveryStatus, BadgeVariant> = { to_prepare: 'warning', sent: 'info', received: 'success', cancelled: 'neutral' };
const isoToFr = (date: string) => date.slice(0, 10).split('-').reverse().join('/');
const isZero = (q: string) => Number(q) === 0;

type Unit = 'stock' | 'purchase';

function UnitSelect({ line, value, onChange, label }: { line: DeliveryLine; value: Unit; onChange: (unit: Unit) => void; label: string }) {
    return (
        <NativeSelect aria-label={label} value={value} onChange={(e) => onChange(e.target.value as Unit)}>
            <option value="stock">{line.stock_unit_plural}</option>
            {line.purchase_unit_label && <option value="purchase">{line.purchase_unit_label}</option>}
        </NativeSelect>
    );
}

function FormError({ children }: { children?: string }) {
    return children ? (
        <p role="alert" className="bg-pd-danger-soft text-pd-danger rounded-[10px] px-4 py-2.5 text-sm font-medium">
            {children}
        </p>
    ) : null;
}

/** Colonnes selon les champs reçus : le serveur n'envoie que les quantités permises au lecteur. */
function lineColumns(delivery: DeliveryDetail): Column<DeliveryLine>[] {
    const has = (key: keyof DeliveryLine) => delivery.lines.some((l) => l[key] !== undefined);
    const quantity = (l: DeliveryLine, q: string | null | undefined) =>
        q == null ? '—' : <span className="whitespace-nowrap tabular-nums">{formatUnits(q, l.stock_unit_short, l.stock_unit_plural)}</span>;
    const columns: Column<DeliveryLine>[] = [
        { key: 'sku', header: 'Code', cell: (l) => <span className="font-medium whitespace-nowrap">{l.sku}</span> },
        { key: 'name', header: 'Article', cell: (l) => l.name },
    ];
    if (has('requested')) columns.push({ key: 'requested', header: 'Demandé', align: 'right', cell: (l) => quantity(l, l.requested) });
    if (has('sent')) columns.push({ key: 'sent', header: 'Envoyé', align: 'right', cell: (l) => quantity(l, l.sent) });
    if (has('received')) {
        columns.push(
            { key: 'received', header: 'Reçu', align: 'right', cell: (l) => quantity(l, l.received) },
            {
                key: 'damaged',
                header: 'Dont abîmés',
                align: 'right',
                cell: (l) =>
                    l.damaged == null || isZero(l.damaged) ? (
                        '—'
                    ) : (
                        <span>
                            {quantity(l, l.damaged)}
                            <span className="text-pd-muted block text-xs">{l.damage_reason}</span>
                        </span>
                    ),
            },
            {
                key: 'lot',
                header: 'Lot / DLC',
                cell: (l) =>
                    l.lot_number || l.expires_on ? (
                        <span>
                            {l.lot_number ?? '—'}
                            {l.expires_on && <span className="text-pd-muted block text-xs">DLC {isoToFr(l.expires_on)}</span>}
                        </span>
                    ) : (
                        '—'
                    ),
            },
            {
                key: 'photo',
                header: 'Photo',
                cell: (l) =>
                    l.has_photo ? (
                        <a
                            href={route('stocks.deliveries.photo', [delivery.id, l.id])}
                            target="_blank"
                            rel="noreferrer"
                            className="text-pd-accent hover:text-pd-accent-strong font-semibold"
                        >
                            Voir
                        </a>
                    ) : (
                        '—'
                    ),
            },
        );
    }
    if (has('gap')) {
        columns.push({
            key: 'gap',
            header: 'Écart',
            align: 'right',
            cell: (l) => (l.gap == null || isZero(l.gap) ? quantity(l, l.gap) : <Badge variant="danger">{quantity(l, l.gap)}</Badge>),
        });
    }

    return columns;
}

export default function DeliveryShow({ delivery }: { delivery: DeliveryDetail }) {
    const facts: [string, string | null | undefined][] = [
        ['Provenance', `${delivery.from.site} — ${delivery.from.warehouse}`],
        ['Destination', `${delivery.to.site} — ${delivery.to.warehouse}`],
        ['Créé', `${formatDateTime(delivery.created_at)}${delivery.created_by ? ` par ${delivery.created_by}` : ''}`],
        ['Envoyé', delivery.sent_at && `${formatDateTime(delivery.sent_at)}${delivery.sent_by ? ` par ${delivery.sent_by}` : ''}`],
        [
            'Réceptionné',
            delivery.received_at && `${formatDateTime(delivery.received_at)}${delivery.received_by ? ` par ${delivery.received_by}` : ''}`,
        ],
        ['Livreur', delivery.driver_name && [delivery.driver_name, delivery.vehicle_plate].filter(Boolean).join(' · ')],
        ['Commentaire', delivery.comment],
    ];

    return (
        <AppLayout title={`Bon ${delivery.number}`}>
            <Link href={route('stocks.deliveries.index')} className="text-pd-muted hover:text-pd-ink mb-3 inline-flex items-center gap-1.5 text-sm">
                <ArrowLeft className="size-4" /> Bons de livraison
            </Link>
            <PageHeader
                icon={SCREEN_ICONS.deliveries}
                title={`Bon de livraison ${delivery.number}`}
                subtitle={<Badge variant={statusVariant[delivery.status]}>{delivery.status_label}</Badge>}
                actions={
                    delivery.can.print && (
                        <Button variant="outline" asChild>
                            <a href={route('stocks.deliveries.print', delivery.id)} target="_blank" rel="noreferrer">
                                <Printer className="size-4" /> Bon du livreur
                            </a>
                        </Button>
                    )
                }
            />

            <Card className="mb-5">
                <dl className="grid gap-4 text-sm sm:grid-cols-2">
                    {facts
                        .filter(([, value]) => value)
                        .map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-pd-muted text-[13px] font-medium">{label}</dt>
                                <dd className="whitespace-pre-line">{value}</dd>
                            </div>
                        ))}
                </dl>
            </Card>

            {delivery.can.send ? (
                <SendForm delivery={delivery} />
            ) : delivery.can.receive ? (
                <ReceiveForm delivery={delivery} />
            ) : (
                <DataTable columns={lineColumns(delivery)} rows={delivery.lines} rowKey={(l) => l.id} />
            )}
        </AppLayout>
    );
}

/** Magasinier central : quantités réellement envoyées, préremplies avec la demande. */
function SendForm({ delivery }: { delivery: DeliveryDetail }) {
    const { data, setData, post, processing, errors } = useForm({
        lines: delivery.lines.map((l) => ({ id: l.id, quantity: l.requested ?? '', unit: 'stock' as Unit })),
    });
    const formErrors = errors as Record<string, string | undefined>;
    const setLine = (i: number, patch: Partial<(typeof data.lines)[number]>) =>
        setData(
            'lines',
            data.lines.map((l, j) => (j === i ? { ...l, ...patch } : l)),
        );

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('stocks.deliveries.send', delivery.id), { preserveScroll: true });
    };

    return (
        <Card title="Quantités envoyées">
            <form onSubmit={submit} className="grid gap-5">
                <OnlineFieldset>
                    {delivery.lines.map((line, i) => (
                        <div key={line.id} className="border-pd-line grid items-center gap-3 border-b pb-4 sm:grid-cols-[1fr_8rem_12rem]">
                            <div className="text-sm">
                                <span className="font-medium">
                                    {line.sku} · {line.name}
                                </span>
                                {line.requested !== undefined && (
                                    <span className="text-pd-muted block text-xs">
                                        Demandé : {formatUnits(line.requested, line.stock_unit_short, line.stock_unit_plural)}
                                    </span>
                                )}
                                {formErrors[`lines.${i}.quantity`] && (
                                    <span className="text-pd-danger block text-xs font-medium">{formErrors[`lines.${i}.quantity`]}</span>
                                )}
                            </div>
                            <Input
                                aria-label={`Quantité envoyée de ${line.name}`}
                                inputMode="decimal"
                                required
                                value={data.lines[i].quantity}
                                onChange={(e) => setLine(i, { quantity: e.target.value })}
                            />
                            <UnitSelect
                                line={line}
                                value={data.lines[i].unit}
                                onChange={(unit) => setLine(i, { unit })}
                                label={`Unité de ${line.name}`}
                            />
                        </div>
                    ))}
                    <p className="text-pd-muted text-xs">Saisir 0 pour un article non envoyé. Après validation, l’envoi ne se modifie plus.</p>
                    <FormError>{formErrors.action ?? formErrors.lines}</FormError>
                </OnlineFieldset>
                <div>
                    <OnlineOnly>
                        <Button type="submit" disabled={processing}>
                            Valider l’envoi
                        </Button>
                    </OnlineOnly>
                </div>
            </form>
        </Card>
    );
}

/** Maintenant à Porto-Novo (UTC+1 toute l'année), au format d'un champ datetime-local. */
const nowInBenin = () => new Date(Date.now() + 3_600_000).toISOString().slice(0, 16);

/** Agent commercial : réception à l'aveugle, rien n'est prérempli côté quantités. */
function ReceiveForm({ delivery }: { delivery: DeliveryDetail }) {
    const { data, setData, post, processing, errors } = useForm({
        driver_name: '',
        vehicle_plate: '',
        received_at: nowInBenin(),
        comment: '',
        lines: delivery.lines.map((l) => ({
            id: l.id,
            unit: 'stock' as Unit,
            received: '',
            damaged: '',
            damage_reason: '',
            lot_number: '',
            expires_on: '',
            photo: null as File | null,
        })),
    });
    const formErrors = errors as Record<string, string | undefined>;
    const setLine = (i: number, patch: Partial<(typeof data.lines)[number]>) =>
        setData(
            'lines',
            data.lines.map((l, j) => (j === i ? { ...l, ...patch } : l)),
        );

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('stocks.deliveries.receive', delivery.id), { preserveScroll: true, forceFormData: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <OnlineFieldset>
                <Card title="Réception">
                    <div className="grid gap-5 sm:grid-cols-3">
                        <Field id="driver" label="Nom du livreur" error={formErrors.driver_name}>
                            <Input
                                id="driver"
                                required
                                maxLength={100}
                                value={data.driver_name}
                                onChange={(e) => setData('driver_name', e.target.value)}
                            />
                        </Field>
                        <Field id="plate" label="Immatriculation (facultatif)" error={formErrors.vehicle_plate}>
                            <Input id="plate" maxLength={20} value={data.vehicle_plate} onChange={(e) => setData('vehicle_plate', e.target.value)} />
                        </Field>
                        <Field id="received-at" label="Date et heure" error={formErrors.received_at}>
                            <Input
                                id="received-at"
                                type="datetime-local"
                                required
                                value={data.received_at}
                                onChange={(e) => setData('received_at', e.target.value)}
                            />
                        </Field>
                        <Field id="comment" label="Commentaire (facultatif)" error={formErrors.comment} className="sm:col-span-3">
                            <Input id="comment" maxLength={2000} value={data.comment} onChange={(e) => setData('comment', e.target.value)} />
                        </Field>
                    </div>
                </Card>

                {delivery.lines.map((line, i) => {
                    const entry = data.lines[i];
                    const error = (key: string) => formErrors[`lines.${i}.${key}`];
                    const id = (key: string) => `line-${i}-${key}`;
                    const isDamaged = Number(entry.damaged.replace(',', '.')) > 0;
                    const needsLot = line.is_perishable && Number(entry.received.replace(',', '.')) > 0;

                    return (
                        <Card key={line.id} title={`${line.sku} · ${line.name}`}>
                            <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                                <Field id={id('received')} label="Quantité reçue" hint="Tout compté, abîmés compris." error={error('received')}>
                                    <Input
                                        id={id('received')}
                                        inputMode="decimal"
                                        required
                                        value={entry.received}
                                        onChange={(e) => setLine(i, { received: e.target.value })}
                                    />
                                </Field>
                                <div className="grid content-start gap-1.5">
                                    <span className="text-pd-neutral text-[13px] font-medium">Unité</span>
                                    <UnitSelect
                                        line={line}
                                        value={entry.unit}
                                        onChange={(unit) => setLine(i, { unit })}
                                        label={`Unité de ${line.name}`}
                                    />
                                </div>
                                <Field id={id('damaged')} label="Dont abîmés" error={error('damaged')}>
                                    <Input
                                        id={id('damaged')}
                                        inputMode="decimal"
                                        placeholder="0"
                                        value={entry.damaged}
                                        onChange={(e) => setLine(i, { damaged: e.target.value })}
                                    />
                                </Field>
                                {isDamaged && (
                                    <Field id={id('reason')} label="Motif" error={error('damage_reason')}>
                                        <Input
                                            id={id('reason')}
                                            required
                                            maxLength={200}
                                            value={entry.damage_reason}
                                            onChange={(e) => setLine(i, { damage_reason: e.target.value })}
                                        />
                                    </Field>
                                )}
                                {line.is_perishable && (
                                    <>
                                        <Field id={id('lot')} label="Numéro de lot" error={error('lot_number')}>
                                            <Input
                                                id={id('lot')}
                                                required={needsLot}
                                                maxLength={50}
                                                value={entry.lot_number}
                                                onChange={(e) => setLine(i, { lot_number: e.target.value })}
                                            />
                                        </Field>
                                        <Field id={id('dlc')} label="DLC" error={error('expires_on')}>
                                            <Input
                                                id={id('dlc')}
                                                type="date"
                                                required={needsLot}
                                                value={entry.expires_on}
                                                onChange={(e) => setLine(i, { expires_on: e.target.value })}
                                            />
                                        </Field>
                                    </>
                                )}
                                <Field id={id('photo')} label="Photo (facultatif)" error={error('photo')}>
                                    <Input
                                        id={id('photo')}
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        onChange={(e) => setLine(i, { photo: e.target.files?.[0] ?? null })}
                                    />
                                </Field>
                            </div>
                        </Card>
                    );
                })}
                <FormError>{formErrors.action ?? formErrors.lines}</FormError>
            </OnlineFieldset>
            <div className="flex flex-wrap items-center gap-3">
                <OnlineOnly>
                    <Button type="submit" disabled={processing}>
                        Valider la réception
                    </Button>
                </OnlineOnly>
                <span className="text-pd-muted text-xs">Une seule réception par bon : elle ne se modifie plus après validation.</span>
            </div>
        </form>
    );
}

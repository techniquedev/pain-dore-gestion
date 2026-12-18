import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { type EditableLine, LinesEditor } from '@/components/delivery/lines-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { Field, NativeSelect } from '@/shared/form';
import { formatDateTime, formatQuantity, formatUnits } from '@/shared/format';
import { OnlineFieldset } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type LotsByWarehouse, type ProductOption, type Warehouse } from '@/types/stock';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

interface ShelfOptions {
    /** Magasin général, seul départ d'une mise en rayon ; null si l'utilisateur n'y a pas droit. */
    store: Warehouse | null;
    /** Emplacements d'où la direction peut déplacer un produit ; vide pour les autres. */
    locations: Warehouse[];
    products: ProductOption[];
    /** Stock de départ => produit => quantité. */
    levels: Record<string, Record<string, string>>;
    lots: LotsByWarehouse;
}

interface ShelvedRow {
    id: string;
    at: string;
    to: string;
    product: string;
    quantity: string;
    lots: string[];
    reason: string;
    author: string | null;
}

const columns: Column<ShelvedRow>[] = [
    { key: 'at', header: 'Date', cell: (r) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(r.at)}</span> },
    { key: 'product', header: 'Produit', cell: (r) => r.product },
    { key: 'quantity', header: 'Quantité', align: 'right', cell: (r) => <span className="tabular-nums">{formatQuantity(r.quantity)}</span> },
    { key: 'lots', header: 'Lots', cell: (r) => (r.lots.length > 0 ? r.lots.join(', ') : '—') },
    { key: 'to', header: 'Emplacement d’arrivée', cell: (r) => r.to },
    { key: 'reason', header: 'Opération', cell: (r) => r.reason },
    { key: 'author', header: 'Par', cell: (r) => r.author ?? '—' },
];

const emptyLine = (): EditableLine => ({ product_id: '', quantity: '', unit: 'stock' });

/** Articles en stock au lieu de départ, avec le reste de ceux qui sont choisis. */
function StockLines({
    form,
    from,
    lines,
    errors,
    onChange,
}: {
    form: ShelfOptions;
    from: Warehouse;
    lines: EditableLine[];
    errors: Record<string, string | undefined>;
    onChange: (lines: EditableLine[]) => void;
}) {
    const levels = form.levels[from.id] ?? {};
    const available = form.products.filter((p) => levels[p.id]);
    const chosen = available.filter((p) => lines.some((l) => l.product_id === p.id));

    return (
        <>
            <LinesEditor
                chooseLocation
                excludeLocation={from.type}
                label="Produits, quantités et emplacement d’arrivée"
                lines={lines}
                products={available}
                lots={form.lots[from.id]}
                errors={errors}
                onChange={onChange}
            />
            {chosen.length > 0 && (
                <p className="text-pd-muted text-[13px]">
                    En stock : {chosen.map((p) => `${p.name} ${formatUnits(levels[p.id], p.stock_unit_short, p.stock_unit_plural)}`).join(' · ')}
                </p>
            )}
        </>
    );
}

/** Mise en rayon : toujours depuis le magasin général. */
function StockForm({ form, store }: { form: ShelfOptions; store: Warehouse }) {
    const { data, setData, post, processing, errors, reset } = useForm({ lines: [emptyLine()] });
    const formErrors = errors as Record<string, string | undefined>;
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('stocks.shelf.store'), { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit}>
            <OnlineFieldset>
                <p className="text-pd-ink text-sm">
                    Lieu de départ :{' '}
                    <strong>
                        {store.code} · {store.name}
                    </strong>
                </p>
                <StockLines form={form} from={store} lines={data.lines} errors={formErrors} onChange={(lines) => setData('lines', lines)} />
                <FormError>{formErrors.action ?? formErrors.lines}</FormError>
                <Button type="submit" size="lg" disabled={processing} className="justify-self-start">
                    Mettre en rayon
                </Button>
            </OnlineFieldset>
        </form>
    );
}

/** Correction d'un mauvais rangement, sur tout site : direction seulement, avec un motif. */
function MoveForm({ form }: { form: ShelfOptions }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        from_warehouse_id: form.locations[0].id,
        reason: '',
        lines: [emptyLine()],
    });
    const formErrors = errors as Record<string, string | undefined>;
    const from = form.locations.find((w) => w.id === data.from_warehouse_id) ?? form.locations[0];
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('stocks.shelf.move'), { preserveScroll: true, onSuccess: () => reset('lines', 'reason') });
    };

    return (
        <form onSubmit={submit}>
            <OnlineFieldset>
                <Field id="move-from" label="Emplacement de départ" error={formErrors.from_warehouse_id}>
                    <NativeSelect
                        id="move-from"
                        required
                        value={data.from_warehouse_id}
                        onChange={(e) => setData({ ...data, from_warehouse_id: e.target.value, lines: [emptyLine()] })}
                    >
                        {form.locations.map((w) => (
                            <option key={w.id} value={w.id}>
                                {w.code} · {w.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <StockLines form={form} from={from} lines={data.lines} errors={formErrors} onChange={(lines) => setData('lines', lines)} />
                <Field id="move-reason" label="Motif" error={formErrors.reason}>
                    <Input
                        id="move-reason"
                        required
                        maxLength={200}
                        placeholder="Exemple : rangé au mauvais endroit"
                        value={data.reason}
                        onChange={(e) => setData('reason', e.target.value)}
                    />
                </Field>
                <FormError>{formErrors.action ?? formErrors.lines}</FormError>
                <Button type="submit" size="lg" disabled={processing} className="justify-self-start">
                    Déplacer
                </Button>
            </OnlineFieldset>
        </form>
    );
}

/** Stocks › Mise en rayon : du magasin général vers les emplacements du site principal ; la direction corrige aussi un rangement. */
export default function Shelf({ form, recent }: { form: ShelfOptions; recent: ShelvedRow[] }) {
    const canMove = form.locations.length > 0;
    const [mode, setMode] = useState<'stock' | 'move'>(form.store ? 'stock' : 'move');

    return (
        <AppLayout title="Mise en rayon">
            <PageHeader
                icon={SCREEN_ICONS.shelf}
                title="Mise en rayon"
                subtitle={
                    mode === 'move'
                        ? 'Corriger un rangement : d’un emplacement à un autre du même site'
                        : 'Du magasin général vers les emplacements du site'
                }
            />
            {form.store && canMove && (
                <SegmentedControl
                    className="mb-4"
                    label="Opération"
                    value={mode}
                    onChange={setMode}
                    options={[
                        { value: 'stock', label: 'Mettre en rayon' },
                        { value: 'move', label: 'Déplacer (correction)' },
                    ]}
                />
            )}
            <Card className="max-w-3xl">
                {mode === 'stock' && form.store ? (
                    <StockForm form={form} store={form.store} />
                ) : canMove ? (
                    <MoveForm form={form} />
                ) : (
                    <EmptyState icon={SCREEN_ICONS.shelf}>Aucun emplacement actif sur vos sites.</EmptyState>
                )}
            </Card>
            <section className="mt-8">
                <h2 className="text-pd-ink mb-3 text-base font-semibold">Dernières mises en rayon et corrections</h2>
                <DataTable columns={columns} rows={recent} rowKey={(r) => r.id} empty="Aucune mise en rayon." />
            </section>
        </AppLayout>
    );
}

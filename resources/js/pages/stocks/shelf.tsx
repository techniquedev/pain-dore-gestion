import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { type EditableLine, LinesEditor } from '@/components/delivery/lines-editor';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { Field, NativeSelect } from '@/shared/form';
import { formatDateTime, formatQuantity, formatUnits } from '@/shared/format';
import { OnlineFieldset } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type LotsByWarehouse, type ProductOption, type Warehouse } from '@/types/stock';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

interface ShelfForm {
    from: Warehouse[];
    to: Warehouse[];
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
    author: string | null;
}

const columns: Column<ShelvedRow>[] = [
    { key: 'at', header: 'Date', cell: (r) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(r.at)}</span> },
    { key: 'product', header: 'Produit', cell: (r) => r.product },
    { key: 'quantity', header: 'Quantité', align: 'right', cell: (r) => <span className="tabular-nums">{formatQuantity(r.quantity)}</span> },
    { key: 'lots', header: 'Lots', cell: (r) => (r.lots.length > 0 ? r.lots.join(', ') : '—') },
    { key: 'to', header: 'Emplacement', cell: (r) => r.to },
    { key: 'author', header: 'Par', cell: (r) => r.author ?? '—' },
];

const emptyLine = (): EditableLine => ({ product_id: '', quantity: '', unit: 'stock' });

/** Stocks › Mise en rayon : vers un des trois emplacements du même site, lots compris. */
export default function Shelf({ form, recent }: { form: ShelfForm; recent: ShelvedRow[] }) {
    const shelvesOf = (fromId: string) => form.to.filter((w) => w.id !== fromId && w.site_id === form.from.find((f) => f.id === fromId)?.site_id);
    const first = form.from.find((f) => shelvesOf(f.id).length > 0)?.id ?? '';
    const { data, setData, post, processing, errors } = useForm({
        from_warehouse_id: first,
        to_warehouse_id: shelvesOf(first)[0]?.id ?? '',
        lines: [emptyLine()],
    });
    const formErrors = errors as Record<string, string | undefined>;
    const levels = form.levels[data.from_warehouse_id] ?? {};
    const available = form.products.filter((p) => levels[p.id]);
    const chosen = available.filter((p) => data.lines.some((l) => l.product_id === p.id));

    const target = form.to.find((w) => w.id === data.to_warehouse_id);
    /** Premier article choisi : son emplacement principal est proposé, s'il n'en part pas déjà. */
    const proposed = (lines: EditableLine[]) => {
        if (lines[0]?.product_id === data.lines[0]?.product_id) return undefined;
        const product = form.products.find((p) => p.id === lines[0]?.product_id);
        const shelves = shelvesOf(data.from_warehouse_id).filter((w) => product?.locations.includes(w.type ?? ''));

        return (shelves.find((w) => w.type === product?.main_location) ?? shelves[0])?.id;
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('stocks.shelf.store'), { preserveScroll: true, onSuccess: () => setData('lines', [emptyLine()]) });
    };

    return (
        <AppLayout title="Mise en rayon">
            <PageHeader
                icon={SCREEN_ICONS.shelf}
                title="Mise en rayon"
                subtitle="Du magasin général, ou d’un emplacement, vers un emplacement du même site"
            />
            <Card className="max-w-3xl">
                {first === '' ? (
                    <EmptyState icon={SCREEN_ICONS.shelf}>Aucun emplacement actif sur vos sites.</EmptyState>
                ) : (
                    <form onSubmit={submit}>
                        <OnlineFieldset>
                            <div className="grid gap-5 sm:grid-cols-2">
                                <Field id="shelf-from" label="Lieu de départ" error={formErrors.from_warehouse_id}>
                                    <NativeSelect
                                        id="shelf-from"
                                        required
                                        value={data.from_warehouse_id}
                                        onChange={(e) =>
                                            setData({
                                                from_warehouse_id: e.target.value,
                                                to_warehouse_id: shelvesOf(e.target.value)[0]?.id ?? '',
                                                lines: [emptyLine()],
                                            })
                                        }
                                    >
                                        {form.from.map((w) => (
                                            <option key={w.id} value={w.id}>
                                                {w.code} · {w.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                <Field id="shelf-to" label="Emplacement d’arrivée" error={formErrors.to_warehouse_id}>
                                    <NativeSelect
                                        id="shelf-to"
                                        required
                                        value={data.to_warehouse_id}
                                        onChange={(e) => setData('to_warehouse_id', e.target.value)}
                                    >
                                        {shelvesOf(data.from_warehouse_id).map((w) => (
                                            <option key={w.id} value={w.id}>
                                                {w.code} · {w.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                            </div>
                            <LinesEditor
                                label="Produits et quantités"
                                lines={data.lines}
                                products={available}
                                lots={form.lots[data.from_warehouse_id]}
                                errors={formErrors}
                                target={target?.type}
                                onChange={(lines) => setData({ ...data, lines, to_warehouse_id: proposed(lines) ?? data.to_warehouse_id })}
                            />
                            {chosen.length > 0 && (
                                <p className="text-pd-muted text-[13px]">
                                    En stock :{' '}
                                    {chosen.map((p) => `${p.name} ${formatUnits(levels[p.id], p.stock_unit_short, p.stock_unit_plural)}`).join(' · ')}
                                </p>
                            )}
                            <FormError>{formErrors.action ?? formErrors.lines}</FormError>
                            <Button type="submit" size="lg" disabled={processing} className="justify-self-start">
                                Mettre en rayon
                            </Button>
                        </OnlineFieldset>
                    </form>
                )}
            </Card>
            <section className="mt-8">
                <h2 className="text-pd-ink mb-3 text-base font-semibold">Dernières mises en rayon</h2>
                <DataTable columns={columns} rows={recent} rowKey={(r) => r.id} empty="Aucune mise en rayon." />
            </section>
        </AppLayout>
    );
}

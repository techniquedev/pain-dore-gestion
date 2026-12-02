import { SCREEN_ICONS } from '@/components/app/navigation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { Card } from '@/shared/card';
import { type Column, DataTable } from '@/shared/data-table';
import { Field, NativeSelect } from '@/shared/form';
import { formatDateTime, formatFcfa, formatUnits } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type SharedData } from '@/types';
import { type CatalogAbilities, type Category, type FinishedProduct, type RawMaterial, type RecipeSummary, type Unit } from '@/types/catalog';
import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface HistoryRow {
    price_type: 'retail' | 'wholesale' | 'reference_cost';
    amount: number;
    valid_from: string | null;
    valid_to: string | null;
    author: string | null;
}

type Product = ((FinishedProduct & { type: 'finished' }) | (RawMaterial & { type: 'raw' })) & { history: HistoryRow[] };

interface Props {
    product: Product;
    categories: Category[];
    units: Unit[];
    recipes: RecipeSummary[];
    can: CatalogAbilities;
}

const typeLabels = { retail: 'Prix détail', wholesale: 'Prix gros', reference_cost: 'Coût de référence' };

const historyColumns: Column<HistoryRow & { key: string }>[] = [
    { key: 'type', header: 'Type', cell: (h) => typeLabels[h.price_type] },
    { key: 'amount', header: 'Montant', align: 'right', cell: (h) => <span className="tabular-nums">{formatFcfa(h.amount)}</span> },
    { key: 'from', header: 'Depuis le', cell: (h) => <span className="tabular-nums">{formatDateTime(h.valid_from)}</span> },
    {
        key: 'to',
        header: 'Jusqu’au',
        cell: (h) => (h.valid_to ? <span className="tabular-nums">{formatDateTime(h.valid_to)}</span> : <Badge variant="success">En cours</Badge>),
    },
    { key: 'author', header: 'Saisi par', cell: (h) => h.author ?? '—' },
];

export default function ProductShow({ product, categories, units, recipes, can }: Props) {
    const { errors } = usePage<SharedData>().props;
    const isFinished = product.type === 'finished';

    return (
        <AppLayout title={`${product.sku} · ${product.name}`}>
            <Link
                href={route('admin.products.index', isFinished ? {} : { tab: 'raw' })}
                className="text-pd-muted hover:text-pd-ink mb-3 inline-flex items-center gap-1.5 text-sm"
            >
                <ArrowLeft className="size-4" /> Produits & tarifs
            </Link>
            <PageHeader
                icon={SCREEN_ICONS.products}
                title={`${product.sku} · ${product.name}`}
                subtitle={
                    isFinished
                        ? [product.category, product.format].filter(Boolean).join(' · ')
                        : `Matière première · unité de stock : ${product.stock_unit_label}`
                }
            />
            {errors.action && <p className="bg-pd-danger-soft text-pd-danger mb-4 rounded-[10px] px-4 py-2.5 text-sm font-medium">{errors.action}</p>}

            <div className="grid gap-5 xl:grid-cols-[1fr_1fr]">
                <ProductForm product={product} categories={categories} units={units} recipes={recipes} canEdit={can.update} />
                <div className="grid content-start gap-5">
                    {isFinished ? <PriceCard product={product} canEdit={can.price} /> : <CostCard product={product} canEdit={can.price} />}
                </div>
            </div>

            <h2 className="text-pd-ink mt-8 mb-3 text-base font-semibold">
                {isFinished ? 'Historique des prix' : 'Historique des coûts de référence'}
            </h2>
            <DataTable
                columns={historyColumns}
                rows={product.history.map((h, i) => ({ ...h, key: `${i}` }))}
                rowKey={(h) => h.key}
                empty="Aucun historique."
            />
        </AppLayout>
    );
}

function ProductForm({
    product,
    categories,
    units,
    recipes,
    canEdit,
}: {
    product: Product;
    categories: Category[];
    units: Unit[];
    recipes: RecipeSummary[];
    canEdit: boolean;
}) {
    const finished = product.type === 'finished';
    const { data, setData, put, processing, errors } = useForm({
        version: product.version,
        name: product.name,
        category_id: product.category_id ?? '',
        format: finished ? (product.format ?? '') : '',
        unit_weight_grams: finished ? (product.unit_weight_grams ?? '') : '',
        recipe_code: finished ? (product.recipe_code ?? '') : '',
        purchase_unit_id: finished ? '' : (product.purchase_unit_id ?? ''),
        minimum: finished ? '0' : product.minimum,
        is_active: product.is_active,
    });
    const formErrors = errors as Partial<Record<keyof typeof data, string>>;
    const stockBase = finished ? null : units.find((u) => u.code === product.stock_unit)?.base_code;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('admin.products.update', product.id), { preserveScroll: true });
    };

    return (
        <Card title="Fiche produit">
            <form onSubmit={submit} className="grid gap-5">
                <OnlineFieldset disabled={!canEdit}>
                    <Field id="name" label="Nom" error={formErrors.name}>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                    </Field>
                    <Field id="category" label="Catégorie" error={formErrors.category_id}>
                        <NativeSelect id="category" value={data.category_id} onChange={(e) => setData('category_id', e.target.value)}>
                            <option value="">—</option>
                            {categories.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    {finished ? (
                        <>
                            <div className="grid gap-5 sm:grid-cols-2">
                                <Field id="format" label="Format" hint="150 g, pot 125 ml, cornet 100 ml, pièce, 1 L" error={formErrors.format}>
                                    <Input id="format" value={data.format} onChange={(e) => setData('format', e.target.value)} maxLength={30} />
                                </Field>
                                <Field id="weight" label="Grammage (g)" hint="Pour les recettes EPS." error={formErrors.unit_weight_grams}>
                                    <Input
                                        id="weight"
                                        inputMode="decimal"
                                        value={data.unit_weight_grams}
                                        onChange={(e) => setData('unit_weight_grams', e.target.value)}
                                    />
                                </Field>
                            </div>
                            <Field id="recipe" label="Fiche technique" error={formErrors.recipe_code}>
                                <NativeSelect id="recipe" value={data.recipe_code} onChange={(e) => setData('recipe_code', e.target.value)}>
                                    <option value="">Aucune</option>
                                    {recipes.map((r) => (
                                        <option key={r.code} value={r.code}>
                                            {r.code} · {r.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        </>
                    ) : (
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field id="purchase-unit" label="Unité d’achat" error={formErrors.purchase_unit_id}>
                                <NativeSelect
                                    id="purchase-unit"
                                    value={data.purchase_unit_id}
                                    onChange={(e) => setData('purchase_unit_id', e.target.value)}
                                >
                                    <option value="">Aucune (unité de stock)</option>
                                    {units
                                        .filter((u) => u.base_code === stockBase)
                                        .map((u) => (
                                            <option key={u.id} value={u.id}>
                                                {u.label}
                                            </option>
                                        ))}
                                </NativeSelect>
                            </Field>
                            <Field
                                id="minimum"
                                label={`Stock minimum (${product.stock_unit})`}
                                hint="Valeur globale ; surchargeable par site."
                                error={formErrors.minimum}
                            >
                                <Input id="minimum" inputMode="decimal" value={data.minimum} onChange={(e) => setData('minimum', e.target.value)} />
                            </Field>
                        </div>
                    )}
                    <label className="flex items-center gap-2.5 text-sm">
                        <input
                            type="checkbox"
                            checked={data.is_active}
                            onChange={(e) => setData('is_active', e.target.checked)}
                            className="accent-pd-accent size-4"
                        />
                        Produit actif
                    </label>
                </OnlineFieldset>
                {canEdit && (
                    <div>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                Enregistrer
                            </Button>
                        </OnlineOnly>
                    </div>
                )}
            </form>
        </Card>
    );
}

function PriceCard({ product, canEdit }: { product: FinishedProduct; canEdit: boolean }) {
    const [type, setType] = useState<'retail' | 'wholesale'>('retail');
    const { data, setData, post, processing, errors, transform, reset } = useForm({ amount: '' });
    const formErrors = errors as Partial<Record<'amount' | 'price_type', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform((d) => ({ price_type: type, amount: d.amount === '' ? null : d.amount }));
        post(route('admin.products.price', product.id), { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <Card title="Prix de vente">
            <dl className="grid grid-cols-2 gap-4">
                <div>
                    <dt className="text-pd-muted text-[13px] font-medium">Prix détail</dt>
                    <dd className="text-2xl font-bold tabular-nums">{product.retail_price === null ? '—' : formatFcfa(product.retail_price)}</dd>
                </div>
                <div>
                    <dt className="text-pd-muted text-[13px] font-medium">Prix gros</dt>
                    <dd className="text-2xl font-bold tabular-nums">
                        {product.wholesale_price === null ? '—' : formatFcfa(product.wholesale_price)}
                    </dd>
                </div>
                <div className="col-span-2">
                    <dt className="text-pd-muted text-[13px] font-medium">Coût de revient théorique</dt>
                    <dd className="text-[15px] font-semibold tabular-nums">
                        {product.cost === null ? 'Non calculé (pas de fiche technique)' : formatFcfa(product.cost)}
                    </dd>
                </div>
            </dl>
            {canEdit && (
                <form onSubmit={submit} className="border-pd-line mt-5 grid gap-3 border-t pt-5">
                    <OnlineFieldset className="gap-3">
                        <SegmentedControl
                            label="Type de prix"
                            options={[
                                { value: 'retail', label: 'Détail' },
                                { value: 'wholesale', label: 'Gros' },
                            ]}
                            value={type}
                            onChange={setType}
                        />
                        <Field
                            id="amount"
                            label="Nouveau prix (FCFA)"
                            hint="Laisser vide pour retirer ce prix. L’ancien prix est conservé dans l’historique."
                            error={formErrors.amount ?? formErrors.price_type}
                        >
                            <Input
                                id="amount"
                                inputMode="numeric"
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value.replace(/\D/g, ''))}
                                className="w-48"
                            />
                        </Field>
                        <div>
                            <OnlineOnly>
                                <Button type="submit" disabled={processing}>
                                    Enregistrer le prix
                                </Button>
                            </OnlineOnly>
                        </div>
                    </OnlineFieldset>
                </form>
            )}
        </Card>
    );
}

function CostCard({ product, canEdit }: { product: RawMaterial; canEdit: boolean }) {
    const { data, setData, post, processing, errors, reset } = useForm({ amount: '' });
    const per = product.purchase_unit_label ?? product.stock_unit_label;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('admin.products.reference-cost', product.id), { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <Card title="Coût de référence">
            <p className="text-2xl font-bold tabular-nums">{product.reference_cost === null ? '—' : formatFcfa(product.reference_cost)}</p>
            <p className="text-pd-muted text-[13px]">
                par {per}
                {product.purchase_factor && ` (${formatUnits(product.purchase_factor, product.stock_unit_short, product.stock_unit_plural)})`}. Sert
                au coût de revient des fiches techniques et à la valeur du stock, en attendant le prix moyen pondéré des achats.
            </p>
            {canEdit && (
                <form onSubmit={submit} className="border-pd-line mt-5 grid gap-3 border-t pt-5">
                    <OnlineFieldset className="gap-3">
                        <Field id="cost" label={`Nouveau coût (FCFA par ${per})`} error={errors.amount}>
                            <Input
                                id="cost"
                                inputMode="numeric"
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value.replace(/\D/g, ''))}
                                className="w-48"
                                required
                            />
                        </Field>
                        <div>
                            <OnlineOnly>
                                <Button type="submit" disabled={processing}>
                                    Enregistrer le coût
                                </Button>
                            </OnlineOnly>
                        </div>
                    </OnlineFieldset>
                </form>
            )}
        </Card>
    );
}

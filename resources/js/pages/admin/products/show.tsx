import { ProductSheetFields, sheetPayload } from '@/components/admin/product-form';
import { SimilarProductNotice } from '@/components/admin/similar-product';
import { SCREEN_ICONS } from '@/components/app/navigation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { Card } from '@/shared/card';
import { type Column, DataTable } from '@/shared/data-table';
import { Field } from '@/shared/form';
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

type Product = ((FinishedProduct & { type: 'finished' }) | (RawMaterial & { type: 'raw' })) & { price_history?: HistoryRow[] };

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
            {!product.is_active && (
                <p className="bg-pd-neutral-soft text-pd-neutral mb-4 rounded-[10px] px-4 py-2.5 text-sm font-medium">
                    Article archivé : il n’est plus proposé nulle part, son historique reste. La direction peut le réactiver depuis la liste des
                    produits.
                </p>
            )}
            {errors.action && <p className="bg-pd-danger-soft text-pd-danger mb-4 rounded-[10px] px-4 py-2.5 text-sm font-medium">{errors.action}</p>}

            <div className="grid gap-5 xl:grid-cols-[1fr_1fr]">
                <ProductForm
                    key={product.version}
                    product={product}
                    categories={categories}
                    units={units}
                    recipes={recipes}
                    canEdit={can.update && product.is_active}
                />
                {can.view_values && (
                    <div className="grid content-start gap-5">
                        {isFinished ? <PriceCard product={product} canEdit={can.price} /> : <CostCard product={product} canEdit={can.price} />}
                    </div>
                )}
            </div>

            {product.price_history && (
                <>
                    <h2 className="text-pd-ink mt-8 mb-3 text-base font-semibold">
                        {isFinished ? 'Historique des prix' : 'Historique des coûts de référence'}
                    </h2>
                    <DataTable
                        columns={historyColumns}
                        rows={product.price_history.map((h, i) => ({ ...h, key: `${i}` }))}
                        rowKey={(h) => h.key}
                        empty="Aucun historique."
                    />
                </>
            )}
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
    const { data, setData, post, processing, errors, transform } = useForm({
        _method: 'put',
        version: product.version,
        name: product.name,
        description: product.description ?? '',
        category_id: product.category_id ?? '',
        purchase_unit_id: product.purchase_unit_id ?? '',
        packaging_name: '',
        packaging_quantity: '',
        minimum: product.minimum,
        is_perishable: product.is_perishable,
        shelf_life_days: product.shelf_life_days === null ? '' : String(product.shelf_life_days),
        is_flour: product.is_flour,
        photo: null as File | null,
        format: product.type === 'finished' ? (product.format ?? '') : '',
        unit_weight_grams: product.type === 'finished' ? (product.unit_weight_grams ?? '') : '',
        recipe_code: product.type === 'finished' ? (product.recipe_code ?? '') : '',
        locations: product.locations,
        main_location: product.main_location,
    });
    const formErrors = errors as Record<string, string | undefined>;
    // Nom pour lequel le serveur a signalé un article proche : le renvoyer tel quel vaut confirmation.
    const [warnedName, setWarnedName] = useState<string | null>(null);
    const similar = warnedName === data.name ? formErrors.similar : undefined;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform((d) => ({ ...sheetPayload(d), confirm_similar: similar ? 1 : 0 }) as unknown as typeof d);
        // Un fichier ne passe qu'en POST ; _method=put désigne la modification.
        post(route('admin.products.update', product.id), {
            preserveScroll: true,
            forceFormData: true,
            onError: (e) => setWarnedName('similar' in e ? data.name : null),
        });
    };

    return (
        <Card title="Fiche produit">
            {product.has_photo && (
                <img
                    src={route('admin.products.photo', { product: product.id, v: product.version })}
                    alt={product.name}
                    className="border-pd-line mb-5 max-h-48 rounded-[10px] border object-contain"
                />
            )}
            <form onSubmit={submit} className="grid gap-5">
                <OnlineFieldset disabled={!canEdit}>
                    <ProductSheetFields
                        type={product.type}
                        data={data}
                        set={(key, value) => setData((d) => ({ ...d, [key]: value }))}
                        errors={formErrors}
                        stockUnit={units.find((u) => u.code === product.stock_unit)}
                        units={units}
                        categories={categories}
                        recipes={recipes}
                    />
                    <SimilarProductNotice message={similar} />
                </OnlineFieldset>
                {canEdit && (
                    <div>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                {similar ? 'Enregistrer quand même' : 'Enregistrer'}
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
                    <dd className="text-2xl font-bold tabular-nums">{product.retail_price == null ? '—' : formatFcfa(product.retail_price)}</dd>
                </div>
                <div>
                    <dt className="text-pd-muted text-[13px] font-medium">Prix gros</dt>
                    <dd className="text-2xl font-bold tabular-nums">{product.wholesale_price == null ? '—' : formatFcfa(product.wholesale_price)}</dd>
                </div>
                <div className="col-span-2">
                    <dt className="text-pd-muted text-[13px] font-medium">Coût de revient théorique</dt>
                    <dd className="text-[15px] font-semibold tabular-nums">
                        {product.cost == null ? 'Non calculé (pas de fiche technique)' : formatFcfa(product.cost)}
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
            <p className="text-2xl font-bold tabular-nums">{product.reference_cost == null ? '—' : formatFcfa(product.reference_cost)}</p>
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

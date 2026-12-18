import { ProductDialog, type ProductType } from '@/components/admin/product-form';
import { ProductRemovalDialog } from '@/components/admin/product-removal';
import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { CostHeader } from '@/shared/cost-header';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { FilterTabs } from '@/shared/filter-tabs';
import { Field, NativeSelect } from '@/shared/form';
import { formatFcfa, formatUnits } from '@/shared/format';
import { STOCK_LOCATIONS } from '@/shared/locations';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type Tone } from '@/shared/tone';
import { type SharedData } from '@/types';
import { type CatalogAbilities, type Category, type FinishedProduct, type RawMaterial, type RecipeSummary, type Unit } from '@/types/catalog';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArchiveRestore, Package, Plus, Trash2, Wheat } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Props {
    tab: 'finished' | 'raw';
    products: FinishedProduct[];
    materials: RawMaterial[];
    categories: Category[];
    units: Unit[];
    recipes: RecipeSummary[];
    can: CatalogAbilities;
}

type Article = FinishedProduct | RawMaterial;

type ActiveFilter = 'active' | 'archived';

const activeTone = (row: Article): Tone => (row.is_active ? 'success' : 'danger');

function activeTabs(rows: Article[]): { value: ActiveFilter; label: string; count: number }[] {
    const active = rows.filter((r) => r.is_active).length;

    return [
        { value: 'active', label: 'Actifs', count: active },
        { value: 'archived', label: 'Archivés', count: rows.length - active },
    ];
}

function byActive<T extends Article>(rows: T[], filter: ActiveFilter): T[] {
    return rows.filter((r) => r.is_active === (filter === 'active'));
}

const money = (amount: number | null | undefined) => (amount == null ? <span className="text-pd-muted">—</span> : formatFcfa(amount));

/** Colonnes en FCFA : direction seulement (le serveur n'envoie pas ces champs aux autres). */
const MONEY_COLUMNS = ['retail', 'wholesale', 'cost'];

const productColumns = (canOpenRecipe: boolean): Column<FinishedProduct>[] => [
    { key: 'sku', header: 'Code', cell: (p) => <span className="font-medium whitespace-nowrap">{p.sku}</span> },
    {
        key: 'name',
        header: 'Produit',
        cell: (p) => (
            <Link href={route('admin.products.show', p.id)} className="text-pd-ink hover:text-pd-accent-strong font-medium">
                {p.name}
                {!p.is_active && <Badge className="ml-2">Archivé</Badge>}
            </Link>
        ),
    },
    { key: 'category', header: 'Catégorie', cell: (p) => p.category ?? '—' },
    { key: 'format', header: 'Format', cell: (p) => <span className="whitespace-nowrap">{p.format ?? '—'}</span> },
    {
        key: 'retail',
        header: 'Prix détail',
        align: 'right',
        cell: (p) => <span className="whitespace-nowrap tabular-nums">{money(p.retail_price)}</span>,
    },
    {
        key: 'wholesale',
        header: 'Prix gros',
        align: 'right',
        cell: (p) => <span className="whitespace-nowrap tabular-nums">{money(p.wholesale_price)}</span>,
    },
    {
        key: 'recipe',
        header: 'Recette',
        cell: (p) =>
            p.recipe_code && !canOpenRecipe ? (
                p.recipe_label
            ) : p.recipe_code ? (
                <Link href={route('admin.recipes.show', p.recipe_code)} className="text-pd-accent hover:text-pd-accent-strong font-semibold">
                    {p.recipe_label}
                </Link>
            ) : (
                <span className="text-pd-muted">—</span>
            ),
    },
    { key: 'cost', header: <CostHeader />, align: 'right', cell: (p) => <span className="whitespace-nowrap tabular-nums">{money(p.cost)}</span> },
];

const materialColumns: Column<RawMaterial>[] = [
    { key: 'sku', header: 'Code', cell: (m) => <span className="font-medium whitespace-nowrap">{m.sku}</span> },
    {
        key: 'name',
        header: 'Matière',
        cell: (m) => (
            <Link href={route('admin.products.show', m.id)} className="text-pd-ink hover:text-pd-accent-strong font-medium">
                {m.name}
                {!m.is_active && <Badge className="ml-2">Archivé</Badge>}
            </Link>
        ),
    },
    { key: 'stock_unit', header: 'Unité de stock', cell: (m) => m.stock_unit_label },
    {
        key: 'purchase_unit',
        header: 'Unité d’achat',
        cell: (m) =>
            m.purchase_unit_label ? (
                <span>
                    {m.purchase_unit_label}
                    {m.purchase_factor && (
                        <span className="text-pd-muted block text-xs">
                            = {formatUnits(m.purchase_factor, m.stock_unit_short, m.stock_unit_plural)}
                        </span>
                    )}
                </span>
            ) : (
                '—'
            ),
    },
    {
        key: 'minimum',
        header: 'Minimum',
        align: 'right',
        cell: (m) => (
            <span className="whitespace-nowrap tabular-nums">
                {m.minimum_purchase && m.purchase_unit_short && m.purchase_unit_plural
                    ? formatUnits(m.minimum_purchase, m.purchase_unit_short, m.purchase_unit_plural)
                    : formatUnits(m.minimum, m.stock_unit_short, m.stock_unit_plural)}
                {m.minimum_purchase && (
                    <span className="text-pd-muted block text-xs">{formatUnits(m.minimum, m.stock_unit_short, m.stock_unit_plural)}</span>
                )}
            </span>
        ),
    },
    {
        key: 'cost',
        header: 'Coût de référence',
        align: 'right',
        cell: (m) => (
            <span className="whitespace-nowrap tabular-nums">
                {money(m.reference_cost)}
                {m.reference_cost != null && m.purchase_unit_short && (
                    <span className="text-pd-muted block text-xs">par {m.purchase_unit_short}</span>
                )}
            </span>
        ),
    },
];

export default function ProductsIndex({ tab, products, materials, categories, units, recipes, can }: Props) {
    const [creating, setCreating] = useState<ProductType | null>(null);
    const [removing, setRemoving] = useState<Article | null>(null);
    const [restoring, setRestoring] = useState<string | null>(null);
    const { errors } = usePage<SharedData>().props;
    const restore = (article: Article) =>
        router.post(
            route('admin.products.restore', article.id),
            {},
            { preserveScroll: true, onStart: () => setRestoring(article.id), onFinish: () => setRestoring(null) },
        );
    const actions = <T extends Article>(): Column<T> => ({
        key: 'actions',
        header: <span className="sr-only">Actions</span>,
        align: 'right',
        cell: (article) => (
            <div className="flex justify-end gap-2">
                {can.restore && !article.is_active && (
                    <OnlineOnly>
                        <Button variant="outline" size="sm" disabled={restoring === article.id} onClick={() => restore(article)}>
                            <ArchiveRestore className="size-4" /> Réactiver
                        </Button>
                    </OnlineOnly>
                )}
                {can.delete && (
                    <OnlineOnly>
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label={`Supprimer ${article.sku} · ${article.name}`}
                            title="Supprimer"
                            onClick={() => setRemoving(article)}
                        >
                            <Trash2 className="size-4" />
                        </Button>
                    </OnlineOnly>
                )}
            </div>
        ),
    });
    const visible = <T extends Article>(columns: Column<T>[]) => [
        ...columns.filter((c) => can.view_values || !MONEY_COLUMNS.includes(c.key)),
        ...(can.delete || can.restore ? [actions<T>()] : []),
    ];
    const [categoryOpen, setCategoryOpen] = useState(false);
    const [activeFilter, setActiveFilter] = useState<ActiveFilter>('active');
    const filtered = (all: number) => (all === 0 ? null : 'Aucun élément dans cet état.');

    return (
        <AppLayout title="Produits & tarifs">
            <PageHeader
                icon={SCREEN_ICONS.products}
                title={can.view_values ? 'Produits, recettes et tarifs' : 'Produits'}
                subtitle={
                    can.view_values
                        ? 'Grilles détail / gros — historique daté, prix gérés par la Direction uniquement'
                        : 'Produits finis et matières premières'
                }
                actions={
                    <>
                        {can.category && (
                            <OnlineOnly>
                                <Button variant="outline" onClick={() => setCategoryOpen(true)}>
                                    <Plus className="size-4" /> Catégorie
                                </Button>
                            </OnlineOnly>
                        )}
                        {can.recipe && (
                            <OnlineOnly>
                                <Button variant="outline" asChild>
                                    <Link href={route('admin.recipes.create')}>
                                        <Plus className="size-4" /> Fiche technique
                                    </Link>
                                </Button>
                            </OnlineOnly>
                        )}
                        {can.create && (
                            <OnlineOnly>
                                <Button onClick={() => setCreating('finished')}>
                                    <Plus className="size-4" /> Produit fini
                                </Button>
                            </OnlineOnly>
                        )}
                        {can.create && (
                            <OnlineOnly>
                                <Button onClick={() => setCreating('raw')}>
                                    <Plus className="size-4" /> Matière première
                                </Button>
                            </OnlineOnly>
                        )}
                    </>
                }
            />

            <SegmentedControl
                label="Catalogue"
                className="mb-4"
                options={[
                    { value: 'finished', label: `Produits finis (${products.filter((p) => p.is_active).length})` },
                    { value: 'raw', label: `Matières premières (${materials.filter((m) => m.is_active).length})` },
                ]}
                value={tab}
                onChange={(value) =>
                    router.get(route('admin.products.index'), value === 'raw' ? { tab: 'raw' } : {}, { preserveState: true, replace: true })
                }
            />

            {can.restore && (
                <FilterTabs
                    label="Filtrer par état"
                    options={activeTabs(tab === 'finished' ? products : materials)}
                    value={activeFilter}
                    onChange={setActiveFilter}
                />
            )}
            {errors.action && !removing && !creating && !categoryOpen && (
                <div className="mb-4">
                    <FormError>{errors.action}</FormError>
                </div>
            )}
            {tab === 'finished' ? (
                <DataTable
                    columns={visible(productColumns(can.view_recipe))}
                    rows={byActive(products, activeFilter)}
                    rowKey={(p) => p.id}
                    rowTone={activeTone}
                    empty={<EmptyState icon={Package}>{filtered(products.length) ?? 'Aucun produit fini pour le moment.'}</EmptyState>}
                />
            ) : (
                <DataTable
                    columns={visible(materialColumns)}
                    rows={byActive(materials, activeFilter)}
                    rowKey={(m) => m.id}
                    rowTone={activeTone}
                    empty={<EmptyState icon={Wheat}>{filtered(materials.length) ?? 'Aucune matière première pour le moment.'}</EmptyState>}
                />
            )}

            {tab === 'finished' && can.view_values && (
                <p className="text-pd-muted mt-3 text-xs">
                    Coût de revient théorique : matières de la fiche technique × coût de référence, divisé par les pièces attendues ({recipes.length}{' '}
                    fiches techniques, {categories.filter((c) => c.kind === 'finished').length} catégories).
                </p>
            )}

            {creating && (
                <ProductDialog
                    type={creating}
                    units={units}
                    categories={categories}
                    recipes={recipes}
                    canPrice={can.price}
                    onClose={() => setCreating(null)}
                />
            )}
            {removing && <ProductRemovalDialog product={removing} onClose={() => setRemoving(null)} />}
            {categoryOpen && <CategoryDialog kind={tab} onClose={() => setCategoryOpen(false)} />}
        </AppLayout>
    );
}

function CategoryDialog({ kind, onClose }: { kind: ProductType; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        kind,
        production_line: 'pastry',
        locations: ['bakery_pastry'] as string[],
    });
    const formErrors = errors as Partial<Record<'name' | 'locations' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('admin.categories.store'), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{kind === 'finished' ? 'Nouvelle catégorie de produits finis' : 'Nouvelle catégorie de matières'}</DialogTitle>
                        <DialogDescription>Disponible immédiatement. Le code est attribué automatiquement.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        {formErrors.action && <p className="text-pd-danger text-sm font-medium">{formErrors.action}</p>}
                        <Field id="category-name" label="Nom" error={formErrors.name}>
                            <Input id="category-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required maxLength={100} />
                        </Field>
                        {kind === 'finished' && (
                            <Field id="category-line" label="Atelier de fabrication">
                                <NativeSelect
                                    id="category-line"
                                    value={data.production_line}
                                    onChange={(e) =>
                                        setData((d) => ({
                                            ...d,
                                            production_line: e.target.value,
                                            locations: [e.target.value === 'dairy' ? 'dairy' : 'bakery_pastry'],
                                        }))
                                    }
                                >
                                    <option value="bakery">Atelier boulangerie</option>
                                    <option value="pastry">Atelier pâtisserie</option>
                                    <option value="dairy">Atelier yaourts et glaces</option>
                                </NativeSelect>
                            </Field>
                        )}
                        <fieldset className="grid gap-2">
                            <legend className="text-pd-neutral mb-2 text-[13px] font-medium">Emplacements proposés à la création d’un article</legend>
                            {STOCK_LOCATIONS.map((l) => (
                                <label key={l.value} className="flex items-center gap-2.5 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={data.locations.includes(l.value)}
                                        onChange={(e) =>
                                            setData(
                                                'locations',
                                                STOCK_LOCATIONS.map((o) => o.value as string).filter((o) =>
                                                    o === l.value ? e.target.checked : data.locations.includes(o),
                                                ),
                                            )
                                        }
                                        className="accent-pd-accent size-4"
                                    />
                                    {l.label}
                                </label>
                            ))}
                            {formErrors.locations && <p className="text-pd-danger text-xs font-medium">{formErrors.locations}</p>}
                        </fieldset>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                Ajouter
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { CostHeader } from '@/shared/cost-header';
import { type Column, DataTable } from '@/shared/data-table';
import { Field } from '@/shared/form';
import { formatFcfa, formatUnits } from '@/shared/format';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type CatalogAbilities, type Category, type FinishedProduct, type RawMaterial, type RecipeSummary } from '@/types/catalog';
import { Link, router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Props {
    tab: 'finished' | 'raw';
    products: FinishedProduct[];
    materials: RawMaterial[];
    categories: Category[];
    recipes: RecipeSummary[];
    can: CatalogAbilities;
}

const money = (amount: number | null) => (amount === null ? <span className="text-pd-muted">—</span> : formatFcfa(amount));

const productColumns: Column<FinishedProduct>[] = [
    { key: 'sku', header: 'Code', cell: (p) => <span className="font-medium whitespace-nowrap">{p.sku}</span> },
    {
        key: 'name',
        header: 'Produit',
        cell: (p) => (
            <Link href={route('admin.products.show', p.id)} className="text-pd-ink hover:text-pd-accent-strong font-medium">
                {p.name}
                {!p.is_active && <Badge className="ml-2">Inactif</Badge>}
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
            p.recipe_code ? (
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
                {m.reference_cost !== null && m.purchase_unit_short && (
                    <span className="text-pd-muted block text-xs">par {m.purchase_unit_short}</span>
                )}
            </span>
        ),
    },
];

export default function ProductsIndex({ tab, products, materials, categories, recipes, can }: Props) {
    const [categoryOpen, setCategoryOpen] = useState(false);

    return (
        <AppLayout title="Produits & tarifs">
            <PageHeader
                title="Produits, recettes et tarifs"
                subtitle="Grilles détail / gros — historique daté, prix gérés par la Direction uniquement"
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
                                <Button asChild>
                                    <Link href={route('admin.recipes.create')}>
                                        <Plus className="size-4" /> Fiche technique
                                    </Link>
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
                    { value: 'finished', label: `Produits finis (${products.length})` },
                    { value: 'raw', label: `Matières premières (${materials.length})` },
                ]}
                value={tab}
                onChange={(value) =>
                    router.get(route('admin.products.index'), value === 'raw' ? { tab: 'raw' } : {}, { preserveState: true, replace: true })
                }
            />

            {tab === 'finished' ? (
                <DataTable columns={productColumns} rows={products} rowKey={(p) => p.id} empty="Aucun produit fini." />
            ) : (
                <DataTable columns={materialColumns} rows={materials} rowKey={(m) => m.id} empty="Aucune matière première." />
            )}

            {tab === 'finished' && (
                <p className="text-pd-muted mt-3 text-xs">
                    Coût de revient théorique : matières de la fiche technique × coût de référence, divisé par les pièces attendues ({recipes.length}{' '}
                    fiches techniques, {categories.filter((c) => c.kind === 'finished').length} catégories).
                </p>
            )}

            {categoryOpen && <CategoryDialog onClose={() => setCategoryOpen(false)} />}
        </AppLayout>
    );
}

function CategoryDialog({ onClose }: { onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({ name: '' });
    const formErrors = errors as Partial<Record<'name' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('admin.categories.store'), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Nouvelle catégorie de produits</DialogTitle>
                        <DialogDescription>Disponible immédiatement pour classer les produits finis.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        {formErrors.action && <p className="text-pd-danger text-sm font-medium">{formErrors.action}</p>}
                        <Field id="category-name" label="Nom" error={formErrors.name}>
                            <Input id="category-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required maxLength={100} />
                        </Field>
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

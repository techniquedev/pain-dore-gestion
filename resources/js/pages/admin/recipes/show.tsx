import { SCREEN_ICONS } from '@/components/app/navigation';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { Card } from '@/shared/card';
import { CostHeader } from '@/shared/cost-header';
import { type Column, DataTable } from '@/shared/data-table';
import { NativeSelect } from '@/shared/form';
import { formatDateTime, formatFcfa, formatQuantity } from '@/shared/format';
import { KpiCard } from '@/shared/kpi-card';
import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

interface Line {
    ingredient_id: string;
    sku: string;
    name: string;
    quantity: string;
    unit_id: string;
    unit: string;
    reference_cost?: number | null;
    purchase_unit_label: string | null;
    line_cost?: number | null;
}

interface ProductRow {
    id: string;
    sku: string;
    name: string;
    format: string | null;
    expected_pieces: string | null;
    cost?: number | null;
}

export interface RecipeDetail {
    code: string;
    revision: number;
    is_latest: boolean;
    name: string;
    kind: 'standard' | 'eps';
    batch_label: string;
    dough_weight_grams: string | null;
    expected_pieces: string | null;
    eps: string | null;
    instructions: string | null;
    batch_cost?: number | null;
    lines: Line[];
    products: ProductRow[];
    versions: { revision: number; created_at: string | null; author: string | null }[];
}

const lineColumns: Column<Line>[] = [
    { key: 'sku', header: 'Code', cell: (l) => <span className="font-medium whitespace-nowrap">{l.sku}</span> },
    { key: 'name', header: 'Matière', cell: (l) => l.name },
    {
        key: 'qty',
        header: 'Quantité',
        align: 'right',
        cell: (l) => <span className="tabular-nums">{formatQuantity(l.quantity, l.unit === 'pc' ? 'unités' : l.unit)}</span>,
    },
    {
        key: 'ref',
        header: 'Coût de référence',
        align: 'right',
        cell: (l) =>
            l.reference_cost == null ? (
                <Badge variant="warning">À saisir</Badge>
            ) : (
                <span className="tabular-nums">
                    {formatFcfa(l.reference_cost)}
                    {l.purchase_unit_label && <span className="text-pd-muted block text-xs">{l.purchase_unit_label}</span>}
                </span>
            ),
    },
    {
        key: 'cost',
        header: 'Coût',
        align: 'right',
        cell: (l) => <span className="tabular-nums">{l.line_cost == null ? '—' : formatFcfa(l.line_cost)}</span>,
    },
];

const productColumns: Column<ProductRow>[] = [
    { key: 'sku', header: 'Code', cell: (p) => <span className="font-medium whitespace-nowrap">{p.sku}</span> },
    {
        key: 'name',
        header: 'Produit',
        cell: (p) => (
            <Link href={route('admin.products.show', p.id)} className="hover:text-pd-accent-strong">
                {p.name}
            </Link>
        ),
    },
    { key: 'format', header: 'Format', cell: (p) => p.format ?? '—' },
    {
        key: 'pieces',
        header: 'Pièces attendues',
        align: 'right',
        cell: (p) => <span className="tabular-nums">{p.expected_pieces === null ? '—' : formatQuantity(p.expected_pieces)}</span>,
    },
    {
        key: 'cost',
        header: <CostHeader />,
        align: 'right',
        cell: (p) => <span className="tabular-nums">{p.cost == null ? '—' : formatFcfa(p.cost)}</span>,
    },
];

export default function RecipeShow({ recipe, can }: { recipe: RecipeDetail; can: { manage: boolean; view_values: boolean } }) {
    // Coûts : direction seulement.
    const visible = <T,>(columns: Column<T>[]) => (can.view_values ? columns : columns.filter((c) => c.key !== 'ref' && c.key !== 'cost'));

    return (
        <AppLayout title={`Fiche ${recipe.code}`}>
            <Link href={route('admin.products.index')} className="text-pd-muted hover:text-pd-ink mb-3 inline-flex items-center gap-1.5 text-sm">
                <ArrowLeft className="size-4" /> Produits & tarifs
            </Link>
            <PageHeader
                icon={SCREEN_ICONS.recipes}
                title={`${recipe.code} · ${recipe.name}`}
                subtitle={`Fiche technique ${recipe.kind === 'eps' ? 'EPS (équivalent pain standard, RG-01)' : 'standard'} · par ${recipe.batch_label}`}
                actions={
                    <>
                        <label className="text-pd-muted flex items-center gap-2 text-sm">
                            Version
                            <NativeSelect
                                value={recipe.revision}
                                onChange={(e) =>
                                    router.get(route('admin.recipes.show', recipe.code), { revision: e.target.value }, { preserveScroll: true })
                                }
                                className="w-56"
                            >
                                {recipe.versions.map((v) => (
                                    <option key={v.revision} value={v.revision}>
                                        v{v.revision} · {formatDateTime(v.created_at)}
                                        {v.author ? ` · ${v.author}` : ''}
                                    </option>
                                ))}
                            </NativeSelect>
                        </label>
                        {can.manage && recipe.is_latest && (
                            <OnlineOnly>
                                <Button asChild>
                                    <Link href={route('admin.recipes.edit', recipe.code)}>Nouvelle version</Link>
                                </Button>
                            </OnlineOnly>
                        )}
                    </>
                }
            />

            {!recipe.is_latest && (
                <p className="bg-pd-warning-soft text-pd-warning mb-4 rounded-[10px] px-4 py-2.5 text-sm font-medium">
                    Version archivée (v{recipe.revision}) : consultable, non modifiable. Les coûts sont calculés avec les coûts de référence actuels.
                </p>
            )}

            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <KpiCard label="Unité de production" value={<span className="text-xl whitespace-normal">{recipe.batch_label}</span>} />
                {recipe.kind === 'eps' ? (
                    <KpiCard
                        label="Rendement théorique"
                        value={`${formatQuantity(recipe.eps ?? '0')} EPS`}
                        sub={`${formatQuantity(recipe.dough_weight_grams ?? '0', 'g')} de pâte ÷ 146 g (minimum 400)`}
                    />
                ) : (
                    <KpiCard label="Pièces attendues" value={formatQuantity(recipe.expected_pieces ?? '0')} sub="par unité de production" />
                )}
                {can.view_values && (
                    <KpiCard
                        label="Coût matières"
                        value={recipe.batch_cost == null ? '—' : formatFcfa(recipe.batch_cost)}
                        sub="par unité de production"
                    />
                )}
            </div>

            <h2 className="text-pd-ink mb-3 text-base font-semibold">Matières</h2>
            <DataTable columns={visible(lineColumns)} rows={recipe.lines} rowKey={(l) => l.ingredient_id} />

            <h2 className="text-pd-ink mt-8 mb-3 text-base font-semibold">Produits fabriqués avec cette fiche</h2>
            <DataTable columns={visible(productColumns)} rows={recipe.products} rowKey={(p) => p.id} empty="Aucun produit n’utilise cette fiche." />
            {recipe.kind === 'eps' && (
                <p className="text-pd-muted mt-2 text-xs">
                    Pièces attendues = poids de pâte ÷ grammage du produit
                    {can.view_values && ' ; coût de revient = coût matières × grammage ÷ poids de pâte'}.
                </p>
            )}

            {recipe.instructions && (
                <Card title="Instructions" className="mt-8">
                    <p className="text-sm whitespace-pre-line">{recipe.instructions}</p>
                </Card>
            )}
        </AppLayout>
    );
}

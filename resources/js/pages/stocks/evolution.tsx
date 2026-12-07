import { SCREEN_ICONS } from '@/components/app/navigation';
import { EvolutionChart } from '@/components/stock/evolution-chart';
import { ProductOptions } from '@/components/stock/product-options';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { NativeSelect } from '@/shared/form';
import { formatFcfa, formatUnits } from '@/shared/format';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type ProductOption, type SiteOption, type Warehouse } from '@/types/stock';
import { router } from '@inertiajs/react';
import { LineChart } from 'lucide-react';

type Measure = 'opening' | 'entries' | 'exits' | 'closing';
/** Vue d'un site seulement, selon les droits. */
type DeliveryMeasure = 'received' | 'sent';

interface Month extends Record<Measure, string>, Partial<Record<DeliveryMeasure, string>> {
    month: string;
    /** Montants en FCFA, direction seulement. */
    values?: (Record<Measure, number> & Partial<Record<DeliveryMeasure, number>>) | null;
}

interface Filters {
    type: 'raw' | 'finished';
    product: string | null;
    site: string | null;
    warehouse: string | null;
}

interface Props {
    filters: Filters;
    products: ProductOption[];
    sites: SiteOption[];
    warehouses: Warehouse[];
    months: Month[];
    can: { view_values: boolean; view_finished: boolean };
}

const MEASURES: [Measure | DeliveryMeasure, string][] = [
    ['opening', 'Stock début'],
    ['entries', 'Entrées'],
    ['received', 'Reçu du magasin central'],
    ['exits', 'Sorties'],
    ['sent', 'Envoyé aux boutiques'],
    ['closing', 'Stock fin'],
];

/** « 2026-12 » → « déc. 2026 ». */
function monthLabel(month: string): string {
    const [year, m] = month.split('-').map(Number);

    return new Intl.DateTimeFormat('fr-FR', { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(year, m - 1, 1)));
}

export default function Evolution({ filters, products, sites, warehouses, months, can }: Props) {
    const product = products.find((p) => p.id === filters.product);
    const quantity = (q: string) => (product ? formatUnits(q, product.stock_unit_short, product.stock_unit_plural) : q);
    const visit = (patch: Partial<Filters>) =>
        router.get(route('stocks.evolution'), Object.fromEntries(Object.entries({ ...filters, ...patch }).filter(([, v]) => v)), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

    const measures = MEASURES.filter(([key]) => months.some((m) => m[key] !== undefined));
    const columns: Column<Month>[] = [
        { key: 'month', header: 'Mois', cell: (m) => <span className="font-medium whitespace-nowrap">{monthLabel(m.month)}</span> },
        ...measures.map(
            ([key, header]): Column<Month> => ({
                key,
                header,
                align: 'right',
                cell: (m) => (
                    <span className="whitespace-nowrap tabular-nums">
                        {quantity(m[key] ?? '0')}
                        {can.view_values && m.values && <span className="text-pd-muted block text-xs">{formatFcfa(m.values[key] ?? 0)}</span>}
                    </span>
                ),
            }),
        ),
    ];

    return (
        <AppLayout title="Évolution">
            <PageHeader
                icon={SCREEN_ICONS.evolution}
                title="Évolution des stocks"
                subtitle="Par produit et par mois, calculée depuis les mouvements"
            />
            {can.view_finished && (
                <SegmentedControl
                    label="Type de produits"
                    className="mb-4"
                    options={[
                        { value: 'raw', label: 'Matières premières' },
                        { value: 'finished', label: 'Produits finis' },
                    ]}
                    value={filters.type}
                    onChange={(type) => visit({ type, product: null })}
                />
            )}
            <div className="mb-5 flex flex-wrap items-end gap-3">
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Produit
                    <NativeSelect value={filters.product ?? ''} onChange={(e) => visit({ product: e.target.value })} className="w-72">
                        <ProductOptions products={products} />
                    </NativeSelect>
                </label>
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Site
                    <NativeSelect
                        value={filters.site ?? ''}
                        onChange={(e) => visit({ site: e.target.value || null, warehouse: null })}
                        className="w-56"
                    >
                        <option value="">Tous</option>
                        {sites.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.code} · {s.name}
                            </option>
                        ))}
                    </NativeSelect>
                </label>
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Emplacement
                    <NativeSelect value={filters.warehouse ?? ''} onChange={(e) => visit({ warehouse: e.target.value || null })} className="w-72">
                        <option value="">Tous</option>
                        {warehouses.map((w) => (
                            <option key={w.id} value={w.id}>
                                {w.code} · {w.name}
                            </option>
                        ))}
                    </NativeSelect>
                </label>
            </div>

            {product && months.length > 0 && (
                <Card title={`${product.sku} · ${product.name} — stock en fin de mois (${product.stock_unit_plural})`} className="mb-5">
                    <EvolutionChart
                        points={months.map((m) => ({
                            label: monthLabel(m.month),
                            value: Number(m.closing),
                            text: quantity(m.closing),
                            detail: measures
                                .filter(([key]) => key !== 'opening' && key !== 'closing')
                                .map(([key, label]) => `${label} ${quantity(m[key] ?? '0')}`)
                                .join(' · '),
                        }))}
                    />
                </Card>
            )}
            <DataTable
                columns={columns}
                rows={[...months].reverse()}
                rowKey={(m) => m.month}
                empty={<EmptyState icon={LineChart}>Aucun mouvement pour ce produit dans ce périmètre.</EmptyState>}
            />
            {can.view_values && months.some((m) => m.values) && (
                <p className="text-pd-muted mt-3 text-xs">Montants de chaque mois au coût de référence en vigueur à la fin du mois.</p>
            )}
        </AppLayout>
    );
}

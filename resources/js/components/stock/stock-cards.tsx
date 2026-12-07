import { formatFcfa, formatUnits } from '@/shared/format';
import { KpiCard } from '@/shared/kpi-card';
import { type StockAlert, type StockOverviewData } from '@/types/stock';

/** Quantité en unités d'achat si la matière en a une (« 3 cartons »), sinon en unité de stock. */
export function quantityLabel(m: StockAlert, which: 'stock' | 'minimum'): string {
    const purchase = which === 'stock' ? m.stock_purchase : m.minimum_purchase;
    if (purchase !== null && m.purchase_unit_short && m.purchase_unit_plural && m.scope === 'central') {
        return formatUnits(purchase, m.purchase_unit_short, m.purchase_unit_plural);
    }

    return formatUnits(which === 'stock' ? m.stock : m.minimum, m.stock_unit_short, m.stock_unit_plural);
}

/**
 * Les deux cartes de l'écran Magasin & stocks (aussi sur l'accueil des magasiniers).
 * « scope » précise le périmètre compté par « Références sous le minimum » (ex. « tous sites »).
 */
export function StockCards({
    overview,
    scope,
    finished = false,
}: {
    overview: Pick<StockOverviewData, 'value' | 'below' | 'below_count'>;
    scope?: string;
    finished?: boolean;
}) {
    const first = overview.below.slice(0, 4);

    return (
        <div className="grid gap-4 md:grid-cols-2">
            {overview.value !== undefined && (
                <KpiCard
                    label={finished ? 'Valeur du stock de produits finis' : 'Valeur du stock matières'}
                    value={formatFcfa(overview.value)}
                    sub={
                        finished
                            ? 'Valorisée au coût de revient théorique'
                            : 'Valorisée au coût de référence (prix moyen pondéré à partir des achats, S6)'
                    }
                />
            )}
            <KpiCard
                label={scope ? `Références sous le minimum — ${scope}` : 'Références sous le minimum'}
                value={overview.below_count}
                sub={
                    first.length === 0 ? (
                        'Aucune référence sous son minimum.'
                    ) : (
                        <ul>
                            {first.map((a) => (
                                <li key={`${a.location}-${a.product_id}`}>
                                    Réappro : <span className="text-pd-ink font-medium">{a.name}</span> — {a.location} ({quantityLabel(a, 'stock')} /
                                    min {quantityLabel(a, 'minimum')})
                                </li>
                            ))}
                            {overview.below.length > first.length && <li>et {overview.below.length - first.length} autre(s)…</li>}
                        </ul>
                    )
                }
            />
        </div>
    );
}

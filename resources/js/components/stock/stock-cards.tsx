import { Card } from '@/shared/card';
import { formatFcfa, formatUnits } from '@/shared/format';
import { type StockAlert, type StockOverviewData, siteLabel } from '@/types/stock';

/** Quantité en unités d'achat si la matière en a une (« 3 cartons »), sinon en unité de stock. */
export function quantityLabel(m: StockAlert, which: 'stock' | 'minimum'): string {
    const purchase = which === 'stock' ? m.stock_purchase : m.minimum_purchase;
    if (purchase !== null && m.purchase_unit_short && m.purchase_unit_plural && m.scope === 'central') {
        return formatUnits(purchase, m.purchase_unit_short, m.purchase_unit_plural);
    }

    return formatUnits(which === 'stock' ? m.stock : m.minimum, m.stock_unit_short, m.stock_unit_plural);
}

/** Les deux cartes de l'écran Magasin & stocks (aussi sur l'accueil des magasiniers). */
export function StockCards({ overview }: { overview: Pick<StockOverviewData, 'value' | 'below' | 'below_count'> }) {
    const first = overview.below.slice(0, 4);

    return (
        <div className="grid gap-4 md:grid-cols-2">
            <Card className="flex flex-col gap-1">
                <span className="text-[13px] font-medium text-pd-muted">Valeur du stock matières</span>
                <span className="text-[30px] leading-tight font-bold text-pd-ink tabular-nums">{formatFcfa(overview.value)}</span>
                <span className="text-[13px] text-pd-muted">Valorisée au coût de référence (prix moyen pondéré à partir des achats, S6)</span>
            </Card>
            <Card className="flex flex-col gap-1">
                <span className="text-[13px] font-medium text-pd-muted">Références sous le minimum</span>
                <span className="text-[30px] leading-tight font-bold text-pd-ink tabular-nums">{overview.below_count}</span>
                {first.length === 0 ? (
                    <span className="text-[13px] text-pd-muted">Aucune matière sous son minimum.</span>
                ) : (
                    <ul className="text-[13px] text-pd-muted">
                        {first.map((a) => (
                            <li key={`${a.location}-${a.product_id}`}>
                                Réappro : <span className="font-medium text-pd-ink">{a.name}</span> — {siteLabel(a.location)} ({quantityLabel(a, 'stock')} / min{' '}
                                {quantityLabel(a, 'minimum')})
                            </li>
                        ))}
                        {overview.below.length > first.length && <li>et {overview.below.length - first.length} autre(s)…</li>}
                    </ul>
                )}
            </Card>
        </div>
    );
}

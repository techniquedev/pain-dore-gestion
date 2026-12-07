import { type ProductOption } from '@/types/stock';

/** Options d'une liste de produits, groupées : matières premières, puis produits finis. */
export function ProductOptions({ products }: { products: ProductOption[] }) {
    const groups = [
        { label: 'Matières premières', items: products.filter((p) => p.type === 'raw') },
        { label: 'Produits finis', items: products.filter((p) => p.type === 'finished') },
    ];

    return groups
        .filter((g) => g.items.length > 0)
        .map((g) => (
            <optgroup key={g.label} label={g.label}>
                {g.items.map((p) => (
                    <option key={p.id} value={p.id}>
                        {p.sku} · {p.name}
                    </option>
                ))}
            </optgroup>
        ));
}

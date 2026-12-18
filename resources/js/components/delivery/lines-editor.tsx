import { LOT_HINT, LotSelect } from '@/components/stock/lot-select';
import { ProductOptions } from '@/components/stock/product-options';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/shared/form';
import { locationLabel } from '@/shared/locations';
import { type LotOption, type ProductOption } from '@/types/stock';
import { Plus, Trash2 } from 'lucide-react';

export type EditableLine = { product_id: string; quantity: string; unit: 'stock' | 'purchase'; lot_id?: string; location?: string };

interface Props {
    lines: EditableLine[];
    products: ProductOption[];
    errors: Record<string, string | undefined>;
    onChange: (lines: EditableLine[]) => void;
    label?: string;
    /** Sortie vers un atelier : lots du lieu de départ, par produit. */
    lots?: Partial<Record<string, LotOption[]>>;
    /** Livraison, mise en rayon : emplacement d'arrivée par article, parmi ceux de sa fiche ; le principal par défaut. */
    chooseLocation?: boolean;
    /** Déplacement : emplacement de départ, absent des arrivées proposées. */
    excludeLocation?: string;
}

/** Articles et quantités d'un bon (livraison : création et modification ; sortie vers un atelier ; mise en rayon). */
export function LinesEditor({
    lines,
    products,
    errors,
    onChange,
    label = 'Articles et quantités demandées',
    lots,
    chooseLocation = false,
    excludeLocation,
}: Props) {
    const locationsOf = (product?: ProductOption) => product?.locations.filter((l) => l !== excludeLocation) ?? [];
    const defaultLocation = (product?: ProductOption) =>
        locationsOf(product).find((l) => l === product?.main_location) ?? locationsOf(product)[0] ?? '';
    const setLine = (i: number, patch: Partial<EditableLine>) => onChange(lines.map((l, j) => (j === i ? { ...l, ...patch } : l)));

    return (
        <div className="grid gap-3">
            <span className="text-pd-neutral text-[13px] font-medium">{label}</span>
            {lines.map((line, i) => {
                const product = products.find((p) => p.id === line.product_id);
                const error =
                    errors[`lines.${i}.product_id`] ??
                    errors[`lines.${i}.quantity`] ??
                    errors[`lines.${i}.unit`] ??
                    errors[`lines.${i}.lot_id`] ??
                    errors[`lines.${i}.location`] ??
                    (product && chooseLocation && locationsOf(product).length === 0
                        ? `${product.name} n’a pas d’autre emplacement autorisé (voir la fiche produit).`
                        : undefined);

                return (
                    <div key={i} className="grid gap-2">
                        <div className="grid items-start gap-2 sm:grid-cols-[1fr_7rem_11rem_auto]">
                            <NativeSelect
                                aria-label={`Article ligne ${i + 1}`}
                                required
                                value={line.product_id}
                                onChange={(e) =>
                                    setLine(i, {
                                        product_id: e.target.value,
                                        unit: 'stock',
                                        lot_id: '',
                                        ...(chooseLocation ? { location: defaultLocation(products.find((p) => p.id === e.target.value)) } : {}),
                                    })
                                }
                            >
                                <option value="">Article…</option>
                                <ProductOptions products={products} />
                            </NativeSelect>
                            <Input
                                aria-label={`Quantité ligne ${i + 1}`}
                                inputMode="decimal"
                                placeholder="Quantité"
                                required
                                value={line.quantity}
                                onChange={(e) => setLine(i, { quantity: e.target.value })}
                            />
                            <NativeSelect
                                aria-label={`Unité ligne ${i + 1}`}
                                value={line.unit}
                                onChange={(e) => setLine(i, { unit: e.target.value as EditableLine['unit'] })}
                            >
                                <option value="stock">{product ? product.stock_unit_plural : 'Unité de stock'}</option>
                                {product?.purchase_unit_label && <option value="purchase">{product.purchase_unit_label}</option>}
                            </NativeSelect>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={`Retirer la ligne ${i + 1}`}
                                disabled={lines.length === 1}
                                onClick={() => onChange(lines.filter((_, j) => j !== i))}
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        </div>
                        {product && chooseLocation && (
                            <label className="text-pd-muted flex flex-wrap items-center gap-2 text-[13px]">
                                Emplacement d’arrivée
                                <NativeSelect
                                    aria-label={`Emplacement d’arrivée ligne ${i + 1}`}
                                    className="w-56"
                                    required
                                    value={line.location ?? defaultLocation(product)}
                                    onChange={(e) => setLine(i, { location: e.target.value })}
                                >
                                    {locationsOf(product).map((l) => (
                                        <option key={l} value={l}>
                                            {locationLabel(l)}
                                            {l === product.main_location && ' (principal)'}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </label>
                        )}
                        {product && (
                            <LotSelect
                                lots={lots?.[product.id]}
                                value={line.lot_id ?? ''}
                                onChange={(lot_id) => setLine(i, { lot_id })}
                                label={`Lot ligne ${i + 1}`}
                                unitShort={product.stock_unit_short}
                                unitPlural={product.stock_unit_plural}
                            />
                        )}
                        {error && <p className="text-pd-danger text-xs font-medium">{error}</p>}
                    </div>
                );
            })}
            {lines.some((l) => lots?.[l.product_id]?.length) && <p className="text-pd-muted text-xs">{LOT_HINT}</p>}
            <div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => onChange([...lines, { product_id: '', quantity: '', unit: 'stock' }])}
                >
                    <Plus className="size-4" /> Article
                </Button>
            </div>
        </div>
    );
}

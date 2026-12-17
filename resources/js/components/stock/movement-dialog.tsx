import { LOT_HINT, LotSelect } from '@/components/stock/lot-select';
import { ProductOptions } from '@/components/stock/product-options';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Field, NativeSelect } from '@/shared/form';
import { isAllowedIn, notAllowedText, STOCK_LOCATIONS } from '@/shared/locations';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { SegmentedControl } from '@/shared/segmented-control';
import { type MovementForm } from '@/types/stock';
import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler } from 'react';

type Line = { product_id: string; quantity: string; unit: 'stock' | 'purchase'; lot_id: string };
type Data = { warehouse_id: string; type: MovementForm['types'][number]['value']; reason: string; lines: Line[] };

/** Entrée, sortie, rebut ou ajustement sur un emplacement, en une ou plusieurs lignes (RecordStockMovement). */
export function MovementDialog({ form, onClose }: { form: MovementForm; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm<Data>({
        warehouse_id: form.warehouses[0]?.id ?? '',
        type: form.types[0]?.value ?? 'in',
        reason: '',
        lines: [{ product_id: '', quantity: '', unit: 'stock', lot_id: '' }],
    });
    const formErrors = errors as Record<string, string | undefined>;
    const setLine = (i: number, patch: Partial<Line>) =>
        setData(
            'lines',
            data.lines.map((l, j) => (j === i ? { ...l, ...patch } : l)),
        );
    const lineError = (i: number) =>
        formErrors[`lines.${i}.product_id`] ?? formErrors[`lines.${i}.quantity`] ?? formErrors[`lines.${i}.unit`] ?? formErrors[`lines.${i}.lot_id`];
    const warehouse = form.warehouses.find((w) => w.id === data.warehouse_id);
    // Une entrée seule va d'office à l'emplacement principal du produit, sauf au magasin général ou dans un atelier.
    const selectProduct = (i: number, product_id: string) => {
        const product = form.products.find((p) => p.id === product_id);
        const main =
            product && i === 0 && data.lines.length === 1 && data.type === 'in' && STOCK_LOCATIONS.some((l) => l.value === warehouse?.type)
                ? form.warehouses.find((w) => w.site_id === warehouse?.site_id && w.type === product.main_location)
                : undefined;
        setData({
            ...data,
            warehouse_id: main?.id ?? data.warehouse_id,
            lines: data.lines.map((l, j) => (j === i ? { ...l, product_id, unit: 'stock', lot_id: '' } : l)),
        });
    };
    const lots = data.type === 'out' || data.type === 'scrap' ? form.lots[data.warehouse_id] : undefined;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('stocks.movements.store'), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-w-2xl">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Nouveau mouvement</DialogTitle>
                        <DialogDescription>Le stock d’un emplacement ne peut jamais devenir négatif.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <SegmentedControl
                            label="Type de mouvement"
                            options={form.types}
                            value={data.type}
                            onChange={(type) => setData({ ...data, type, lines: data.lines.map((l) => ({ ...l, lot_id: '' })) })}
                        />

                        <Field id="mv-warehouse" label="Emplacement" error={formErrors.warehouse_id}>
                            <NativeSelect
                                id="mv-warehouse"
                                value={data.warehouse_id}
                                onChange={(e) =>
                                    setData({ ...data, warehouse_id: e.target.value, lines: data.lines.map((l) => ({ ...l, lot_id: '' })) })
                                }
                            >
                                {form.warehouses.map((w) => (
                                    <option key={w.id} value={w.id}>
                                        {w.code} · {w.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>

                        <div className="grid gap-3">
                            <span className="text-pd-neutral text-[13px] font-medium">
                                Lignes{' '}
                                {data.type === 'adjustment' && (
                                    <span className="text-pd-muted font-normal">(quantité signée : -2 pour retirer, 3 pour ajouter)</span>
                                )}
                            </span>
                            {data.lines.map((line, i) => {
                                const material = form.products.find((m) => m.id === line.product_id);

                                return (
                                    <div key={i} className="grid gap-2">
                                        <div className="grid items-start gap-2 sm:grid-cols-[1fr_7rem_11rem_auto]">
                                            <NativeSelect
                                                aria-label={`Produit ligne ${i + 1}`}
                                                value={line.product_id}
                                                onChange={(e) => selectProduct(i, e.target.value)}
                                            >
                                                <option value="">Produit…</option>
                                                <ProductOptions products={form.products} />
                                            </NativeSelect>
                                            <Input
                                                aria-label={`Quantité ligne ${i + 1}`}
                                                inputMode="decimal"
                                                placeholder="Quantité"
                                                value={line.quantity}
                                                onChange={(e) => setLine(i, { quantity: e.target.value })}
                                            />
                                            <NativeSelect
                                                aria-label={`Unité ligne ${i + 1}`}
                                                value={line.unit}
                                                onChange={(e) => setLine(i, { unit: e.target.value as Line['unit'] })}
                                            >
                                                <option value="stock">{material ? material.stock_unit_plural : 'Unité de stock'}</option>
                                                {material?.purchase_unit_label && <option value="purchase">{material.purchase_unit_label}</option>}
                                            </NativeSelect>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Retirer la ligne ${i + 1}`}
                                                disabled={data.lines.length === 1}
                                                onClick={() =>
                                                    setData(
                                                        'lines',
                                                        data.lines.filter((_, j) => j !== i),
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                        {material && (
                                            <LotSelect
                                                lots={lots?.[material.id]}
                                                scrap={data.type === 'scrap'}
                                                value={line.lot_id}
                                                onChange={(lot_id) => setLine(i, { lot_id })}
                                                label={`Lot ligne ${i + 1}`}
                                                unitShort={material.stock_unit_short}
                                                unitPlural={material.stock_unit_plural}
                                            />
                                        )}
                                        {material && data.type === 'in' && warehouse?.type && !isAllowedIn(material, warehouse.type) && (
                                            <p className="text-pd-danger text-xs font-medium">{notAllowedText(material, warehouse.type)}</p>
                                        )}
                                        {lineError(i) && <p className="text-pd-danger text-xs font-medium">{lineError(i)}</p>}
                                    </div>
                                );
                            })}
                            {data.lines.some((l) => lots?.[l.product_id]?.length) && <p className="text-pd-muted text-xs">{LOT_HINT}</p>}
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setData('lines', [...data.lines, { product_id: '', quantity: '', unit: 'stock', lot_id: '' }])}
                                >
                                    <Plus className="size-4" /> Ligne
                                </Button>
                            </div>
                        </div>

                        <Field
                            id="mv-reason"
                            label={data.type === 'adjustment' || data.type === 'scrap' ? 'Motif (obligatoire)' : 'Motif ou référence (facultatif)'}
                            hint={data.type === 'in' ? 'ex. numéro de facture fournisseur' : undefined}
                            error={formErrors.reason}
                        >
                            <Input id="mv-reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} maxLength={240} />
                        </Field>

                        {(formErrors.action || formErrors.lines) && (
                            <p role="alert" className="bg-pd-danger-soft text-pd-danger rounded-[10px] px-4 py-2.5 text-sm font-medium">
                                {formErrors.action ?? formErrors.lines}
                            </p>
                        )}
                    </OnlineFieldset>

                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing || data.warehouse_id === ''}>
                                Enregistrer
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

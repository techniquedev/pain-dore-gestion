import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Field, NativeSelect } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { SegmentedControl } from '@/shared/segmented-control';
import { type MovementForm, siteLabel } from '@/types/stock';
import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler } from 'react';

type Line = { product_id: string; quantity: string; unit: 'stock' | 'purchase' };
type Data = { warehouse_id: string; type: 'in' | 'out' | 'adjustment'; reason: string; lines: Line[] };

/** Entrée, sortie ou ajustement sur un emplacement, en une ou plusieurs lignes (RecordStockMovement). */
export function MovementDialog({ form, onClose }: { form: MovementForm; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm<Data>({
        warehouse_id: form.warehouses[0]?.id ?? '',
        type: form.types[0]?.value ?? 'in',
        reason: '',
        lines: [{ product_id: '', quantity: '', unit: 'stock' }],
    });
    const formErrors = errors as Record<string, string | undefined>;
    const setLine = (i: number, patch: Partial<Line>) =>
        setData(
            'lines',
            data.lines.map((l, j) => (j === i ? { ...l, ...patch } : l)),
        );
    const lineError = (i: number) => formErrors[`lines.${i}.product_id`] ?? formErrors[`lines.${i}.quantity`] ?? formErrors[`lines.${i}.unit`];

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
                            onChange={(type) => setData('type', type)}
                        />

                        <Field id="mv-warehouse" label="Emplacement" error={formErrors.warehouse_id}>
                            <NativeSelect id="mv-warehouse" value={data.warehouse_id} onChange={(e) => setData('warehouse_id', e.target.value)}>
                                {form.warehouses.map((w) => (
                                    <option key={w.id} value={w.id}>
                                        {siteLabel(w.site_code)} · {w.code} — {w.name}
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
                                const material = form.materials.find((m) => m.id === line.product_id);

                                return (
                                    <div key={i} className="grid gap-2">
                                        <div className="grid items-start gap-2 sm:grid-cols-[1fr_7rem_11rem_auto]">
                                            <NativeSelect
                                                aria-label={`Matière ligne ${i + 1}`}
                                                value={line.product_id}
                                                onChange={(e) => setLine(i, { product_id: e.target.value, unit: 'stock' })}
                                            >
                                                <option value="">Matière…</option>
                                                {form.materials.map((m) => (
                                                    <option key={m.id} value={m.id}>
                                                        {m.sku} · {m.name}
                                                    </option>
                                                ))}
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
                                        {lineError(i) && <p className="text-pd-danger text-xs font-medium">{lineError(i)}</p>}
                                    </div>
                                );
                            })}
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setData('lines', [...data.lines, { product_id: '', quantity: '', unit: 'stock' }])}
                                >
                                    <Plus className="size-4" /> Ligne
                                </Button>
                            </div>
                        </div>

                        <Field
                            id="mv-reason"
                            label={data.type === 'adjustment' ? 'Motif (obligatoire)' : 'Motif ou référence (facultatif)'}
                            hint={data.type === 'in' ? 'ex. numéro de facture fournisseur' : undefined}
                            error={formErrors.reason}
                        >
                            <Input id="mv-reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} maxLength={255} />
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

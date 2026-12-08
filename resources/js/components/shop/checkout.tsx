import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card } from '@/shared/card';
import { Field, NativeSelect } from '@/shared/form';
import { formatFcfa } from '@/shared/format';
import { OnlineFieldset } from '@/shared/online-only';
import { SegmentedControl } from '@/shared/segmented-control';
import { type Option } from '@/types';
import { type SaleProduct } from '@/types/sales';
import { useForm } from '@inertiajs/react';
import { Minus, Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';
import { newCartId } from './cart-id';

type Method = 'cash' | 'mobile_money';

interface CheckoutProps {
    /** Produit => pièces. */
    cart: Record<string, number>;
    products: SaleProduct[];
    operators: Option[];
    onQuantity: (productId: string, quantity: number) => void;
    onSold: () => void;
}

/** Panier et encaissement. Les prix affichés viennent du serveur, qui recalcule le total à la vente. */
export function Checkout({ cart, products, operators, onQuantity, onSold }: CheckoutProps) {
    const [cartId, setCartId] = useState(newCartId);
    const { data, setData, post, processing, errors, transform, reset, clearErrors } = useForm({
        method: 'cash' as Method,
        received: '',
        operator: '',
        reference: '',
    });
    const formErrors = errors as Partial<Record<string, string>>;
    const fieldErrors = ['received', 'operator', 'reference'];
    const otherError = Object.entries(formErrors).find(([key]) => !fieldErrors.includes(key))?.[1];

    const lines = products.filter((p) => cart[p.id] > 0).map((p) => ({ ...p, quantity: cart[p.id] }));
    const total = lines.reduce((sum, l) => sum + l.unit_price * l.quantity, 0);
    const change = data.received === '' ? null : Number(data.received) - total;
    const tooMany = lines.some((l) => l.quantity > l.stock);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const cash = data.method === 'cash';
        transform(() => ({
            request_id: cartId,
            lines: lines.map((l) => ({ product_id: l.id, quantity: l.quantity })),
            total,
            method: data.method,
            received: cash ? data.received : null,
            operator: cash ? null : data.operator,
            reference: cash ? null : data.reference,
        }));
        post(route('shop.sales.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                clearErrors();
                setCartId(newCartId());
                onSold();
            },
        });
    };

    return (
        <Card title="Panier" className="lg:sticky lg:top-4">
            {lines.length === 0 ? (
                <p className="text-pd-muted text-sm">Touchez un produit pour l’ajouter.</p>
            ) : (
                <form onSubmit={submit}>
                    <OnlineFieldset>
                        <FormError>{otherError}</FormError>
                        <ul className="divide-pd-line grid divide-y">
                            {lines.map((l) => (
                                <li key={l.id} className="grid gap-2 py-3 first:pt-0">
                                    <div className="flex justify-between gap-3 text-sm">
                                        <span className="font-medium">{l.name}</span>
                                        <span className="font-semibold whitespace-nowrap tabular-nums">{formatFcfa(l.unit_price * l.quantity)}</span>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="outline"
                                            aria-label={`Retirer un ${l.name}`}
                                            onClick={() => onQuantity(l.id, l.quantity - 1)}
                                        >
                                            {l.quantity === 1 ? <Trash2 className="size-4" /> : <Minus className="size-4" />}
                                        </Button>
                                        <Input
                                            type="number"
                                            inputMode="numeric"
                                            min={1}
                                            max={l.stock}
                                            aria-label={`Quantité de ${l.name}`}
                                            className="w-20 text-center"
                                            value={l.quantity}
                                            onFocus={(e) => e.target.select()}
                                            onChange={(e) => {
                                                const quantity = Math.floor(Number(e.target.value));
                                                if (quantity >= 1) onQuantity(l.id, quantity);
                                            }}
                                        />
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="outline"
                                            aria-label={`Ajouter un ${l.name}`}
                                            disabled={l.quantity >= l.stock}
                                            onClick={() => onQuantity(l.id, l.quantity + 1)}
                                        >
                                            <Plus className="size-4" />
                                        </Button>
                                        <span className="text-pd-muted text-xs tabular-nums">× {formatFcfa(l.unit_price)}</span>
                                    </div>
                                    {l.quantity > l.stock && (
                                        <p className="text-pd-danger text-xs font-medium">
                                            {l.stock === 0 ? 'Plus en stock.' : `Seulement ${l.stock} en stock.`}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>

                        <p className="border-pd-line flex items-baseline justify-between border-t pt-4 font-medium" aria-live="polite">
                            Total <span className="text-2xl font-bold tabular-nums">{formatFcfa(total)}</span>
                        </p>

                        <SegmentedControl<Method>
                            label="Mode de paiement"
                            options={[
                                { value: 'cash', label: 'Espèces' },
                                { value: 'mobile_money', label: 'Mobile Money' },
                            ]}
                            value={data.method}
                            onChange={(method) => setData('method', method)}
                            className="justify-self-start"
                        />

                        {data.method === 'cash' ? (
                            <>
                                <Field id="received" label="Montant reçu (FCFA)" error={formErrors.received}>
                                    <div className="flex gap-2">
                                        <Input
                                            id="received"
                                            type="number"
                                            inputMode="numeric"
                                            min={total}
                                            step={1}
                                            required
                                            value={data.received}
                                            onChange={(e) => setData('received', e.target.value)}
                                        />
                                        <Button type="button" variant="outline" onClick={() => setData('received', String(total))}>
                                            Compte juste
                                        </Button>
                                    </div>
                                </Field>
                                {change !== null && (
                                    <p className="flex items-baseline justify-between text-sm font-medium" aria-live="polite">
                                        {change < 0 ? 'Il manque' : 'Monnaie à rendre'}
                                        <span className={`text-lg font-bold tabular-nums ${change < 0 ? 'text-pd-danger' : ''}`}>
                                            {formatFcfa(Math.trunc(Math.abs(change)))}
                                        </span>
                                    </p>
                                )}
                            </>
                        ) : (
                            <>
                                <Field id="operator" label="Opérateur" error={formErrors.operator}>
                                    <NativeSelect id="operator" required value={data.operator} onChange={(e) => setData('operator', e.target.value)}>
                                        <option value="">Choisir…</option>
                                        {operators.map((o) => (
                                            <option key={o.value} value={o.value}>
                                                {o.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                <Field id="reference" label="Référence de la transaction" error={formErrors.reference}>
                                    <Input
                                        id="reference"
                                        required
                                        maxLength={50}
                                        autoComplete="off"
                                        value={data.reference}
                                        onChange={(e) => setData('reference', e.target.value)}
                                    />
                                </Field>
                            </>
                        )}

                        <Button type="submit" size="lg" disabled={processing || tooMany || (data.method === 'cash' && change !== null && change < 0)}>
                            Encaisser {formatFcfa(total)}
                        </Button>
                    </OnlineFieldset>
                </form>
            )}
        </Card>
    );
}

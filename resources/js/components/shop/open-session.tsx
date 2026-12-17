import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card } from '@/shared/card';
import { Field, NativeSelect } from '@/shared/form';
import { OnlineFieldset } from '@/shared/online-only';
import { type Warehouse } from '@/types/stock';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

export function OpenSession({ locations }: { locations: Warehouse[] }) {
    const { data, setData, post, processing, errors } = useForm({ warehouse_id: locations[0]?.id ?? '', opening_amount: '' });
    const formErrors = errors as Partial<Record<'warehouse_id' | 'opening_amount' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('shop.register.open'));
    };

    return (
        <Card title="Ouvrir ma caisse" className="max-w-lg">
            <form onSubmit={submit}>
                <OnlineFieldset>
                    <FormError>{formErrors.action}</FormError>
                    <Field
                        id="warehouse"
                        label="Emplacement vendu"
                        hint="La caisse vend le stock de cet emplacement."
                        error={formErrors.warehouse_id}
                    >
                        <NativeSelect id="warehouse" required value={data.warehouse_id} onChange={(e) => setData('warehouse_id', e.target.value)}>
                            {locations.map((l) => (
                                <option key={l.id} value={l.id}>
                                    {l.code} · {l.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        id="opening"
                        label="Fond trouvé dans le tiroir (FCFA)"
                        hint="Comptez les espèces du tiroir avant d’ouvrir. Mettre 0 s’il est vide."
                        error={formErrors.opening_amount}
                    >
                        <Input
                            id="opening"
                            type="number"
                            inputMode="numeric"
                            min={0}
                            step={1}
                            required
                            value={data.opening_amount}
                            onChange={(e) => setData('opening_amount', e.target.value)}
                        />
                    </Field>
                    <Button type="submit" disabled={processing} className="justify-self-start">
                        Ouvrir la caisse
                    </Button>
                </OnlineFieldset>
            </form>
        </Card>
    );
}

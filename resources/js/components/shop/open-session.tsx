import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card } from '@/shared/card';
import { Field, NativeSelect } from '@/shared/form';
import { OnlineFieldset } from '@/shared/online-only';
import { type SiteOption } from '@/types/stock';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

export function OpenSession({ sites }: { sites: SiteOption[] }) {
    const { data, setData, post, processing, errors } = useForm({ site_id: sites[0]?.id ?? '', opening_amount: '' });
    const formErrors = errors as Partial<Record<'site_id' | 'opening_amount' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('shop.register.open'));
    };

    return (
        <Card title="Ouvrir ma caisse" className="max-w-lg">
            <form onSubmit={submit}>
                <OnlineFieldset>
                    <FormError>{formErrors.action}</FormError>
                    {sites.length > 1 ? (
                        <Field id="site" label="Point de vente" error={formErrors.site_id}>
                            <NativeSelect id="site" required value={data.site_id} onChange={(e) => setData('site_id', e.target.value)}>
                                {sites.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.code} · {s.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    ) : (
                        <p className="text-pd-ink text-sm font-semibold">
                            {sites[0].code} · {sites[0].name}
                        </p>
                    )}
                    <FormError>{sites.length > 1 ? undefined : formErrors.site_id}</FormError>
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

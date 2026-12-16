import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { clearOfflineSession } from '@/pwa/session';
import { Field, NativeSelect } from '@/shared/form';
import { OnlineFieldset } from '@/shared/online-only';
import { type DemoAccount } from '@/types';
import { useForm } from '@inertiajs/react';
import { ArrowRightLeft } from 'lucide-react';
import { type FormEvent, useId, useState } from 'react';

export function DemoAccountPicker({ accounts, currentId }: { accounts: DemoAccount[]; currentId?: string }) {
    const id = useId();
    const [preparing, setPreparing] = useState(false);
    const { data, setData, post, processing, errors } = useForm({ account: '' });

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!data.account || preparing || processing) return;

        setPreparing(true);
        try {
            await clearOfflineSession();
            post(route('demo.account'));
        } finally {
            setPreparing(false);
        }
    }

    return (
        <form onSubmit={(event) => void submit(event)}>
            <OnlineFieldset disabled={preparing || processing}>
                <Field id={id} label="Compte de démonstration">
                    <NativeSelect id={id} value={data.account} onChange={(event) => setData('account', event.target.value)} required>
                        <option value="">Choisir un compte…</option>
                        {accounts.map((account) => (
                            <option key={account.id} value={account.id} disabled={account.id === currentId}>
                                {account.name}
                                {account.id === currentId ? ' — compte actuel' : ''}
                            </option>
                        ))}
                    </NativeSelect>
                    <InputError message={errors.account} />
                </Field>
                <Button type="submit" disabled={!data.account}>
                    <ArrowRightLeft aria-hidden="true" />
                    {preparing || processing ? 'Connexion…' : currentId ? 'Changer de compte' : 'Ouvrir ce compte'}
                </Button>
            </OnlineFieldset>
        </form>
    );
}

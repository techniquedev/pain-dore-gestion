import { OnlineOnly } from '@/shared/online-only';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import AuthLayout, { authButtonClass, authInputClass } from '@/layouts/auth-layout';

export default function ConfirmPassword() {
    const { data, setData, post, processing, errors, reset } = useForm({ password: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('password.confirm'), { onFinish: () => reset('password') });
    };

    return (
        <AuthLayout title="Confirmez votre mot de passe" description="Zone protégée : confirmez votre mot de passe pour continuer.">
            <form className="grid gap-5" onSubmit={submit}>
                <div className="grid gap-1.5">
                    <label htmlFor="password" className="text-sm font-medium">
                        Mot de passe
                    </label>
                    <input
                        id="password"
                        type="password"
                        autoComplete="current-password"
                        autoFocus
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        className={authInputClass}
                    />
                    <InputError message={errors.password} />
                </div>

                <OnlineOnly>
                    <button type="submit" className={authButtonClass} disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Confirmer
                    </button>
                </OnlineOnly>
            </form>
        </AuthLayout>
    );
}

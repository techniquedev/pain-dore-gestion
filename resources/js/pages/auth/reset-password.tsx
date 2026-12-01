import { OnlineOnly } from '@/shared/online-only';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import AuthLayout, { authButtonClass, authInputClass } from '@/layouts/auth-layout';

type ResetPasswordForm = {
    token: string;
    email: string;
    password: string;
    password_confirmation: string;
};

export default function ResetPassword({ token, email }: { token: string; email: string }) {
    const { data, setData, post, processing, errors, reset } = useForm<ResetPasswordForm>({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('password.store'), { onFinish: () => reset('password', 'password_confirmation') });
    };

    return (
        <AuthLayout title="Nouveau mot de passe" description="Choisissez votre nouveau mot de passe (8 caractères au moins).">
            <form className="grid gap-5" onSubmit={submit}>
                <div className="grid gap-1.5">
                    <label htmlFor="email" className="text-sm font-medium">
                        Adresse e-mail
                    </label>
                    <input id="email" type="email" autoComplete="email" value={data.email} readOnly className={authInputClass} />
                    <InputError message={errors.email} />
                </div>

                <div className="grid gap-1.5">
                    <label htmlFor="password" className="text-sm font-medium">
                        Mot de passe
                    </label>
                    <input
                        id="password"
                        type="password"
                        autoComplete="new-password"
                        autoFocus
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        className={authInputClass}
                    />
                    <InputError message={errors.password} />
                </div>

                <div className="grid gap-1.5">
                    <label htmlFor="password_confirmation" className="text-sm font-medium">
                        Confirmation
                    </label>
                    <input
                        id="password_confirmation"
                        type="password"
                        autoComplete="new-password"
                        value={data.password_confirmation}
                        onChange={(e) => setData('password_confirmation', e.target.value)}
                        className={authInputClass}
                    />
                    <InputError message={errors.password_confirmation} />
                </div>

                <OnlineOnly>
                    <button type="submit" className={authButtonClass} disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Enregistrer
                    </button>
                </OnlineOnly>
            </form>
        </AuthLayout>
    );
}

import { Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import AuthLayout, { authButtonClass, authInputClass } from '@/layouts/auth-layout';

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

export default function Login({ status, canResetPassword }: { status?: string; canResetPassword: boolean }) {
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), { onFinish: () => reset('password') });
    };

    return (
        <AuthLayout title="Connexion" description="Saisissez votre adresse e-mail et votre mot de passe.">
            {status && <div className="mb-6 rounded-[10px] bg-pd-success-soft px-4 py-3 text-sm font-medium text-pd-success">{status}</div>}

            <form className="grid gap-5" onSubmit={submit} noValidate>
                <div className="grid gap-1.5">
                    <label htmlFor="email" className="text-sm font-medium">
                        Adresse e-mail
                    </label>
                    <input
                        id="email"
                        type="email"
                        required
                        autoFocus
                        autoComplete="username"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        className={authInputClass}
                        aria-invalid={errors.email ? true : undefined}
                    />
                    <InputError message={errors.email} />
                </div>

                <div className="grid gap-1.5">
                    <div className="flex items-center justify-between">
                        <label htmlFor="password" className="text-sm font-medium">
                            Mot de passe
                        </label>
                        {canResetPassword && (
                            <Link href={route('password.request')} className="text-sm text-pd-crust-button underline-offset-4 hover:underline">
                                Mot de passe oublié ?
                            </Link>
                        )}
                    </div>
                    <input
                        id="password"
                        type="password"
                        required
                        autoComplete="current-password"
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        className={authInputClass}
                    />
                    <InputError message={errors.password} />
                </div>

                <label className="flex items-center gap-2.5 text-sm">
                    <input
                        type="checkbox"
                        checked={data.remember}
                        onChange={(e) => setData('remember', e.target.checked)}
                        className="size-4 rounded accent-pd-crust-button"
                    />
                    Rester connecté sur ce poste
                </label>

                <button type="submit" className={authButtonClass} disabled={processing}>
                    {processing && <LoaderCircle className="size-4 animate-spin" />}
                    Se connecter
                </button>
            </form>
        </AuthLayout>
    );
}

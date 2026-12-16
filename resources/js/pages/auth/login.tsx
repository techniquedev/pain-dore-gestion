import { DemoAccountPicker } from '@/components/demo-account-picker';
import { OnlineOnly } from '@/shared/online-only';
import { type SharedData } from '@/types';
import { Link, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import AuthLayout, { authButtonClass, authInputClass, PasswordInput } from '@/layouts/auth-layout';

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

export default function Login({ status, canResetPassword }: { status?: string; canResetPassword: boolean }) {
    const { demoAccounts = [] } = usePage<SharedData>().props;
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
            {status && <div className="bg-pd-success-soft text-pd-success mb-6 rounded-[10px] px-4 py-3 text-sm font-medium">{status}</div>}

            {demoAccounts.length > 0 && (
                <div className="border-pd-line bg-pd-cream mb-6 rounded-xl border p-4">
                    <DemoAccountPicker accounts={demoAccounts} />
                </div>
            )}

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
                            <Link href={route('password.request')} className="text-pd-crust-button text-sm underline-offset-4 hover:underline">
                                Mot de passe oublié ?
                            </Link>
                        )}
                    </div>
                    <PasswordInput
                        id="password"
                        required
                        autoComplete="current-password"
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                    />
                    <InputError message={errors.password} />
                </div>

                <label className="flex items-center gap-2.5 text-sm">
                    <input
                        type="checkbox"
                        checked={data.remember}
                        onChange={(e) => setData('remember', e.target.checked)}
                        className="accent-pd-crust-button size-4 rounded"
                    />
                    Rester connecté sur ce poste
                </label>

                <OnlineOnly>
                    <button type="submit" className={authButtonClass} disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Se connecter
                    </button>
                </OnlineOnly>
            </form>
        </AuthLayout>
    );
}

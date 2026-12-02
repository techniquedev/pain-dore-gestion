import { OnlineOnly } from '@/shared/online-only';
import { Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import AuthLayout, { authButtonClass, authInputClass } from '@/layouts/auth-layout';

export default function ForgotPassword({ status }: { status?: string }) {
    const { data, setData, post, processing, errors } = useForm({ email: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('password.email'));
    };

    return (
        <AuthLayout title="Mot de passe oublié" description="Saisissez votre adresse e-mail pour recevoir un lien de réinitialisation.">
            {status && <div className="bg-pd-success-soft text-pd-success mb-6 rounded-[10px] px-4 py-3 text-sm font-medium">{status}</div>}

            <form className="grid gap-5" onSubmit={submit}>
                <div className="grid gap-1.5">
                    <label htmlFor="email" className="text-sm font-medium">
                        Adresse e-mail
                    </label>
                    <input
                        id="email"
                        type="email"
                        autoComplete="off"
                        autoFocus
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        className={authInputClass}
                    />
                    <InputError message={errors.email} />
                </div>

                <OnlineOnly>
                    <button type="submit" className={authButtonClass} disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Envoyer le lien
                    </button>
                </OnlineOnly>
            </form>

            <p className="text-pd-muted mt-6 text-center text-sm">
                <Link href={route('login')} className="text-pd-crust-button underline-offset-4 hover:underline">
                    Retour à la connexion
                </Link>
            </p>
        </AuthLayout>
    );
}

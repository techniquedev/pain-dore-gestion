import { DemoAccountPicker } from '@/components/demo-account-picker';
import { OnlineOnly } from '@/shared/online-only';
import { type SharedData } from '@/types';
import { Link, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import AuthLayout, { authButtonClass, authInputClass, PasswordInput } from '@/layouts/auth-layout';

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
    remember_pin: boolean;
};

type PinAccount = { id: string; name: string };

type LoginProps = { status?: string; canResetPassword: boolean; pinAccounts?: PinAccount[] };

export default function Login({ status, canResetPassword, pinAccounts = [] }: LoginProps) {
    const [withPassword, setWithPassword] = useState(false);
    const { demoAccounts = [] } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
        remember_pin: true,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), { onFinish: () => reset('password') });
    };

    if (pinAccounts.length > 0 && !withPassword) {
        return (
            <AuthLayout title="Connexion" description="Choisissez votre nom puis saisissez votre code PIN.">
                <PinLogin accounts={pinAccounts} onUsePassword={() => setWithPassword(true)} />
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title="Connexion" description="Saisissez votre identifiant et votre mot de passe.">
            {status && <div className="bg-pd-success-soft text-pd-success mb-6 rounded-[10px] px-4 py-3 text-sm font-medium">{status}</div>}

            {demoAccounts.length > 0 && (
                <div className="border-pd-line bg-pd-cream mb-6 rounded-xl border p-4">
                    <DemoAccountPicker accounts={demoAccounts} />
                </div>
            )}

            <form className="grid gap-5" onSubmit={submit} noValidate>
                <div className="grid gap-1.5">
                    <label htmlFor="email" className="text-sm font-medium">
                        Identifiant
                    </label>
                    <input
                        id="email"
                        type="text"
                        autoCapitalize="none"
                        spellCheck={false}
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

                <label className="flex items-center gap-2.5 text-sm">
                    <input
                        type="checkbox"
                        checked={data.remember_pin}
                        onChange={(e) => setData('remember_pin', e.target.checked)}
                        className="accent-pd-crust-button size-4 rounded"
                    />
                    Me connecter avec mon PIN la prochaine fois sur ce poste
                </label>

                <OnlineOnly>
                    <button type="submit" className={authButtonClass} disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Se connecter
                    </button>
                </OnlineOnly>

                {pinAccounts.length > 0 && (
                    <button type="button" className={linkClass} onClick={() => setWithPassword(false)}>
                        Se connecter avec un code PIN
                    </button>
                )}
            </form>
        </AuthLayout>
    );
}

const linkClass = 'text-pd-crust-button text-center text-sm underline-offset-4 hover:underline';

function PinLogin({ accounts, onUsePassword }: { accounts: PinAccount[]; onUsePassword: () => void }) {
    const [selected, setSelected] = useState(accounts.length === 1 ? accounts[0].id : '');
    const { data, setData, post, processing, errors, reset, transform, clearErrors } = useForm({ pin: '' });
    const account = accounts.find((a) => a.id === selected);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform((form) => ({ ...form, account: selected }));
        post(route('login.pin'), { onFinish: () => reset('pin') });
    };

    const choose = (id: string) => {
        setSelected(id);
        reset('pin');
        clearErrors();
    };

    return (
        <form className="grid gap-5" onSubmit={submit} noValidate>
            <div className="grid grid-cols-2 gap-2.5">
                {accounts.map((a) => (
                    <button
                        key={a.id}
                        type="button"
                        onClick={() => choose(a.id)}
                        aria-pressed={a.id === selected}
                        className={`rounded-xl border px-3 py-3.5 text-sm font-semibold ${a.id === selected ? 'border-pd-crust-button bg-pd-cream' : 'border-pd-line'}`}
                    >
                        {a.name}
                    </button>
                ))}
            </div>

            {account && (
                <>
                    <div className="grid gap-1.5">
                        <label htmlFor="pin" className="text-sm font-medium">
                            Code PIN de {account.name}
                        </label>
                        <input
                            key={account.id}
                            id="pin"
                            type="password"
                            inputMode="numeric"
                            autoComplete="off"
                            maxLength={6}
                            autoFocus
                            value={data.pin}
                            onChange={(e) => setData('pin', e.target.value.replace(/\D/g, ''))}
                            className={`${authInputClass} text-center text-2xl tracking-[0.4em]`}
                            aria-invalid={errors.pin ? true : undefined}
                        />
                    </div>

                    <OnlineOnly>
                        <button type="submit" className={authButtonClass} disabled={processing || data.pin.length < 4}>
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            Se connecter
                        </button>
                    </OnlineOnly>
                </>
            )}

            <InputError message={errors.pin} />

            <div className="flex flex-wrap justify-center gap-x-5 gap-y-2">
                <button type="button" className={linkClass} onClick={onUsePassword}>
                    Utiliser l’identifiant et le mot de passe
                </button>
                {account && (
                    <Link href={route('login.pin.forget', account.id)} method="delete" as="button" className={linkClass}>
                        Retirer {account.name} de ce poste
                    </Link>
                )}
            </div>
        </form>
    );
}

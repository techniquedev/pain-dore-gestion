import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { Card } from '@/shared/card';
import { Field } from '@/shared/form';
import { OnlineFieldset } from '@/shared/online-only';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler, useRef } from 'react';

export default function Password() {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    const { data, setData, errors, put, reset, processing, recentlySuccessful } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const updatePassword: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('password.update'), {
            preserveScroll: true,
            onSuccess: () => reset(),
            onError: (errors) => {
                if (errors.password) {
                    reset('password', 'password_confirmation');
                    passwordInput.current?.focus();
                }
                if (errors.current_password) {
                    reset('current_password');
                    currentPasswordInput.current?.focus();
                }
            },
        });
    };

    return (
        <AppLayout title="Mot de passe">
            <SettingsLayout>
                <Card title="Changer de mot de passe">
                    <form onSubmit={updatePassword} className="grid gap-5">
                        <OnlineFieldset>
                            <Field id="current_password" label="Mot de passe actuel" error={errors.current_password}>
                                <Input
                                    id="current_password"
                                    ref={currentPasswordInput}
                                    value={data.current_password}
                                    onChange={(e) => setData('current_password', e.target.value)}
                                    type="password"
                                    autoComplete="current-password"
                                />
                            </Field>
                            <Field id="password" label="Nouveau mot de passe" error={errors.password}>
                                <Input
                                    id="password"
                                    ref={passwordInput}
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    type="password"
                                    autoComplete="new-password"
                                />
                            </Field>
                            <Field id="password_confirmation" label="Confirmation" error={errors.password_confirmation}>
                                <Input
                                    id="password_confirmation"
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                    type="password"
                                    autoComplete="new-password"
                                />
                            </Field>
                            <div className="flex items-center gap-4">
                                <Button disabled={processing}>Enregistrer</Button>
                                {recentlySuccessful && <p className="text-pd-success text-sm">Enregistré.</p>}
                            </div>
                        </OnlineFieldset>
                    </form>
                </Card>
            </SettingsLayout>
        </AppLayout>
    );
}

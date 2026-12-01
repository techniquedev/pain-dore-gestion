import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { Card } from '@/shared/card';
import { Field } from '@/shared/form';
import { OnlineFieldset } from '@/shared/online-only';
import { type SharedData } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

export default function Profile() {
    const { auth } = usePage<SharedData>().props;
    const { data, setData, patch, errors, processing, recentlySuccessful } = useForm({
        name: auth.user.name,
        email: auth.user.email,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        patch(route('profile.update'), { preserveScroll: true });
    };

    return (
        <AppLayout title="Mon profil">
            <SettingsLayout>
                <Card title="Profil">
                    <form onSubmit={submit} className="grid gap-5">
                        <OnlineFieldset>
                            <Field id="name" label="Nom" error={errors.name}>
                                <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required autoComplete="name" />
                            </Field>
                            <Field id="email" label="Adresse e-mail (identifiant de connexion)" error={errors.email}>
                                <Input
                                    id="email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    required
                                    autoComplete="username"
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

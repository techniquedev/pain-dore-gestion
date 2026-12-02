import { SCREEN_ICONS } from '@/components/app/navigation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { Field, NativeSelect } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Option } from '@/types';
import { Link, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

interface Props {
    sites: { id: string; code: string; name: string; type_label: string }[];
    roles: Option[];
    central: boolean;
}

type UserForm = {
    name: string;
    email: string;
    phone: string;
    role: string;
    site_id: string;
    password: string;
    password_confirmation: string;
    pin: string;
};

export default function UsersCreate({ sites, roles, central }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm<UserForm>({
        name: '',
        email: '',
        phone: '',
        role: '',
        site_id: '',
        password: '',
        password_confirmation: '',
        pin: '',
    });
    const formErrors = errors as Partial<Record<keyof UserForm | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('admin.users.store'), { onError: () => reset('password', 'password_confirmation', 'pin') });
    };

    return (
        <AppLayout title="Nouveau compte">
            <PageHeader
                icon={SCREEN_ICONS.users}
                title="Nouveau compte"
                subtitle="Le compte est créé avec son poste et son site. Le mot de passe et le PIN ne sont jamais conservés en clair."
            />

            {!central && (
                <p className="bg-pd-warning-soft text-pd-warning mb-4 rounded-[10px] px-4 py-2.5 text-sm font-medium">
                    Ce serveur est un serveur de site : la création des comptes se fait uniquement sur le serveur central.
                </p>
            )}
            {formErrors.action && (
                <p className="bg-pd-danger-soft text-pd-danger mb-4 rounded-[10px] px-4 py-2.5 text-sm font-medium">{formErrors.action}</p>
            )}

            <form onSubmit={submit} className="grid max-w-3xl gap-5">
                <OnlineFieldset>
                    <Card title="Identité">
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field id="name" label="Nom complet" error={formErrors.name} className="sm:col-span-2">
                                <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required autoComplete="off" />
                            </Field>
                            <Field id="email" label="Identifiant (adresse e-mail)" error={formErrors.email}>
                                <Input
                                    id="email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    required
                                    autoComplete="off"
                                />
                            </Field>
                            <Field id="phone" label="Téléphone (facultatif)" error={formErrors.phone}>
                                <Input
                                    id="phone"
                                    type="tel"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                    autoComplete="off"
                                />
                            </Field>
                        </div>
                    </Card>

                    <Card title="Poste et site">
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field id="role" label="Poste" error={formErrors.role}>
                                <NativeSelect id="role" value={data.role} onChange={(e) => setData('role', e.target.value)} required>
                                    <option value="">Choisir…</option>
                                    {roles.map((r) => (
                                        <option key={r.value} value={r.value}>
                                            {r.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field id="site_id" label="Site" error={formErrors.site_id}>
                                <NativeSelect id="site_id" value={data.site_id} onChange={(e) => setData('site_id', e.target.value)} required>
                                    <option value="">Choisir…</option>
                                    {sites.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.code} · {s.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        </div>
                    </Card>

                    <Card title="Accès">
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field id="password" label="Mot de passe" hint="8 caractères au moins." error={formErrors.password}>
                                <Input
                                    id="password"
                                    type="password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    required
                                    autoComplete="new-password"
                                />
                            </Field>
                            <Field id="password_confirmation" label="Confirmation du mot de passe" error={formErrors.password_confirmation}>
                                <Input
                                    id="password_confirmation"
                                    type="password"
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                    required
                                    autoComplete="new-password"
                                />
                            </Field>
                            <Field id="pin" label="Code PIN" hint="4 à 6 chiffres, pour la connexion rapide (prochain lot)." error={formErrors.pin}>
                                <Input
                                    id="pin"
                                    type="password"
                                    inputMode="numeric"
                                    pattern="\d{4,6}"
                                    maxLength={6}
                                    value={data.pin}
                                    onChange={(e) => setData('pin', e.target.value.replace(/\D/g, ''))}
                                    required
                                    autoComplete="off"
                                    className="w-40 tracking-[0.3em]"
                                />
                            </Field>
                        </div>
                    </Card>

                    <div className="flex gap-3">
                        <OnlineOnly>
                            <Button type="submit" disabled={processing || !central}>
                                Créer le compte
                            </Button>
                        </OnlineOnly>
                        <Button variant="outline" asChild>
                            <Link href={route('admin.users.index')}>Annuler</Link>
                        </Button>
                    </div>
                </OnlineFieldset>
            </form>
        </AppLayout>
    );
}

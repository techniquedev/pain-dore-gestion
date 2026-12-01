import { cn } from '@/lib/utils';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { router, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

const tabs = [
    { value: '/settings/profile', label: 'Profil' },
    { value: '/settings/password', label: 'Mot de passe' },
];

export default function SettingsLayout({ children }: { children: ReactNode }) {
    const current = usePage().url.split('?')[0];

    return (
        <div>
            <PageHeader title="Mon compte" subtitle="Vos informations de connexion." />
            <SegmentedControl label="Rubriques" options={tabs} value={current} onChange={(url) => router.visit(url)} className="mb-6" />
            <section className={cn('max-w-xl')}>{children}</section>
        </div>
    );
}

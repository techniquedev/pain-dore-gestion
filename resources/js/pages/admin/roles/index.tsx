import { SCREEN_ICONS } from '@/components/app/navigation';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { PageHeader } from '@/shared/page-header';

interface RoleRow {
    code: string;
    label: string;
    screens: string[];
}

const columns: Column<RoleRow>[] = [
    { key: 'role', header: 'Rôle', className: 'w-72', cell: (r) => <span className="font-medium">{r.label}</span> },
    {
        key: 'screens',
        header: 'Écrans accessibles',
        cell: (r) =>
            r.screens.length === 0 ? (
                <span className="text-pd-muted">Accueil uniquement : écrans à venir avec les prochaines livraisons</span>
            ) : (
                <span className="flex flex-wrap gap-1.5">
                    {r.screens.map((s) => (
                        <Badge key={s} variant="neutral">
                            {s}
                        </Badge>
                    ))}
                </span>
            ),
    },
];

/** Rôles & droits : lecture seule, calculé à partir des permissions réelles de chaque rôle. */
export default function RolesIndex({ roles }: { roles: RoleRow[] }) {
    return (
        <AppLayout title="Rôles & droits">
            <PageHeader
                icon={SCREEN_ICONS.roles}
                title="Rôles & droits"
                subtitle="Lecture seule. Les écrans sont déduits des permissions de chaque rôle."
            />
            <DataTable columns={columns} rows={roles} rowKey={(r) => r.code} />
        </AppLayout>
    );
}

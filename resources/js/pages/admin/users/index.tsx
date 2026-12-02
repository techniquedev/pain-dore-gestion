import { SCREEN_ICONS } from '@/components/app/navigation';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/shared/badge';
import { type Column, DataTable } from '@/shared/data-table';
import { EmptyState } from '@/shared/empty-state';
import { FilterTabs } from '@/shared/filter-tabs';
import { NativeSelect } from '@/shared/form';
import { formatDateTime } from '@/shared/format';
import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Tone } from '@/shared/tone';
import { type Option, type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { Plus, Users } from 'lucide-react';
import { useState } from 'react';

interface Assignment {
    site_id: string;
    site_code: string;
    site_name: string;
    role_code: string;
    role_label: string;
}

interface UserRow {
    id: string;
    name: string;
    email: string;
    is_active: boolean;
    locked: boolean;
    last_login_at: string | null;
    assignments: Assignment[];
}

interface Props {
    users: UserRow[];
    sites: { id: string; code: string; name: string }[];
    roles: Option[];
    filters: { site: string | null; role: string | null };
    can: { manage: boolean; create: boolean };
    currentUserId: string;
}

type StatusFilter = 'all' | 'active' | 'locked' | 'inactive';

/** Désactivé (rouge) > verrouillé (orange) > actif (vert). */
function status(u: UserRow): Exclude<StatusFilter, 'all'> {
    return !u.is_active ? 'inactive' : u.locked ? 'locked' : 'active';
}

const statusTone: Record<Exclude<StatusFilter, 'all'>, Tone> = { active: 'success', locked: 'warning', inactive: 'danger' };

type Pending = { user: UserRow; action: 'deactivate' | 'reactivate' | 'unlock' } | null;

const confirmTexts = {
    deactivate: {
        title: 'Désactiver ce compte ?',
        body: 'La personne ne pourra plus se connecter. Son historique est conservé ; le compte peut être réactivé.',
        cta: 'Désactiver',
    },
    reactivate: { title: 'Réactiver ce compte ?', body: 'La personne pourra de nouveau se connecter avec ses identifiants.', cta: 'Réactiver' },
    unlock: { title: 'Déverrouiller ce compte ?', body: 'Le compteur d’échecs de connexion est remis à zéro.', cta: 'Déverrouiller' },
};

export default function UsersIndex({ users, sites, roles, filters, can, currentUserId }: Props) {
    const page = usePage<SharedData>();
    const { errors } = page.props;
    // Lien « Débloquer » de l'accueil : /admin/users?etat=verrouilles ouvre l'onglet Verrouillés.
    const [statusFilter, setStatusFilter] = useState<StatusFilter>(() =>
        new URLSearchParams(page.url.split('?')[1] ?? '').get('etat') === 'verrouilles' ? 'locked' : 'all',
    );
    const count = (f: Exclude<StatusFilter, 'all'>) => users.filter((u) => status(u) === f).length;
    const [pending, setPending] = useState<Pending>(null);
    const [processing, setProcessing] = useState(false);

    const applyFilter = (key: 'site' | 'role', value: string) => {
        const next = { ...filters, [key]: value || null };
        router.get(route('admin.users.index'), Object.fromEntries(Object.entries(next).filter(([, v]) => v)), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const confirm = () => {
        if (!pending) return;
        router.post(
            route(`admin.users.${pending.action}`, pending.user.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setPending(null);
                },
            },
        );
    };

    const columns: Column<UserRow>[] = [
        { key: 'name', header: 'Nom', cell: (u) => <span className="font-medium">{u.name}</span> },
        { key: 'email', header: 'Identifiant', cell: (u) => <span className="text-pd-muted">{u.email}</span> },
        { key: 'role', header: 'Poste', cell: (u) => u.assignments.map((a) => a.role_label).join(', ') || <span className="text-pd-muted">—</span> },
        {
            key: 'site',
            header: 'Site',
            cell: (u) => u.assignments.map((a) => a.site_name).join(', ') || <span className="text-pd-muted">—</span>,
        },
        {
            key: 'status',
            header: 'Statut',
            cell: (u) => (
                <span className="flex flex-wrap gap-1.5">
                    {u.is_active ? <Badge variant="success">Actif</Badge> : <Badge variant="neutral">Désactivé</Badge>}
                    {u.locked && <Badge variant="warning">Verrouillé</Badge>}
                </span>
            ),
        },
        {
            key: 'last_login',
            header: 'Dernière connexion',
            cell: (u) => <span className="text-pd-muted whitespace-nowrap tabular-nums">{formatDateTime(u.last_login_at, 'Jamais')}</span>,
        },
    ];

    if (can.manage) {
        columns.push({
            key: 'actions',
            header: <span className="sr-only">Actions</span>,
            align: 'right',
            cell: (u) => (
                <span className="flex justify-end gap-2">
                    {u.locked && (
                        <OnlineOnly>
                            <Button size="sm" variant="outline" onClick={() => setPending({ user: u, action: 'unlock' })}>
                                Déverrouiller
                            </Button>
                        </OnlineOnly>
                    )}
                    {u.is_active ? (
                        u.id !== currentUserId && (
                            <OnlineOnly>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    className="text-pd-danger hover:bg-pd-danger-soft hover:text-pd-danger"
                                    onClick={() => setPending({ user: u, action: 'deactivate' })}
                                >
                                    Désactiver
                                </Button>
                            </OnlineOnly>
                        )
                    ) : (
                        <OnlineOnly>
                            <Button size="sm" variant="ghost" onClick={() => setPending({ user: u, action: 'reactivate' })}>
                                Réactiver
                            </Button>
                        </OnlineOnly>
                    )}
                </span>
            ),
        });
    }

    return (
        <AppLayout title="Utilisateurs">
            <PageHeader
                icon={SCREEN_ICONS.users}
                title="Utilisateurs"
                subtitle={can.manage ? 'Comptes du personnel : création, désactivation, déverrouillage.' : 'Comptes de votre équipe (lecture seule).'}
                actions={
                    can.create ? (
                        <OnlineOnly>
                            <Button asChild>
                                <Link href={route('admin.users.create')}>
                                    <Plus className="size-4" /> Nouveau compte
                                </Link>
                            </Button>
                        </OnlineOnly>
                    ) : (
                        can.manage && <p className="text-pd-muted text-xs">Création de compte : uniquement sur le serveur central.</p>
                    )
                }
            />

            {errors.action && <p className="bg-pd-danger-soft text-pd-danger mb-4 rounded-[10px] px-4 py-2.5 text-sm font-medium">{errors.action}</p>}

            <div className="mb-4 flex flex-wrap gap-3">
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Site
                    <NativeSelect value={filters.site ?? ''} onChange={(e) => applyFilter('site', e.target.value)} className="w-56">
                        <option value="">Tous les sites</option>
                        {sites.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.code} · {s.name}
                            </option>
                        ))}
                    </NativeSelect>
                </label>
                <label className="text-pd-neutral grid gap-1 text-[13px] font-medium">
                    Poste
                    <NativeSelect value={filters.role ?? ''} onChange={(e) => applyFilter('role', e.target.value)} className="w-64">
                        <option value="">Tous les postes</option>
                        {roles.map((r) => (
                            <option key={r.value} value={r.value}>
                                {r.label}
                            </option>
                        ))}
                    </NativeSelect>
                </label>
            </div>

            <FilterTabs
                label="Filtrer par état du compte"
                options={[
                    { value: 'all', label: 'Tous', count: users.length },
                    { value: 'active', label: 'Actifs', count: count('active') },
                    { value: 'locked', label: 'Verrouillés', count: count('locked') },
                    { value: 'inactive', label: 'Désactivés', count: count('inactive') },
                ]}
                value={statusFilter}
                onChange={setStatusFilter}
            />
            <DataTable
                columns={columns}
                rows={statusFilter === 'all' ? users : users.filter((u) => status(u) === statusFilter)}
                rowKey={(u) => u.id}
                rowTone={(u) => statusTone[status(u)]}
                empty={
                    <EmptyState
                        icon={Users}
                        action={
                            can.create &&
                            users.length === 0 && (
                                <OnlineOnly>
                                    <Button asChild>
                                        <Link href={route('admin.users.create')}>
                                            <Plus className="size-4" /> Nouveau compte
                                        </Link>
                                    </Button>
                                </OnlineOnly>
                            )
                        }
                    >
                        {users.length === 0 ? 'Aucun compte ne correspond à ces filtres.' : 'Aucun compte dans cet état.'}
                    </EmptyState>
                }
            />

            <Dialog open={pending !== null} onOpenChange={(open) => !open && setPending(null)}>
                <DialogContent>
                    {pending && (
                        <>
                            <DialogHeader>
                                <DialogTitle>{confirmTexts[pending.action].title}</DialogTitle>
                                <DialogDescription>
                                    <span className="text-pd-ink font-medium">{pending.user.name}</span> — {confirmTexts[pending.action].body}
                                </DialogDescription>
                            </DialogHeader>
                            <DialogFooter className="gap-2">
                                <Button variant="outline" onClick={() => setPending(null)}>
                                    Annuler
                                </Button>
                                <OnlineOnly>
                                    <Button
                                        variant={pending.action === 'deactivate' ? 'destructive' : 'default'}
                                        onClick={confirm}
                                        disabled={processing}
                                    >
                                        {confirmTexts[pending.action].cta}
                                    </Button>
                                </OnlineOnly>
                            </DialogFooter>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

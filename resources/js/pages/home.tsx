import { GROUP_ICONS } from '@/components/app/navigation';
import { MovementDialog } from '@/components/stock/movement-dialog';
import { StockCards } from '@/components/stock/stock-cards';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { PageHeader } from '@/shared/page-header';
import { type SharedData } from '@/types';
import { type MovementForm, type StockOverviewData } from '@/types/stock';
import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, Plus } from 'lucide-react';
import { useState } from 'react';

interface Props {
    stock: { overview: Pick<StockOverviewData, 'value' | 'below' | 'below_count'>; movementForm: MovementForm | null } | null;
}

function greeting(date: Date): string {
    const hour = Number(new Intl.DateTimeFormat('fr-FR', { hour: 'numeric', hourCycle: 'h23', timeZone: 'Africa/Porto-Novo' }).format(date));

    return hour >= 18 ? 'Bonsoir' : 'Bonjour';
}

/** Accueil des rôles hors Direction : poste, site et raccourcis vers leurs écrans. */
export default function Home({ stock }: Props) {
    const { auth, navigation } = usePage<SharedData>().props;
    const [moving, setMoving] = useState(false);
    const firstName = auth.user.name.split(' ')[0];
    const context = [auth.user.role_label, auth.user.site_name].filter(Boolean).join(' · ');
    const shortcuts = navigation.flatMap((group) => group.screens.map((screen) => ({ ...screen, group })));

    return (
        <AppLayout title="Accueil">
            <PageHeader
                title={`${greeting(new Date())} ${firstName}`}
                subtitle={context || 'Aucun poste attribué pour le moment.'}
                actions={
                    stock?.movementForm && (
                        <Button onClick={() => setMoving(true)}>
                            <Plus className="size-4" /> Nouveau mouvement
                        </Button>
                    )
                }
            />

            {stock && (
                <section aria-label="Stocks de mes sites" className="mb-6">
                    <StockCards overview={stock.overview} />
                </section>
            )}
            {moving && stock?.movementForm && <MovementDialog form={stock.movementForm} onClose={() => setMoving(false)} />}

            {shortcuts.length === 0 ? (
                <Card>
                    <p className="text-[15px] font-medium text-pd-ink">Vos écrans arrivent avec les prochaines livraisons.</p>
                    <p className="mt-1 text-sm text-pd-muted">Ils apparaîtront ici et dans le menu dès qu’ils seront disponibles pour votre poste.</p>
                </Card>
            ) : (
                <section aria-label="Raccourcis" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {shortcuts.map((s) => {
                        const Icon = GROUP_ICONS[s.group.key];

                        return (
                            <Link
                                key={s.key}
                                href={s.url}
                                className="group flex items-center gap-4 rounded-[14px] border border-pd-line bg-white px-6 py-5 transition-colors hover:border-pd-accent focus-visible:ring-2 focus-visible:ring-pd-accent focus-visible:outline-none"
                            >
                                <span className="flex size-10 items-center justify-center rounded-[10px] bg-pd-accent-soft text-pd-accent-strong">
                                    <Icon className="size-5" aria-hidden />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-xs text-pd-muted">{s.group.label}</span>
                                    <span className="block text-[15px] font-semibold text-pd-ink">{s.label}</span>
                                </span>
                                <ArrowRight className="size-4 text-pd-muted transition-transform group-hover:translate-x-0.5" aria-hidden />
                            </Link>
                        );
                    })}
                </section>
            )}
        </AppLayout>
    );
}

import { GROUP_ICONS } from '@/components/app/navigation';
import { MovementDialog } from '@/components/stock/movement-dialog';
import { StockCards } from '@/components/stock/stock-cards';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { OnlineOnly } from '@/shared/online-only';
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
                        <OnlineOnly>
                            <Button onClick={() => setMoving(true)}>
                                <Plus className="size-4" /> Nouveau mouvement
                            </Button>
                        </OnlineOnly>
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
                    <p className="text-pd-ink text-[15px] font-medium">Vos écrans arrivent avec les prochaines livraisons.</p>
                    <p className="text-pd-muted mt-1 text-sm">Ils apparaîtront ici et dans le menu dès qu’ils seront disponibles pour votre poste.</p>
                </Card>
            ) : (
                <section aria-label="Raccourcis" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {shortcuts.map((s) => {
                        const Icon = GROUP_ICONS[s.group.key];

                        return (
                            <Link
                                key={s.key}
                                href={s.url}
                                className="group border-pd-line hover:border-pd-accent focus-visible:ring-pd-accent flex items-center gap-4 rounded-[14px] border bg-white px-6 py-5 transition-colors focus-visible:ring-2 focus-visible:outline-none"
                            >
                                <span className="bg-pd-accent-soft text-pd-accent-strong flex size-10 items-center justify-center rounded-[10px]">
                                    <Icon className="size-5" aria-hidden />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="text-pd-muted block text-xs">{s.group.label}</span>
                                    <span className="text-pd-ink block text-[15px] font-semibold">{s.label}</span>
                                </span>
                                <ArrowRight className="text-pd-muted size-4 transition-transform group-hover:translate-x-0.5" aria-hidden />
                            </Link>
                        );
                    })}
                </section>
            )}
        </AppLayout>
    );
}

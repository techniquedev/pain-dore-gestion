import { GROUP_ICONS, SCREEN_ICONS } from '@/components/app/navigation';
import { MovementDialog } from '@/components/stock/movement-dialog';
import { StockCards } from '@/components/stock/stock-cards';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { ActionCards } from '@/shared/action-cards';
import {
    arrivalsCard,
    belowMinimumCard,
    blockedRegistersCard,
    cashAlertsCard,
    compact,
    dairyToProduceCard,
    dispatchCard,
    doughCard,
    expiriesCard,
    lastMovementCard,
    lockedAccountsCard,
    openingGapsCard,
    ordersCard,
    ovenCard,
    pendingDeliveriesCard,
    pendingHandoversCard,
    pendingIssuesCard,
    productionAlertsCard,
    requestsCard,
} from '@/shared/attention-cards';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';

import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Attention, type SharedData } from '@/types';
import { type MovementForm, type StockOverviewData } from '@/types/stock';
import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, LayoutGrid, Plus } from 'lucide-react';
import { useState } from 'react';

interface Props {
    stock: { overview: Pick<StockOverviewData, 'value' | 'below' | 'below_count'>; movementForm: MovementForm | null } | null;
    attention: Attention;
    pendingDeliveries: number;
    pendingIssues: number;
    pendingHandovers: number;
    ovenBatches: number;
    doughToHand: number;
    batchesToDispatch: number;
    ordersToPrepare: number;
    pendingArrivals: number;
    dairyToProduce: number;
    pendingRequests: number;
    openProductionAlerts: number;
    openExpiries: number;
    openOpeningGaps: number;
    openCashAlerts: number;
    blockedRegisters: number;
}

/** Accueil des rôles hors Direction : poste, site et raccourcis vers leurs écrans. */
export default function Home({
    stock,
    attention,
    pendingDeliveries,
    pendingIssues,
    pendingHandovers,
    ovenBatches,
    doughToHand,
    batchesToDispatch,
    ordersToPrepare,
    pendingArrivals,
    dairyToProduce,
    pendingRequests,
    openProductionAlerts,
    openExpiries,
    openOpeningGaps,
    openCashAlerts,
    blockedRegisters,
}: Props) {
    const { auth, navigation } = usePage<SharedData>().props;
    const [moving, setMoving] = useState(false);
    const profile = usePage<SharedData>().props.demoAccounts?.find((account) => account.id === auth.user.id);
    const context = [auth.user.role_label, auth.user.site_name].filter(Boolean).join(' · ');
    const shortcuts = navigation.flatMap((group) => group.screens.map((screen) => ({ ...screen, group })));
    const cards = compact([
        blockedRegistersCard(blockedRegisters),
        cashAlertsCard(openCashAlerts),
        pendingDeliveriesCard(pendingDeliveries),
        pendingIssuesCard(pendingIssues),
        productionAlertsCard(openProductionAlerts),
        requestsCard(pendingRequests),
        doughCard(doughToHand),
        ovenCard(ovenBatches),
        dairyToProduceCard(dairyToProduce),
        dispatchCard(batchesToDispatch),
        ordersCard(ordersToPrepare),
        arrivalsCard(pendingArrivals),
        pendingHandoversCard(pendingHandovers),
        expiriesCard(openExpiries),
        openingGapsCard(openOpeningGaps),
        stock ? belowMinimumCard(stock.overview.below_count, route('stocks.index')) : null,
        stock?.movementForm ? lastMovementCard(attention, () => setMoving(true)) : null,
        lockedAccountsCard(attention),
    ]);

    return (
        <AppLayout title="Accueil">
            <PageHeader
                icon={SCREEN_ICONS.home}
                title={profile?.name ?? auth.user.name}
                subtitle={profile ? (auth.user.site_name ?? context) : context}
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

            <ActionCards cards={cards} />

            {moving && stock?.movementForm && <MovementDialog form={stock.movementForm} onClose={() => setMoving(false)} />}

            {shortcuts.length === 0 ? (
                <Card>
                    <EmptyState icon={LayoutGrid}>
                        Vos écrans arrivent avec les prochaines livraisons. Ils apparaîtront ici et dans le menu dès qu’ils seront disponibles pour
                        votre poste.
                    </EmptyState>
                </Card>
            ) : (
                <div className="grid gap-6">
                    {navigation.map((group) => (
                        <section key={group.key}>
                            <h2 className="text-pd-ink mb-3 font-semibold">{group.label}</h2>
                            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                {group.screens.map((s) => {
                                    const Icon = SCREEN_ICONS[s.key] ?? GROUP_ICONS[group.key];

                                    return (
                                        <Link
                                            key={s.key}
                                            href={s.url}
                                            className="group border-pd-line hover:border-pd-accent focus-visible:ring-pd-accent flex items-center gap-4 rounded-[14px] border bg-white px-4 py-3 transition-colors focus-visible:ring-2 focus-visible:outline-none"
                                        >
                                            <span className="bg-pd-accent-soft text-pd-accent-strong flex size-10 items-center justify-center rounded-[10px]">
                                                <Icon className="size-5" aria-hidden />
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span className="text-pd-ink block text-[15px] font-semibold">{s.label}</span>
                                            </span>
                                            <ArrowRight
                                                className="text-pd-muted size-4 transition-transform group-hover:translate-x-0.5"
                                                aria-hidden
                                            />
                                        </Link>
                                    );
                                })}
                            </div>
                        </section>
                    ))}
                </div>
            )}
            {stock && (
                <section aria-label="Stocks de mes sites" className="mt-6">
                    <StockCards overview={stock.overview} />
                </section>
            )}
        </AppLayout>
    );
}

import { OfflineBanner } from '@/components/app/connection';
import { HelpButton } from '@/components/app/help-button';
import { activeGroupKey, ActiveMark, BrandMark, GROUP_ICONS, ScreenList } from '@/components/app/navigation';
import { TopBar } from '@/components/app/top-bar';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { onOnlineChange } from '@/pwa/online-status';
import { completePendingLogout, forgetOtherUsers } from '@/pwa/session';
import { type NavGroup, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2, ChevronsLeft, ChevronsRight, House } from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';

const PANEL_KEY = 'pd.submenu.open';

/**
 * Mise en page de l'application authentifiée.
 * - Bureau (≥ 1024 px) : barre d'icônes de 64 px (un groupe par icône, avec
 *   infobulle), panneau de sous-menu de 224 px repliable, barre du haut.
 * - Tablette et mobile : les groupes et leurs écrans passent dans un tiroir.
 * Seuls les groupes et écrans ouverts par les permissions sont reçus du serveur.
 */
export default function AppLayout({ title, children }: { title?: string; children: ReactNode }) {
    const page = usePage<SharedData>();
    const { auth, navigation, flash } = page.props;
    const url = page.url;
    const [selected, setSelected] = useState<NavGroup['key'] | null>(() => activeGroupKey(navigation, url) ?? navigation[0]?.key ?? null);
    const [panelOpen, setPanelOpen] = useState(true);
    const [drawerOpen, setDrawerOpen] = useState(false);

    useEffect(() => {
        setPanelOpen(window.localStorage.getItem(PANEL_KEY) !== '0');
    }, []);
    useEffect(() => {
        setSelected(activeGroupKey(navigation, url) ?? navigation[0]?.key ?? null);
    }, [url, navigation]);
    // Tablette partagée : seules les données hors connexion de l'utilisateur connecté restent.
    useEffect(() => {
        forgetOtherUsers(auth.user.id);
    }, [auth.user.id]);
    // « Se déconnecter » fait hors connexion : la session est fermée dès le retour du réseau.
    useEffect(
        () =>
            onOnlineChange((online) => {
                if (online) void completePendingLogout();
            }),
        [],
    );

    const togglePanel = (open: boolean) => {
        setPanelOpen(open);
        window.localStorage.setItem(PANEL_KEY, open ? '1' : '0');
    };

    const group = navigation.find((g) => g.key === selected) ?? null;
    const onHome = url.startsWith('/home') || url.startsWith('/overview');

    return (
        <TooltipProvider delayDuration={200}>
            {title && <Head title={title} />}
            <div className="bg-pd-page flex min-h-svh">
                {/* Barre d'icônes */}
                <nav
                    aria-label="Groupes"
                    className="border-pd-line sticky top-0 hidden h-svh w-16 shrink-0 flex-col items-center gap-2 border-r bg-white py-4 lg:flex"
                >
                    <Link href={route('dashboard')} aria-label="Accueil" className="mb-3">
                        <BrandMark />
                    </Link>
                    <RailButton label="Accueil" active={onHome} href={route('dashboard')}>
                        <House className="size-5" />
                    </RailButton>
                    {navigation.map((g) => {
                        const Icon = GROUP_ICONS[g.key];

                        return (
                            <RailButton
                                key={g.key}
                                label={g.label}
                                active={selected === g.key && !onHome}
                                onClick={() => {
                                    setSelected(g.key);
                                    togglePanel(true);
                                }}
                            >
                                <Icon className="size-5" />
                            </RailButton>
                        );
                    })}
                </nav>

                {/* Panneau de sous-menu */}
                {group && panelOpen && (
                    <aside
                        aria-label={group.label}
                        className="border-pd-line sticky top-0 hidden h-svh w-56 shrink-0 flex-col border-r bg-white lg:flex"
                    >
                        <div className="border-pd-line flex h-16 items-center justify-between border-b px-4">
                            <span className="text-pd-ink text-[15px] font-semibold">{group.label}</span>
                            <button
                                type="button"
                                onClick={() => togglePanel(false)}
                                className="text-pd-muted hover:bg-pd-head hover:text-pd-ink rounded-md p-1"
                                aria-label="Replier le menu"
                            >
                                <ChevronsLeft className="size-4" />
                            </button>
                        </div>
                        <div className="p-3">
                            <ScreenList group={group} currentUrl={url} />
                        </div>
                    </aside>
                )}

                <div className="flex min-w-0 flex-1 flex-col">
                    <div className="flex items-stretch">
                        {group && !panelOpen && (
                            <button
                                type="button"
                                onClick={() => togglePanel(true)}
                                className="border-pd-line text-pd-muted hover:text-pd-ink hidden h-16 items-center border-b bg-white px-2 lg:flex"
                                aria-label="Déplier le menu"
                            >
                                <ChevronsRight className="size-4" />
                            </button>
                        )}
                        <div className="min-w-0 flex-1">
                            <TopBar user={auth.user} onOpenMenu={() => setDrawerOpen(true)} />
                        </div>
                    </div>
                    <OfflineBanner />

                    <main className="mx-auto w-full max-w-[1280px] min-w-0 flex-1 px-3 pt-5 pb-24 sm:px-4 sm:pt-6 lg:px-8 lg:pb-12">
                        {flash.success && (
                            <div
                                role="status"
                                className="bg-pd-success-soft text-pd-success mb-4 flex items-center gap-2 rounded-[10px] px-4 py-2.5 text-sm font-medium"
                            >
                                <CheckCircle2 className="size-4" aria-hidden />
                                {flash.success}
                            </div>
                        )}
                        {children}
                    </main>
                </div>
            </div>

            <HelpButton />

            {/* Tiroir : tablette et mobile */}
            <Sheet open={drawerOpen} onOpenChange={setDrawerOpen}>
                <SheetContent side="left" className="w-72 overflow-y-auto p-0">
                    <div className="border-pd-line flex h-16 items-center gap-3 border-b px-4">
                        <BrandMark className="size-8" />
                        <SheetTitle className="text-[15px]">Le Pain Doré</SheetTitle>
                        <SheetDescription className="sr-only">Menu de l’application</SheetDescription>
                    </div>
                    <div className="grid gap-5 p-4">
                        <Link
                            href={route('dashboard')}
                            onClick={() => setDrawerOpen(false)}
                            className={cn(
                                'flex items-center gap-2 rounded-[10px] px-3 py-2 text-sm',
                                onHome ? 'bg-pd-accent-soft text-pd-accent-strong font-semibold' : 'text-pd-neutral',
                            )}
                        >
                            <House className="size-4" /> Accueil
                        </Link>
                        {navigation.map((g) => {
                            const Icon = GROUP_ICONS[g.key];

                            return (
                                <section key={g.key} aria-label={g.label}>
                                    <h2 className="text-pd-muted mb-1.5 flex items-center gap-2 px-3 text-xs font-semibold tracking-wide uppercase">
                                        <Icon className="size-4" aria-hidden /> {g.label}
                                    </h2>
                                    <ScreenList group={g} currentUrl={url} onNavigate={() => setDrawerOpen(false)} />
                                </section>
                            );
                        })}
                    </div>
                </SheetContent>
            </Sheet>
        </TooltipProvider>
    );
}

function RailButton({
    label,
    active,
    href,
    onClick,
    children,
}: {
    label: string;
    active: boolean;
    href?: string;
    onClick?: () => void;
    children: ReactNode;
}) {
    const className = cn(
        'focus-visible:ring-pd-accent relative flex size-10 items-center justify-center rounded-[10px] transition-colors focus-visible:ring-2 focus-visible:outline-none',
        active ? 'bg-pd-accent-soft text-pd-accent-strong' : 'text-pd-muted hover:bg-pd-head hover:text-pd-ink',
    );

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                {href ? (
                    <Link href={href} className={className} aria-label={label} aria-current={active ? 'page' : undefined}>
                        {active && <ActiveMark className="-left-3" />}
                        {children}
                    </Link>
                ) : (
                    <button type="button" onClick={onClick} className={className} aria-label={label} aria-pressed={active}>
                        {active && <ActiveMark className="-left-3" />}
                        {children}
                    </button>
                )}
            </TooltipTrigger>
            <TooltipContent side="right" sideOffset={8}>
                {label}
            </TooltipContent>
        </Tooltip>
    );
}

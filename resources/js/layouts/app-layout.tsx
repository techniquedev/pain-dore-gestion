import { OfflineBanner } from '@/components/app/connection';
import { HelpButton } from '@/components/app/help-button';
import { BrandMark, GROUP_ICONS, ScreenList } from '@/components/app/navigation';
import { TopBar } from '@/components/app/top-bar';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import { TooltipProvider } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { onOnlineChange } from '@/pwa/online-status';
import { completePendingLogout, forgetOtherUsers } from '@/pwa/session';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2, House } from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';

export default function AppLayout({ title, children }: { title?: string; children: ReactNode }) {
    const page = usePage<SharedData>();
    const { auth, navigation, flash } = page.props;
    const url = page.url;
    const [drawerOpen, setDrawerOpen] = useState(false);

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

    const onHome = url.startsWith('/home') || url.startsWith('/overview');

    const menu = (
        <>
            <Link
                href={route('dashboard')}
                onClick={() => setDrawerOpen(false)}
                className={cn(
                    'flex items-center gap-2 rounded-[10px] px-3 py-2 text-sm',
                    onHome ? 'bg-pd-accent-soft text-pd-accent-strong font-semibold' : 'text-pd-neutral',
                )}
            >
                <House className="size-4" />{' '}
                {navigation.some((g) => g.screens.some((item) => item.key === 'overview')) ? 'Tableau de bord' : 'Accueil'}
            </Link>
            {navigation.map((group) => {
                const g = { ...group, screens: group.screens.filter((screen) => screen.key !== 'overview') };
                if (!g.screens.length) return null;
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
        </>
    );

    return (
        <TooltipProvider delayDuration={200}>
            {title && <Head title={title} />}
            <div className="bg-pd-page flex min-h-svh">
                <aside className="border-pd-line sticky top-0 hidden h-svh w-64 shrink-0 flex-col border-r bg-white lg:flex">
                    <Link href={route('dashboard')} className="border-pd-line flex h-16 shrink-0 items-center gap-3 border-b px-5 font-bold">
                        <BrandMark /> Le Pain Doré
                    </Link>
                    <nav aria-label="Navigation principale" className="grid content-start gap-5 overflow-y-auto p-3">
                        {menu}
                    </nav>
                </aside>
                <div className="flex min-w-0 flex-1 flex-col">
                    <div className="flex items-stretch">
                        <div className="min-w-0 flex-1">
                            <TopBar user={auth.user} onOpenMenu={() => setDrawerOpen(true)} />
                        </div>
                    </div>
                    <OfflineBanner />

                    <main className="mx-auto w-full max-w-[1280px] min-w-0 flex-1 px-3 pt-5 pb-32 sm:px-4 sm:pt-6 lg:px-8 lg:pb-24">
                        {flash.success && (
                            <div
                                role="status"
                                className="bg-pd-success-soft text-pd-success mb-4 flex items-center gap-2 rounded-[10px] px-4 py-2.5 text-sm font-medium"
                            >
                                <CheckCircle2 className="size-4" aria-hidden />
                                {flash.success}
                            </div>
                        )}
                        {!onHome && (
                            <nav aria-label="Fil d’Ariane" className="text-pd-muted mb-4 flex flex-wrap items-center gap-2 text-sm">
                                <Link className="hover:underline" href={route('dashboard')}>
                                    Accueil
                                </Link>
                                <span aria-hidden>›</span>
                                <span>{navigation.find((g) => g.screens.some((screen) => screen.url === url.split('?')[0]))?.label ?? title}</span>
                                {page.props.demoFocus &&
                                    ['/shop/handovers', '/shop/sessions', '/shop/blocks', '/alerts'].includes(url.split('?')[0]) && (
                                        <Link
                                            className="text-pd-accent-strong ml-auto font-semibold"
                                            href={route('overview', { site: page.props.demoFocus.id })}
                                        >
                                            {page.props.demoFocus.code} · Changer de site
                                        </Link>
                                    )}
                            </nav>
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
                    <div className="grid gap-5 p-4">{menu}</div>
                </SheetContent>
            </Sheet>
        </TooltipProvider>
    );
}

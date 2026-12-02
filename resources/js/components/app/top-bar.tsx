import { ConnectionStatus } from '@/components/app/connection';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useInstallPrompt } from '@/pwa/install';
import { switchUser } from '@/pwa/session';
import { Badge } from '@/shared/badge';
import { formatDateTime } from '@/shared/format';
import { type User } from '@/types';
import { Link } from '@inertiajs/react';
import { ChevronDown, Download, LogOut, Menu, RefreshCw, Share, Smartphone, SquarePlus, UserRound } from 'lucide-react';
import { useEffect, useState } from 'react';

function useNow(intervalMs = 30_000): Date {
    const [now, setNow] = useState(() => new Date());
    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), intervalMs);

        return () => window.clearInterval(timer);
    }, [intervalMs]);

    return now;
}

export function TopBar({ user, onOpenMenu }: { user: User; onOpenMenu: () => void }) {
    const now = useNow();
    const context = [user.role_label, user.site_name].filter(Boolean).join(' · ');
    const { canInstall, showIosHelp, install } = useInstallPrompt();
    const [iosHelp, setIosHelp] = useState(false);
    const [leaving, setLeaving] = useState(false);

    return (
        <header className="border-pd-line flex h-16 shrink-0 items-center gap-2 border-b bg-white px-3 sm:gap-3 lg:px-6">
            <Button variant="ghost" size="icon" className="shrink-0 lg:hidden" onClick={onOpenMenu} aria-label="Ouvrir le menu">
                <Menu className="size-5" />
            </Button>

            <DropdownMenu>
                <DropdownMenuTrigger
                    className="focus-visible:ring-pd-accent hover:bg-pd-head flex min-h-11 min-w-0 items-center gap-1.5 rounded-[10px] px-2 text-left focus-visible:ring-2 focus-visible:outline-none"
                    data-test="user-menu"
                >
                    <span className="min-w-0">
                        {context && <span className="text-pd-muted block truncate text-xs">{context}</span>}
                        <span className="text-pd-ink block truncate text-[15px] font-semibold">{user.name}</span>
                    </span>
                    <ChevronDown className="text-pd-muted size-4 shrink-0" aria-hidden />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="w-64">
                    <DropdownMenuLabel className="text-pd-muted text-xs font-medium">{user.email}</DropdownMenuLabel>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem asChild className="touch:min-h-11">
                        <Link href={route('profile.edit')}>
                            <UserRound className="size-4" aria-hidden /> Mon profil
                        </Link>
                    </DropdownMenuItem>
                    {canInstall && (
                        <DropdownMenuItem className="touch:min-h-11" onSelect={() => void install()} data-test="install-app">
                            <Download className="size-4" aria-hidden /> Installer l’application
                        </DropdownMenuItem>
                    )}
                    {showIosHelp && (
                        <DropdownMenuItem className="touch:min-h-11" onSelect={() => setIosHelp(true)}>
                            <Smartphone className="size-4" aria-hidden /> Installer sur iPhone / iPad
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            <div className="ml-auto flex shrink-0 items-center gap-2 sm:gap-3">
                <time dateTime={now.toISOString()} className="text-pd-muted hidden text-sm tabular-nums xl:block" title="Heure de Porto-Novo">
                    {formatDateTime(now)}
                </time>
                {/* Statique pour l'instant : l'état réel arrivera avec la synchronisation. */}
                <Badge variant="success" className="hidden md:inline-flex">
                    <RefreshCw className="size-3" aria-hidden />
                    Synchronisé
                </Badge>
                <ConnectionStatus />
                <Button
                    variant="outline"
                    size="sm"
                    data-test="switch-user"
                    disabled={leaving}
                    onClick={() => {
                        setLeaving(true);
                        void switchUser().finally(() => setLeaving(false));
                    }}
                >
                    <LogOut className="size-4" aria-hidden />
                    <span className="hidden sm:inline">Changer d’utilisateur</span>
                    <span className="sr-only sm:hidden">Changer d’utilisateur</span>
                </Button>
            </div>

            <Dialog open={iosHelp} onOpenChange={setIosHelp}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Installer sur iPhone ou iPad</DialogTitle>
                        <DialogDescription>Dans Safari, en trois gestes :</DialogDescription>
                    </DialogHeader>
                    <ol className="text-pd-ink grid gap-3 text-sm">
                        <li className="flex items-center gap-3">
                            <Share className="text-pd-accent size-5 shrink-0" aria-hidden />
                            <span>
                                1. Touchez <strong>Partager</strong> (le carré avec une flèche vers le haut).
                            </span>
                        </li>
                        <li className="flex items-center gap-3">
                            <SquarePlus className="text-pd-accent size-5 shrink-0" aria-hidden />
                            <span>
                                2. Choisissez <strong>Sur l’écran d’accueil</strong>.
                            </span>
                        </li>
                        <li className="flex items-center gap-3">
                            <Download className="text-pd-accent size-5 shrink-0" aria-hidden />
                            <span>
                                3. Touchez <strong>Ajouter</strong> : l’icône « Pain Doré » apparaît sur l’écran d’accueil.
                            </span>
                        </li>
                    </ol>
                </DialogContent>
            </Dialog>
        </header>
    );
}

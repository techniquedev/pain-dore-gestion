import { ConnectionStatus } from '@/components/app/connection';
import { DemoAccountPicker } from '@/components/demo-account-picker';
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
import { formatDateTime } from '@/shared/format';
import { type SharedData, type User } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { ArrowRightLeft, ChevronDown, Download, KeyRound, LogOut, Menu, Share, Smartphone, SquarePlus, UserRound } from 'lucide-react';
import { useEffect, useState } from 'react';

function useNow(intervalMs = 30_000): Date {
    const [now, setNow] = useState(() => new Date());
    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), intervalMs);

        return () => window.clearInterval(timer);
    }, [intervalMs]);

    return now;
}

/** Initiales du nom (deux lettres au plus) pour la pastille du profil. */
function initials(name: string): string {
    const words = name
        .replace(/\(.*?\)/g, '')
        .split(/\s+/)
        .filter(Boolean);
    const letters = words.length > 1 ? [words[0][0], words[words.length - 1][0]] : [...(words[0] ?? '?').slice(0, 2)];

    return letters.join('').toUpperCase();
}

export function TopBar({ user, onOpenMenu }: { user: User; onOpenMenu: () => void }) {
    const { demoAccounts = [] } = usePage<SharedData>().props;
    const [accountPicker, setAccountPicker] = useState(false);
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

            {demoAccounts.length > 0 && (
                <Button
                    variant="outline"
                    size="sm"
                    className="min-w-0 gap-2"
                    onClick={() => setAccountPicker(true)}
                    aria-label="Changer de compte"
                    title="Changer de compte"
                >
                    <ArrowRightLeft className="size-4 shrink-0" />
                    <span className="truncate">{demoAccounts.find((account) => account.id === user.id)?.name ?? 'Changer de compte'}</span>
                </Button>
            )}
            <div className="ml-auto flex shrink-0 items-center gap-2 sm:gap-3">
                {demoAccounts.length === 0 && (
                    <time dateTime={now.toISOString()} className="text-pd-muted hidden text-sm tabular-nums xl:block" title="Heure de Porto-Novo">
                        {formatDateTime(now)}
                    </time>
                )}
                <ConnectionStatus />
                <DropdownMenu>
                    <DropdownMenuTrigger
                        className="focus-visible:ring-pd-accent hover:bg-pd-head flex min-h-11 min-w-0 items-center gap-2.5 rounded-[10px] px-1.5 text-left focus-visible:ring-2 focus-visible:outline-none sm:px-2"
                        data-test="user-menu"
                        aria-label={`Menu de ${user.name}`}
                    >
                        <span
                            className="bg-pd-ink flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-semibold text-white"
                            aria-hidden
                        >
                            {initials(user.name)}
                        </span>
                        <span className="hidden max-w-48 min-w-0 sm:block">
                            <span className="text-pd-ink block truncate text-sm font-semibold">{user.name}</span>
                            {user.role_label && <span className="text-pd-muted block truncate text-xs">{user.role_label}</span>}
                        </span>
                        <ChevronDown className="text-pd-muted hidden size-4 shrink-0 sm:block" aria-hidden />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="w-64">
                        <DropdownMenuLabel className="font-normal">
                            <span className="text-pd-ink block truncate text-sm font-semibold">{user.name}</span>
                            {context && <span className="text-pd-muted block truncate text-xs">{context}</span>}
                            <span className="text-pd-muted block truncate text-xs">{user.email}</span>
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild className="touch:min-h-11">
                            <Link href={route('profile.edit')}>
                                <UserRound className="size-4" aria-hidden /> Mon profil
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem asChild className="touch:min-h-11">
                            <Link href={route('password.edit')}>
                                <KeyRound className="size-4" aria-hidden /> Mot de passe
                            </Link>
                        </DropdownMenuItem>
                        {demoAccounts.some((account) => account.id !== user.id) && (
                            <DropdownMenuItem className="touch:min-h-11" onSelect={() => setAccountPicker(true)}>
                                <ArrowRightLeft className="size-4" aria-hidden /> Changer de compte
                            </DropdownMenuItem>
                        )}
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
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            className="touch:min-h-11"
                            data-test="logout"
                            disabled={leaving}
                            onSelect={() => {
                                setLeaving(true);
                                // Purge des caches PWA de l'appareil avant le retour à la connexion.
                                void switchUser().finally(() => setLeaving(false));
                            }}
                        >
                            <LogOut className="size-4" aria-hidden /> Se déconnecter
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>

            <Dialog open={accountPicker} onOpenChange={setAccountPicker}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Changer de compte</DialogTitle>
                        <DialogDescription>Sélectionnez le compte de démonstration à ouvrir.</DialogDescription>
                    </DialogHeader>
                    <DemoAccountPicker accounts={demoAccounts} currentId={user.id} />
                </DialogContent>
            </Dialog>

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

import { Button } from '@/components/ui/button';
import { Badge } from '@/shared/badge';
import { formatDateTime } from '@/shared/format';
import { type User } from '@/types';
import { Link } from '@inertiajs/react';
import { LogOut, Menu, RefreshCw } from 'lucide-react';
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

    return (
        <header className="flex h-16 shrink-0 items-center gap-3 border-b border-pd-line bg-white px-4 lg:px-6">
            <Button variant="ghost" size="icon" className="lg:hidden" onClick={onOpenMenu} aria-label="Ouvrir le menu">
                <Menu className="size-5" />
            </Button>

            <Link href={route('profile.edit')} className="min-w-0 rounded-md focus-visible:ring-2 focus-visible:ring-pd-accent focus-visible:outline-none">
                {context && <p className="truncate text-xs text-pd-muted">{context}</p>}
                <p className="truncate text-[15px] font-semibold text-pd-ink">{user.name}</p>
            </Link>

            <div className="ml-auto flex items-center gap-3">
                <time dateTime={now.toISOString()} className="hidden text-sm text-pd-muted tabular-nums md:block" title="Heure de Porto-Novo">
                    {formatDateTime(now)}
                </time>
                {/* Statique pour l'instant : l'état réel arrivera avec la synchronisation. */}
                <Badge variant="success" className="hidden sm:inline-flex">
                    <RefreshCw className="size-3" aria-hidden />
                    Synchronisé
                </Badge>
                <Button variant="outline" size="sm" asChild>
                    <Link href={route('logout')} method="post" as="button" data-test="switch-user">
                        <LogOut className="size-4" aria-hidden />
                        <span className="hidden sm:inline">Changer d’utilisateur</span>
                        <span className="sr-only sm:hidden">Changer d’utilisateur</span>
                    </Link>
                </Button>
            </div>
        </header>
    );
}

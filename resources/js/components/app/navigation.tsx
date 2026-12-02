import { cn } from '@/lib/utils';
import { type NavGroup } from '@/types';
import { Link } from '@inertiajs/react';
import { Boxes, ChefHat, Handshake, LayoutDashboard, type LucideIcon, ReceiptText, Settings, Store } from 'lucide-react';

export const GROUP_ICONS: Record<NavGroup['key'], LucideIcon> = {
    pilotage: LayoutDashboard,
    production: ChefHat,
    stocks: Boxes,
    shop: Store,
    commercial: Handshake,
    purchasing: ReceiptText,
    admin: Settings,
};

/** Chemin sans requête ni ancre. */
export function pathOf(url: string): string {
    return url.split(/[?#]/)[0];
}

export function isScreenActive(currentUrl: string, screenUrl: string): boolean {
    const current = pathOf(currentUrl);

    return current === screenUrl || current.startsWith(`${screenUrl}/`);
}

export function activeGroupKey(groups: NavGroup[], currentUrl: string): NavGroup['key'] | null {
    return groups.find((g) => g.screens.some((s) => isScreenActive(currentUrl, s.url)))?.key ?? null;
}

/** Liste des écrans d'un groupe (panneau de sous-menu et tiroir mobile). */
export function ScreenList({ group, currentUrl, onNavigate }: { group: NavGroup; currentUrl: string; onNavigate?: () => void }) {
    return (
        <ul className="grid gap-0.5">
            {group.screens.map((screen) => {
                const active = isScreenActive(currentUrl, screen.url);

                return (
                    <li key={screen.key}>
                        <Link
                            href={screen.url}
                            prefetch
                            onClick={onNavigate}
                            aria-current={active ? 'page' : undefined}
                            className={cn(
                                'touch:py-3 block rounded-[10px] px-3 py-2 text-sm transition-colors',
                                active
                                    ? 'bg-pd-accent-soft text-pd-accent-strong font-semibold'
                                    : 'text-pd-neutral hover:bg-pd-head hover:text-pd-ink',
                            )}
                        >
                            {screen.label}
                        </Link>
                    </li>
                );
            })}
        </ul>
    );
}

/** Marque : pastille dorée. */
export function BrandMark({ className }: { className?: string }) {
    return (
        <span
            className={cn('bg-pd-accent flex size-9 items-center justify-center rounded-[10px] text-[15px] font-bold text-white', className)}
            aria-hidden
        >
            PD
        </span>
    );
}

import { cn } from '@/lib/utils';
import { type NavGroup } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Banknote,
    BellRing,
    Boxes,
    CakeSlice,
    CalendarClock,
    ChefHat,
    ClipboardCheck,
    ClipboardList,
    ClipboardPen,
    Factory,
    Flame,
    HandCoins,
    Handshake,
    House,
    LayoutDashboard,
    LineChart,
    ListChecks,
    LockKeyhole,
    type LucideIcon,
    MapPin,
    Milk,
    NotebookPen,
    PackageCheck,
    PackageOpen,
    Receipt,
    ReceiptText,
    ScrollText,
    Settings,
    ShieldCheck,
    ShoppingBasket,
    ShoppingCart,
    Split,
    Store,
    Tags,
    Target,
    Trash2,
    TrendingUp,
    Truck,
    Users,
    Warehouse,
    Wheat,
} from 'lucide-react';

export const GROUP_ICONS: Record<NavGroup['key'], LucideIcon> = {
    pilotage: LayoutDashboard,
    production: ChefHat,
    stocks: Boxes,
    shop: Store,
    commercial: Handshake,
    purchasing: ReceiptText,
    admin: Settings,
};

/**
 * Icône de chaque écran : la même dans le panneau de sous-menu, le tiroir et
 * l'en-tête de la page (PageHeader). Lucide, taille 16 px dans les menus,
 * 20 px dans les en-têtes, épaisseur par défaut partout.
 */
export const SCREEN_ICONS: Record<string, LucideIcon> = {
    home: House,
    overview: LayoutDashboard,
    production: Factory,
    targets: Target,
    todo: ListChecks,
    orders: NotebookPen,
    material_requests: ClipboardPen,
    dairy_requests: Milk,
    dispatch: Split,
    arrivals: PackageCheck,
    materials: PackageCheck,
    kneading: Wheat,
    oven: Flame,
    my_batches: ClipboardList,
    scraps: Trash2,
    yields: TrendingUp,
    workshop_run: CakeSlice,
    expiries: CalendarClock,
    workshop_stock: Warehouse,
    stock: Boxes,
    movements: ArrowLeftRight,
    deliveries: Truck,
    issues: PackageOpen,
    counts: ClipboardCheck,
    shelf: ShoppingBasket,
    evolution: LineChart,
    alerts: BellRing,
    register: ShoppingCart,
    sales: Receipt,
    my_sales: ScrollText,
    cash_sessions: Banknote,
    cash_blocks: LockKeyhole,
    handovers: HandCoins,
    products: Tags,
    recipes: ClipboardList,
    users: Users,
    roles: ShieldCheck,
    sites: MapPin,
};

/** Repère vertical orange (3 px, arrondi) de l'élément actif, posé contre son bord gauche. */
export function ActiveMark({ className }: { className?: string }) {
    return <span aria-hidden className={cn('bg-pd-accent pointer-events-none absolute inset-y-1.5 w-[3px] rounded-full', className)} />;
}

/** Chemin sans requête ni ancre. */
export function pathOf(url: string): string {
    return url.split(/[?#]/)[0];
}

export function isScreenActive(currentUrl: string, screenUrl: string): boolean {
    const current = pathOf(currentUrl);

    return current === screenUrl || current.startsWith(`${screenUrl}/`);
}

/** URL de l'écran actif d'une liste : la correspondance la plus longue (« /stocks/movements » l'emporte sur « /stocks »). */
export function activeScreenUrl(screens: { url: string }[], currentUrl: string): string | null {
    return screens
        .filter((s) => isScreenActive(currentUrl, s.url))
        .reduce<string | null>((best, s) => (best && best.length >= s.url.length ? best : s.url), null);
}

export function activeGroupKey(groups: NavGroup[], currentUrl: string): NavGroup['key'] | null {
    return groups.find((g) => g.screens.some((s) => isScreenActive(currentUrl, s.url)))?.key ?? null;
}

/** Liste des écrans d'un groupe (panneau de sous-menu et tiroir mobile). */
export function ScreenList({ group, currentUrl, onNavigate }: { group: NavGroup; currentUrl: string; onNavigate?: () => void }) {
    const focus = usePage<{ demoFocus?: { id: string } | null }>().props.demoFocus;
    const scoped = ['stock', 'movements', 'evolution', 'production', 'sales'];
    const activeUrl = activeScreenUrl(group.screens, currentUrl);

    return (
        <ul className="grid gap-0.5">
            {group.screens.map((screen) => {
                const active = screen.url === activeUrl;
                const Icon = SCREEN_ICONS[screen.key] ?? GROUP_ICONS[group.key];

                return (
                    <li key={screen.key}>
                        <Link
                            href={focus && scoped.includes(screen.key) ? route(screen.route, { site: focus.id }) : screen.url}
                            onClick={onNavigate}
                            aria-current={active ? 'page' : undefined}
                            className={cn(
                                'touch:py-3 relative flex items-center gap-2.5 rounded-[10px] px-3 py-2 text-sm transition-colors',
                                active
                                    ? 'bg-pd-accent-soft text-pd-accent-strong font-semibold'
                                    : 'text-pd-neutral hover:bg-pd-head hover:text-pd-ink',
                            )}
                        >
                            {active && <ActiveMark className="left-0" />}
                            <Icon className="size-4 shrink-0" aria-hidden />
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

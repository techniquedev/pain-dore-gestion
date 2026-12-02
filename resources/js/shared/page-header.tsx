import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

/**
 * Titre de page et sous-titre gris, actions à droite. L'icône du module (la
 * même que dans le menu, voir SCREEN_ICONS) est posée dans un carré arrondi
 * #FFF3E6, tracé #C96A12.
 */
export function PageHeader({
    title,
    subtitle,
    actions,
    icon: Icon,
}: {
    title: string;
    subtitle?: ReactNode;
    actions?: ReactNode;
    icon?: LucideIcon;
}) {
    return (
        <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div className="flex min-w-0 items-center gap-3">
                {Icon && (
                    <span
                        className="bg-pd-accent-soft text-pd-accent-strong flex size-10 shrink-0 items-center justify-center rounded-[10px]"
                        aria-hidden
                    >
                        <Icon className="size-5" />
                    </span>
                )}
                <div className="min-w-0">
                    <h1 className="text-pd-ink text-2xl font-bold tracking-tight">{title}</h1>
                    {subtitle && <p className="text-pd-muted mt-1 text-sm">{subtitle}</p>}
                </div>
            </div>
            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}

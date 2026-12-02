import { cn } from '@/lib/utils';
import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';
import { TONE_CIRCLE } from './tone';

/** État vide : icône dans un cercle teinté, une phrase, et une action si l'utilisateur en a le droit. */
export function EmptyState({
    icon: Icon,
    children,
    action,
    className,
}: {
    icon: LucideIcon;
    children: ReactNode;
    action?: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('flex flex-col items-center gap-3 py-4 text-center', className)}>
            <span className={cn('flex size-12 items-center justify-center rounded-full', TONE_CIRCLE.accent)} aria-hidden>
                <Icon className="size-5" />
            </span>
            <p className="text-pd-neutral max-w-sm text-sm">{children}</p>
            {action}
        </div>
    );
}

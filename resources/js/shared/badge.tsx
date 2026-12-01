import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

export type BadgeVariant = 'success' | 'warning' | 'neutral' | 'danger' | 'info';

const variants: Record<BadgeVariant, string> = {
    success: 'bg-pd-success-soft text-pd-success',
    warning: 'bg-pd-warning-soft text-pd-warning',
    neutral: 'bg-pd-neutral-soft text-pd-neutral',
    danger: 'bg-pd-danger-soft text-pd-danger',
    info: 'bg-pd-info-soft text-pd-info',
};

/** Pastille (rayon 999), 12px / 600. */
export function Badge({ variant = 'neutral', className, children }: { variant?: BadgeVariant; className?: string; children: ReactNode }) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap',
                variants[variant],
                className,
            )}
        >
            {children}
        </span>
    );
}

import { cn } from '@/lib/utils';
import { forwardRef, type ReactNode, type SelectHTMLAttributes } from 'react';

/** Libellé, champ, aide et message d'erreur. */
export function Field({
    id,
    label,
    hint,
    error,
    children,
    className,
}: {
    id: string;
    label: string;
    hint?: string;
    error?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('grid gap-1.5', className)}>
            <label htmlFor={id} className="text-pd-neutral text-[13px] font-medium">
                {label}
            </label>
            {children}
            {hint && !error && <p className="text-pd-muted text-xs">{hint}</p>}
            {error && <p className="text-pd-danger text-xs font-medium">{error}</p>}
        </div>
    );
}

/** Liste déroulante native (fiable sur tablette et sans JavaScript tiers). */
export const NativeSelect = forwardRef<HTMLSelectElement, SelectHTMLAttributes<HTMLSelectElement>>(({ className, children, ...props }, ref) => (
    <select
        ref={ref}
        className={cn(
            'border-input text-pd-ink focus-visible:ring-pd-accent touch:h-11 h-10 w-full rounded-md border bg-white px-3 text-sm focus-visible:ring-2 focus-visible:outline-none disabled:opacity-50',
            className,
        )}
        {...props}
    >
        {children}
    </select>
));
NativeSelect.displayName = 'NativeSelect';

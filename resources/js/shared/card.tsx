import { cn } from '@/lib/utils';
import { type HTMLAttributes, type ReactNode } from 'react';

interface CardProps extends Omit<HTMLAttributes<HTMLDivElement>, 'title'> {
    title?: ReactNode;
    actions?: ReactNode;
}

/** Carte blanche, rayon 14px, bordure 1px, marge 20px 24px, sans ombre. */
export function Card({ title, actions, className, children, ...props }: CardProps) {
    return (
        <div className={cn('border-pd-line rounded-[14px] border bg-white px-6 py-5', className)} {...props}>
            {(title || actions) && (
                <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                    {title && <h2 className="text-pd-ink text-[15px] font-semibold">{title}</h2>}
                    {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                </div>
            )}
            {children}
        </div>
    );
}

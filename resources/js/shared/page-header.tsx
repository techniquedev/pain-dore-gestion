import { type ReactNode } from 'react';

/** Titre de page et sous-titre gris, actions à droite. */
export function PageHeader({ title, subtitle, actions }: { title: string; subtitle?: ReactNode; actions?: ReactNode }) {
    return (
        <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 className="text-pd-ink text-2xl font-bold tracking-tight">{title}</h1>
                {subtitle && <p className="text-pd-muted mt-1 text-sm">{subtitle}</p>}
            </div>
            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}

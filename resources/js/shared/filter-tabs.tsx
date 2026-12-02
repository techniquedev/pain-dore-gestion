import { cn } from '@/lib/utils';

interface FilterTabsProps<T extends string> {
    options: { value: T; label: string; count: number }[];
    value: T;
    onChange: (value: T) => void;
    label: string;
    className?: string;
}

/** Onglets de filtre avec compteurs au-dessus d'une liste : « Toutes (12) · Sous le minimum (3) · Rupture (0) ». */
export function FilterTabs<T extends string>({ options, value, onChange, label, className }: FilterTabsProps<T>) {
    return (
        <div role="tablist" aria-label={label} className={cn('border-pd-line mb-3 flex gap-1 overflow-x-auto border-b', className)}>
            {options.map((o) => {
                const active = o.value === value;

                return (
                    <button
                        key={o.value}
                        type="button"
                        role="tab"
                        aria-selected={active}
                        onClick={() => onChange(o.value)}
                        className={cn(
                            'focus-visible:ring-pd-accent touch:min-h-11 -mb-px flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2 text-sm whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:outline-none',
                            active
                                ? 'border-pd-accent text-pd-accent-strong font-semibold'
                                : 'text-pd-muted hover:text-pd-ink border-transparent font-medium',
                        )}
                    >
                        {o.label}
                        <span
                            className={cn(
                                'rounded-full px-1.5 text-xs font-semibold tabular-nums',
                                active ? 'bg-pd-accent-soft text-pd-accent-strong' : 'bg-pd-neutral-soft text-pd-neutral',
                            )}
                        >
                            {o.count}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

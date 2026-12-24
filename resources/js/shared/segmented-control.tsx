import { cn } from '@/lib/utils';

interface SegmentedControlProps<T extends string> {
    options: { value: T; label: string }[];
    value: T;
    onChange: (value: T) => void;
    label?: string;
    className?: string;
}

/** Choix exclusif : l'option active est en #C96A12 sur #FFF3E6, rayon 10px. */
export function SegmentedControl<T extends string>({ options, value, onChange, label, className }: SegmentedControlProps<T>) {
    return (
        <div
            role="radiogroup"
            aria-label={label}
            className={cn('border-pd-line inline-flex max-w-full flex-wrap gap-1 rounded-[12px] border bg-white p-1', className)}
        >
            {options.map((o) => {
                const active = o.value === value;

                return (
                    <button
                        key={o.value}
                        type="button"
                        role="radio"
                        aria-checked={active}
                        onClick={() => onChange(o.value)}
                        className={cn(
                            'focus-visible:ring-pd-accent touch:min-h-11 rounded-[10px] px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:outline-none',
                            active ? 'bg-pd-accent-soft text-pd-accent-strong font-semibold' : 'text-pd-muted hover:text-pd-ink',
                        )}
                    >
                        {o.label}
                    </button>
                );
            })}
        </div>
    );
}

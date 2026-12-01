import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';
import { Card } from './card';

interface KpiCardProps {
    label: string;
    value?: ReactNode;
    sub?: ReactNode;
    /** false : l'indicateur arrive avec une prochaine livraison (texte gris). */
    available?: boolean;
    /** Texte affiché quand available = false, ex. « Disponible en S3 ». */
    availableLabel?: string;
    className?: string;
}

export function KpiCard({ label, value, sub, available = true, availableLabel = 'Disponible prochainement', className }: KpiCardProps) {
    return (
        <Card className={cn('flex flex-col gap-1', className)}>
            <span className="text-[13px] font-medium text-pd-muted">{label}</span>
            {available ? (
                <>
                    <span className="text-[30px] leading-tight font-bold text-pd-ink">{value}</span>
                    {sub && <span className="text-[13px] text-pd-muted">{sub}</span>}
                </>
            ) : (
                <span className="mt-2 text-[15px] font-medium text-pd-muted">{availableLabel}</span>
            )}
        </Card>
    );
}

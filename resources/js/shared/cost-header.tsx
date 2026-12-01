import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { Info } from 'lucide-react';

/** Périmètre du coût de revient jusqu'au CMP des achats (S6) : matières seules. */
export const COST_OF_GOODS_HINT = "Coût des matières selon la fiche technique et les coûts de référence (hors main-d'œuvre et énergie)";

/** En-tête de colonne « Coût de revient » avec son infobulle. */
export function CostHeader() {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <span className="inline-flex cursor-help items-center gap-1" tabIndex={0} aria-label={`Coût de revient : ${COST_OF_GOODS_HINT}`}>
                    Coût de revient
                    <Info className="size-3.5" aria-hidden="true" />
                </span>
            </TooltipTrigger>
            <TooltipContent className="max-w-xs">{COST_OF_GOODS_HINT}</TooltipContent>
        </Tooltip>
    );
}

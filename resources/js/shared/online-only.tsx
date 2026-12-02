import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { useOnline } from '@/pwa/online-status';
import { cloneElement, type MouseEvent, type ReactElement, type ReactNode } from 'react';

/** Hors connexion, l'application est en lecture seule (la file d'attente d'écriture viendra plus tard). */
export const OFFLINE_HINT = 'Indisponible hors connexion';

type ActionProps = {
    className?: string;
    onClick?: (event: MouseEvent<HTMLElement>) => void;
    'aria-disabled'?: boolean;
};

/**
 * Enveloppe un bouton ou un lien d'écriture (Nouveau mouvement, Enregistrer, Désactiver…).
 * Hors connexion : désactivé (aria-disabled, le clic ne fait rien), mais toujours focalisable pour
 * que l'infobulle « Indisponible hors connexion » s'affiche au survol, au toucher et au clavier.
 */
export function OnlineOnly({ children, hint = OFFLINE_HINT }: { children: ReactElement<ActionProps>; hint?: string }) {
    const online = useOnline();
    if (online) return children;

    const blocked = cloneElement(children, {
        'aria-disabled': true,
        className: cn(children.props.className, 'cursor-not-allowed opacity-50'),
        onClick: (event: MouseEvent<HTMLElement>) => {
            event.preventDefault();
            event.stopPropagation();
        },
    });

    return (
        <Tooltip>
            <TooltipTrigger asChild>{blocked}</TooltipTrigger>
            <TooltipContent>{hint}</TooltipContent>
        </Tooltip>
    );
}

/**
 * Enveloppe les champs d'un formulaire d'écriture : hors connexion, tous ses champs et boutons sont
 * désactivés d'un coup (fieldset disabled) et un message le dit. `disabled` garde la règle propre à
 * l'écran (droits), qui s'ajoute à celle de la connexion.
 */
export function OnlineFieldset({ children, className, disabled = false }: { children: ReactNode; className?: string; disabled?: boolean }) {
    const online = useOnline();

    return (
        <fieldset disabled={disabled || !online} className={cn('m-0 grid min-w-0 gap-5 border-0 p-0', className)}>
            {!online && !disabled && (
                <p role="status" className="bg-pd-warning-soft text-pd-warning rounded-[10px] px-3 py-2 text-[13px] font-medium">
                    {OFFLINE_HINT} : consultation uniquement.
                </p>
            )}
            {children}
        </fieldset>
    );
}

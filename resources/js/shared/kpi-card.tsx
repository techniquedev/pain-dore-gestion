import { cn } from '@/lib/utils';
import { type CSSProperties, type ReactNode } from 'react';
import { Card } from './card';

interface KpiCardProps {
    label: string;
    value?: ReactNode;
    /** Unité affichée en petit et en gris après la valeur. Déduite de « 418 000 FCFA » si absente. */
    unit?: string;
    sub?: ReactNode;
    /** false : l'indicateur arrive avec une prochaine livraison (texte gris). */
    available?: boolean;
    /** Texte affiché quand available = false, ex. « Disponible en S3 ». */
    availableLabel?: string;
    className?: string;
}

const NBSP = String.fromCharCode(0xa0);
/** Nombre suivi d'une unité séparée par une espace, insécable ou non (\s la couvre) : « 4 064 311 FCFA », « 12,5 EPS ». */
const WITH_UNIT = /^(-?[\d\s.,]*\d)\s([^\d\s]+)$/;

/**
 * Carte d'indicateur. Dans une grille, les cartes d'une même ligne ont la même
 * hauteur (étirement de la grille) et leurs valeurs sont alignées : dès deux
 * colonnes (sm), le libellé réserve deux lignes et la valeur occupe une zone de
 * hauteur fixe, alignée en bas. La valeur tient toujours sur une ligne : sa
 * taille (20 à 30 px) suit la largeur de la carte et la longueur du texte.
 */
export function KpiCard({ label, value, unit, sub, available = true, availableLabel = 'Disponible prochainement', className }: KpiCardProps) {
    let main = value;
    let suffix = unit;
    if (suffix === undefined && typeof value === 'string') {
        const match = WITH_UNIT.exec(value);
        if (match) {
            main = match[1];
            suffix = match[2];
        }
    }

    return (
        <Card className={cn('flex flex-col', className)}>
            <span className="text-pd-muted line-clamp-2 text-[13px] font-medium sm:min-h-[2lh]" title={label}>
                {label}
            </span>
            {available ? (
                <>
                    <div className="@container mt-1 flex min-h-[38px] min-w-0 items-end">
                        <span
                            className="text-pd-ink block w-full overflow-hidden leading-tight font-bold text-ellipsis whitespace-nowrap tabular-nums"
                            style={valueSize(main, suffix)}
                        >
                            {main}
                            {suffix && (
                                <>
                                    {NBSP}
                                    <span className="text-pd-muted text-[0.6em] font-semibold">{suffix}</span>
                                </>
                            )}
                        </span>
                    </div>
                    {sub && <span className="text-pd-muted mt-1 text-[13px]">{sub}</span>}
                </>
            ) : (
                <span className="text-pd-muted mt-2 text-[15px] font-medium">{availableLabel}</span>
            )}
        </Card>
    );
}

/**
 * Taille de police : 30 px au plus, 20 px au moins, et entre les deux la plus
 * grande qui fait tenir le texte dans la largeur de la carte (unités cqi).
 * La largeur du texte est estimée en em : chiffre ≈ 0,62, espace ≈ 0,3,
 * unité à 60 % ≈ 0,4 par lettre.
 */
function valueSize(main: ReactNode, unit: string | undefined): CSSProperties {
    if (typeof main !== 'string' && typeof main !== 'number') {
        return { fontSize: 'clamp(20px, 12cqi, 30px)' };
    }
    const text = String(main);
    const spaces = (text.match(/\s/g) ?? []).length;
    let ems = (text.length - spaces) * 0.62 + spaces * 0.3;
    if (unit) {
        ems += 0.3 + unit.length * 0.4;
    }
    // 4 % de marge pour les écarts de métrique entre polices et navigateurs.
    const perEm = Math.max(ems * 1.04, 1);

    return { fontSize: `clamp(20px, calc(100cqi / ${perEm.toFixed(2)}), 30px)` };
}

/**
 * État visuel d'une ligne ou d'une carte, traduit en couleurs pd-* :
 * vert = disponible / actif, orange = sous le minimum / verrouillé,
 * rouge = rupture / désactivé, gris = neutre.
 */
export type Tone = 'success' | 'warning' | 'danger' | 'neutral';

/** Trait de 4 px à gauche des lignes de tableau. */
export const TONE_BAR: Record<Tone, string> = {
    success: 'bg-pd-success',
    warning: 'bg-pd-accent',
    danger: 'bg-pd-danger',
    neutral: 'bg-pd-muted/40',
};

/** Cercle teinté des icônes (cartes d'action, états vides). */
export const TONE_CIRCLE: Record<Tone | 'accent', string> = {
    success: 'bg-pd-success-soft text-pd-success',
    warning: 'bg-pd-warning-soft text-pd-accent-strong',
    danger: 'bg-pd-danger-soft text-pd-danger',
    neutral: 'bg-pd-neutral-soft text-pd-neutral',
    accent: 'bg-pd-accent-soft text-pd-accent-strong',
};

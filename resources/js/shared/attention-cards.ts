import { type Attention } from '@/types';
import { ArrowLeftRight, LockKeyhole, TriangleAlert } from 'lucide-react';
import { type ActionCardData } from './action-cards';
import { timeAgo } from './format';

/**
 * Cartes d'action de l'accueil, construites uniquement à partir des données
 * reçues : une carte n'existe que si elle a un sens pour le rôle et les données.
 */

export function belowMinimumCard(count: number, href: string): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'below',
        icon: TriangleAlert,
        tone: 'warning',
        text: count === 1 ? '1 matière est sous son minimum.' : `${count} matières sont sous leur minimum.`,
        action: { label: 'Voir les stocks', href },
    };
}

/** Pour qui peut enregistrer un mouvement. */
export function lastMovementCard(attention: Attention, onNew: () => void): ActionCardData {
    return {
        key: 'movement',
        icon: ArrowLeftRight,
        tone: 'accent',
        text: attention.last_movement_at
            ? `Dernier mouvement ${timeAgo(attention.last_movement_at)}.`
            : 'Aucun mouvement de stock enregistré pour le moment.',
        action: { label: 'Nouveau mouvement', onClick: onNew, onlineOnly: true },
    };
}

export function lockedAccountsCard(attention: Attention): ActionCardData | null {
    const count = attention.locked_accounts ?? 0;
    if (count <= 0) return null;

    return {
        key: 'locked',
        icon: LockKeyhole,
        tone: 'warning',
        text: count === 1 ? '1 compte est verrouillé.' : `${count} comptes sont verrouillés.`,
        action: {
            label: attention.can_unlock ? 'Débloquer' : 'Voir les comptes',
            href: route('admin.users.index', { etat: 'verrouilles' }),
        },
    };
}

export function compact(cards: (ActionCardData | null)[]): ActionCardData[] {
    return cards.filter((c): c is ActionCardData => c !== null);
}

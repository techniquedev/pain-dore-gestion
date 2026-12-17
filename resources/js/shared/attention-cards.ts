import { type Attention } from '@/types';
import { ArrowLeftRight, CalendarClock, Flame, HandCoins, LockKeyhole, PackageCheck, TriangleAlert, Truck } from 'lucide-react';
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

/** Bons à envoyer (magasinier général) ou à réceptionner (gérant, agent commercial). */
export function pendingDeliveriesCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'deliveries',
        icon: Truck,
        tone: 'accent',
        text: count === 1 ? '1 bon de livraison vous attend.' : `${count} bons de livraison vous attendent.`,
        action: { label: 'Voir les bons', href: route('stocks.deliveries.index') },
    };
}

/** Bons de sortie que l'atelier doit confirmer. */
export function pendingIssuesCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'issues',
        icon: PackageCheck,
        tone: 'accent',
        text: count === 1 ? '1 bon de sortie est à confirmer.' : `${count} bons de sortie sont à confirmer.`,
        action: { label: 'Réceptionner', href: route('production.materials') },
    };
}

/** Lots à mettre au four ou à déclarer cuits. */
export function ovenCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'oven',
        icon: Flame,
        tone: 'accent',
        text: count === 1 ? '1 lot attend sa cuisson.' : `${count} lots attendent leur cuisson.`,
        action: { label: 'Voir la cuisson', href: route('production.oven') },
    };
}

/** Gérant : lots de son site à J-2 ou J-1 de leur date limite. */
export function expiriesCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'expiries',
        icon: CalendarClock,
        tone: 'warning',
        text: count === 1 ? '1 alerte de péremption est ouverte.' : `${count} alertes de péremption sont ouvertes.`,
        action: { label: 'Voir les alertes', href: route('alerts.index') },
    };
}

/** Gérant : fond trouvé à l’ouverture d’une caisse différent du fond laissé à la clôture précédente. */
export function openingGapsCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'opening-gaps',
        icon: HandCoins,
        tone: 'warning',
        text:
            count === 1
                ? '1 écart de fond à l’ouverture d’une caisse est ouvert.'
                : `${count} écarts de fond à l’ouverture des caisses sont ouverts.`,
        action: { label: 'Voir les alertes', href: route('alerts.index') },
    };
}

/** Gérant et Direction : remises des vendeurs que personne n’a confirmées ; gérant : remises à verser ; Direction : versements à compter. */
export function pendingHandoversCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'handovers',
        icon: HandCoins,
        tone: 'accent',
        text: count === 1 ? '1 remise de recette attend votre action.' : `${count} remises de recettes attendent votre action.`,
        action: { label: 'Voir les remises', href: route('shop.handovers.index') },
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

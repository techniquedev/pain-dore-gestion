import { type Attention } from '@/types';
import {
    ArrowLeftRight,
    CalendarClock,
    ClipboardPen,
    Flame,
    HandCoins,
    LockKeyhole,
    Milk,
    NotebookPen,
    PackageCheck,
    Split,
    TriangleAlert,
    Truck,
    Wheat,
} from 'lucide-react';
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

/** Boulanger : pâtons faits, pas encore remis à l'enfourneur. */
export function doughCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'dough',
        icon: Wheat,
        tone: 'accent',
        text: count === 1 ? '1 lot de pâtons est à remettre à l’enfourneur.' : `${count} lots de pâtons sont à remettre à l’enfourneur.`,
        action: { label: 'Voir mes lots', href: route('production.mine') },
    };
}

/** Enfourneur, pâtissier, producteur laitier : lots à répartir entre les sites. */
export function dispatchCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'dispatch',
        icon: Split,
        tone: 'accent',
        text: count === 1 ? '1 lot est à répartir par site.' : `${count} lots sont à répartir par site.`,
        action: { label: 'Répartir', href: route('production.dispatch') },
    };
}

/** Boulanger, pâtissier : commandes de leur atelier pas encore prêtes. */
export function ordersCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'orders',
        icon: NotebookPen,
        tone: 'accent',
        text: count === 1 ? '1 commande est à préparer.' : `${count} commandes sont à préparer.`,
        action: { label: 'Voir à produire', href: route('production.todo') },
    };
}

/** Gérant, agent commercial : production envoyée à leur site, à compter. */
export function arrivalsCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'arrivals',
        icon: PackageCheck,
        tone: 'accent',
        text: count === 1 ? '1 envoi de la production est à réceptionner.' : `${count} envois de la production sont à réceptionner.`,
        action: { label: 'Réceptionner', href: route('production.arrivals') },
    };
}

/** Producteur laitier : demandes validées par la direction, pas encore livrées. */
export function dairyToProduceCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'dairy',
        icon: Milk,
        tone: 'accent',
        text: count === 1 ? '1 demande de produits laitiers est à servir.' : `${count} demandes de produits laitiers sont à servir.`,
        action: { label: 'Voir les demandes', href: route('production.dairy') },
    };
}

/** Direction : demandes de produits laitiers des gérants, à valider. */
export function dairyRequestsCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'dairy-requests',
        icon: Milk,
        tone: 'accent',
        text: count === 1 ? '1 demande de produits laitiers est à valider.' : `${count} demandes de produits laitiers sont à valider.`,
        action: { label: 'Décider', href: route('production.dairy') },
    };
}

/** Magasinier général : demandes de matières qui attendent un bon de sortie. */
export function requestsCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'requests',
        icon: ClipboardPen,
        tone: 'accent',
        text: count === 1 ? '1 demande de matières est à préparer.' : `${count} demandes de matières sont à préparer.`,
        action: { label: 'Préparer', href: route('stocks.issues.index') },
    };
}

/** Responsable de production : alertes de production ouvertes sur son site. */
export function productionAlertsCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'production-alerts',
        icon: TriangleAlert,
        tone: 'warning',
        text: count === 1 ? '1 alerte de production est ouverte.' : `${count} alertes de production sont ouvertes.`,
        action: { label: 'Voir les alertes', href: route('alerts.index') },
    };
}

/** Enfourneur : pâtons à confirmer ou lots à déclarer cuits. */
export function ovenCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'oven',
        icon: Flame,
        tone: 'accent',
        text: count === 1 ? '1 lot vous attend au four.' : `${count} lots vous attendent au four.`,
        action: { label: 'Voir le four', href: route('production.oven') },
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

/** Contrôleur : caisses de son site à débloquer. */
export function blockedRegistersCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'blocked-registers',
        icon: LockKeyhole,
        tone: 'warning',
        text: count === 1 ? '1 caisse est bloquée.' : `${count} caisses sont bloquées.`,
        action: { label: 'Voir les caisses bloquées', href: route('shop.blocks.index') },
    };
}

/** Contrôleur : alertes de caisse ouvertes sur son site. */
export function cashAlertsCard(count: number): ActionCardData | null {
    if (count <= 0) return null;

    return {
        key: 'cash-alerts',
        icon: TriangleAlert,
        tone: 'warning',
        text: count === 1 ? '1 alerte de caisse est ouverte.' : `${count} alertes de caisse sont ouvertes.`,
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

/** Profil de l'utilisateur connecté (HandleInertiaRequests). */
export interface User {
    id: string;
    name: string;
    email: string;
    role_label: string | null;
    site_name: string | null;
    permissions: string[];
}

export interface Auth {
    user: User;
}

export interface NavScreen {
    key: string;
    label: string;
    url: string;
    route: string;
}

/** Groupe de la barre d'icônes : n'existe que si l'utilisateur a au moins un écran dedans. */
export interface NavGroup {
    key: 'pilotage' | 'production' | 'stocks' | 'shop' | 'commercial' | 'purchasing' | 'admin';
    label: string;
    screens: NavScreen[];
}

/** Données des cartes d'action de l'accueil (null = carte sans objet pour l'utilisateur). */
export interface Attention {
    last_movement_at: string | null;
    locked_accounts: number | null;
    can_unlock: boolean;
}

export interface DemoAccount {
    id: string;
    name: string;
}

export interface SharedData {
    demoFocus?: { id: string; code: string; name: string } | null;
    demoAccounts?: DemoAccount[];
    name: string;
    /** Nom du site de l'instance (PAIN_DORE_SITE_LABEL), affiché à la connexion. */
    siteLabel?: string | null;
    auth: Auth;
    navigation: NavGroup[];
    flash: { success: string | null };
    /** Présent quand la page vient du cache hors connexion (public/sw-data.js) : date ISO de la réponse. */
    offline_cached_at?: string;
    errors: Record<string, string>;
    [key: string]: unknown;
}

export interface Option {
    value: string;
    label: string;
}

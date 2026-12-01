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

export interface SharedData {
    name: string;
    auth: Auth;
    navigation: NavGroup[];
    flash: { success: string | null };
    errors: Record<string, string>;
    [key: string]: unknown;
}

export interface Option {
    value: string;
    label: string;
}

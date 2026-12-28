<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

/**
 * Catalogue des écrans livrés et de la permission qui ouvre chacun.
 * Source unique pour la navigation, la page d'accueil et le tableau
 * « Rôles & droits » : un écran n'apparaît que si l'utilisateur a l'une de ses
 * permissions. Les écrans des lots suivants s'ajoutent ici quand ils sont livrés.
 */
final class Screens
{
    /** Groupes de la barre d'icônes, dans l'ordre d'affichage. */
    public const GROUPS = [
        'pilotage' => 'Pilotage',
        'production' => 'Production',
        'stocks' => 'Stocks',
        'shop' => 'Boutique',
        'commercial' => 'Commercial',
        'purchasing' => 'Achats & dépenses',
        'admin' => 'Administration',
    ];

    /**
     * « permissions » : l'une d'elles suffit à ouvrir l'écran.
     *
     * @return list<array{key: string, group: string, label: string, route: string, permissions: list<string>}>
     */
    public static function all(): array
    {
        return [
            ['key' => 'overview', 'group' => 'pilotage', 'label' => 'Tableau de bord', 'route' => 'overview', 'permissions' => [Permissions::ALL_SITES]],
            ['key' => 'alerts', 'group' => 'pilotage', 'label' => 'Alertes', 'route' => 'alerts.index', 'permissions' => [Permissions::ALERT_MANAGE, Permissions::EXPIRY_VIEW, Permissions::PRODUCTION_ALERT_VIEW, Permissions::CASH_ALERT_VIEW]],
            ['key' => 'production', 'group' => 'production', 'label' => 'Production', 'route' => 'production.index', 'permissions' => [Permissions::PRODUCTION_VIEW]],
            ['key' => 'targets', 'group' => 'production', 'label' => 'Objectifs du jour', 'route' => 'production.targets', 'permissions' => [Permissions::TARGET_MANAGE]],
            ['key' => 'todo', 'group' => 'production', 'label' => 'À produire', 'route' => 'production.todo', 'permissions' => [Permissions::BAKERY_OPERATE, Permissions::PASTRY_OPERATE]],
            ['key' => 'orders', 'group' => 'production', 'label' => 'Commandes', 'route' => 'production.orders', 'permissions' => [Permissions::ORDER_MANAGE, Permissions::ORDER_CREATE]],
            ['key' => 'material_requests', 'group' => 'production', 'label' => 'Demandes de matières', 'route' => 'production.requests', 'permissions' => [Permissions::MATERIAL_REQUEST]],
            ['key' => 'dairy_requests', 'group' => 'production', 'label' => 'Demandes de produits laitiers', 'route' => 'production.dairy', 'permissions' => [Permissions::DAIRY_REQUEST, Permissions::DAIRY_REQUEST_DECIDE, Permissions::DAIRY_OPERATE]],
            ['key' => 'materials', 'group' => 'production', 'label' => 'Réception des matières', 'route' => 'production.materials', 'permissions' => [Permissions::BAKERY_OPERATE, Permissions::PASTRY_OPERATE, Permissions::DAIRY_OPERATE]],
            ['key' => 'kneading', 'group' => 'production', 'label' => 'Nouvelle pétrissée', 'route' => 'production.kneading', 'permissions' => [Permissions::BAKERY_OPERATE]],
            ['key' => 'oven', 'group' => 'production', 'label' => 'Four', 'route' => 'production.oven', 'permissions' => [Permissions::OVEN_OPERATE]],
            ['key' => 'workshop_run', 'group' => 'production', 'label' => 'Nouvelle production', 'route' => 'production.run', 'permissions' => [Permissions::PASTRY_OPERATE, Permissions::DAIRY_OPERATE]],
            ['key' => 'dispatch', 'group' => 'production', 'label' => 'Répartition par site', 'route' => 'production.dispatch', 'permissions' => [Permissions::OVEN_OPERATE, Permissions::PASTRY_OPERATE, Permissions::DAIRY_OPERATE]],
            ['key' => 'my_batches', 'group' => 'production', 'label' => 'Mes lots', 'route' => 'production.mine', 'permissions' => [Permissions::BAKERY_OPERATE, Permissions::OVEN_OPERATE]],
            ['key' => 'expiries', 'group' => 'production', 'label' => 'Mes lots et péremptions', 'route' => 'production.expiries', 'permissions' => [Permissions::PASTRY_OPERATE, Permissions::DAIRY_OPERATE]],
            ['key' => 'scraps', 'group' => 'production', 'label' => 'Suivi des rebuts', 'route' => 'production.scraps', 'permissions' => [Permissions::BAKERY_OPERATE, Permissions::OVEN_OPERATE, Permissions::PASTRY_OPERATE, Permissions::DAIRY_OPERATE]],
            ['key' => 'yields', 'group' => 'production', 'label' => 'Historique et rendement', 'route' => 'production.yields', 'permissions' => [Permissions::BAKERY_OPERATE]],
            ['key' => 'workshop_stock', 'group' => 'production', 'label' => 'Stocks d’atelier', 'route' => 'production.stock', 'permissions' => [Permissions::BAKERY_OPERATE, Permissions::PASTRY_OPERATE, Permissions::DAIRY_OPERATE]],
            ['key' => 'stock', 'group' => 'stocks', 'label' => 'Magasin & stocks', 'route' => 'stocks.index', 'permissions' => [Permissions::STOCK_VIEW]],
            ['key' => 'movements', 'group' => 'stocks', 'label' => 'Mouvements', 'route' => 'stocks.movements', 'permissions' => [Permissions::STOCK_VIEW]],
            ['key' => 'deliveries', 'group' => 'stocks', 'label' => 'Bons de livraison', 'route' => 'stocks.deliveries.index', 'permissions' => [Permissions::DELIVERY_CREATE, Permissions::DELIVERY_SEND, Permissions::DELIVERY_RECEIVE]],
            ['key' => 'arrivals', 'group' => 'stocks', 'label' => 'Réception de la production', 'route' => 'production.arrivals', 'permissions' => [Permissions::DELIVERY_RECEIVE]],
            ['key' => 'issues', 'group' => 'stocks', 'label' => 'Sorties vers les ateliers', 'route' => 'stocks.issues.index', 'permissions' => [Permissions::ISSUE_CREATE]],
            ['key' => 'counts', 'group' => 'stocks', 'label' => 'Inventaire', 'route' => 'stocks.counts.index', 'permissions' => [Permissions::COUNT_MANAGE, Permissions::MOVEMENT_ADJUST]],
            ['key' => 'shelf', 'group' => 'stocks', 'label' => 'Mise en rayon', 'route' => 'stocks.shelf.index', 'permissions' => [Permissions::SHELF_STOCK, Permissions::SHELF_MOVE]],
            ['key' => 'evolution', 'group' => 'stocks', 'label' => 'Évolution', 'route' => 'stocks.evolution', 'permissions' => [Permissions::STOCK_VIEW]],
            ['key' => 'register', 'group' => 'shop', 'label' => 'Caisse', 'route' => 'shop.register', 'permissions' => [Permissions::SALE_CREATE]],
            ['key' => 'sales', 'group' => 'shop', 'label' => 'Tickets', 'route' => 'shop.sales.index', 'permissions' => [Permissions::SALE_CREATE, Permissions::SALE_VIEW]],
            ['key' => 'my_sales', 'group' => 'shop', 'label' => 'Mes ventes', 'route' => 'shop.my-sales', 'permissions' => [Permissions::SALE_CREATE, Permissions::SALE_VIEW]],
            ['key' => 'cash_sessions', 'group' => 'shop', 'label' => 'Sessions de caisse', 'route' => 'shop.sessions.index', 'permissions' => [Permissions::SALE_CREATE, Permissions::SESSION_CLOSE, Permissions::CASH_GAP_VIEW]],
            ['key' => 'cash_blocks', 'group' => 'shop', 'label' => 'Caisses bloquées', 'route' => 'shop.blocks.index', 'permissions' => [Permissions::CASH_BLOCK_VIEW]],
            ['key' => 'handovers', 'group' => 'shop', 'label' => 'Remise des recettes', 'route' => 'shop.handovers.index', 'permissions' => [Permissions::SALE_CREATE, Permissions::HANDOVER_CONFIRM, Permissions::REMITTANCE_CONFIRM]],
            ['key' => 'products', 'group' => 'admin', 'label' => 'Produits & tarifs', 'route' => 'admin.products.index', 'permissions' => [Permissions::PRICE_UPDATE, Permissions::RECIPE_VIEW, Permissions::PRODUCT_CREATE]],
            ['key' => 'users', 'group' => 'admin', 'label' => 'Utilisateurs', 'route' => 'admin.users.index', 'permissions' => [Permissions::USER_MANAGE, Permissions::USER_VIEW]],
            ['key' => 'roles', 'group' => 'admin', 'label' => 'Rôles & droits', 'route' => 'admin.roles.index', 'permissions' => [Permissions::ROLE_VIEW]],
            ['key' => 'sites', 'group' => 'admin', 'label' => 'Sites & emplacements', 'route' => 'admin.sites.index', 'permissions' => [Permissions::SITE_MANAGE, Permissions::SITE_VIEW]],
        ];
    }

    /**
     * Écrans ouverts par un ensemble de permissions.
     *
     * @param  array<string, true>|list<string>  $permissions
     * @return list<array{key: string, group: string, label: string, route: string, permissions: list<string>}>
     */
    public static function accessibleWith(array $permissions): array
    {
        $granted = array_is_list($permissions) ? array_fill_keys($permissions, true) : $permissions;

        return array_values(array_filter(
            self::all(),
            fn (array $screen) => array_intersect_key($granted, array_flip($screen['permissions'])) !== [],
        ));
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

/**
 * Catalogue des permissions et matrice des rôles par défaut (cahier des charges B.3).
 * Règle : le code vérifie une permission, jamais un nom de rôle.
 * Seules les permissions des modules livrés (Identity, Catalog, Inventory, Production, Sync)
 * existent : les rôles recevront les autres avec les lots suivants.
 */
final class Permissions
{
    // Identity
    public const USER_VIEW = 'identity.user.view';

    public const USER_MANAGE = 'identity.user.manage';

    public const ROLE_VIEW = 'identity.role.view';

    public const ROLE_ASSIGN = 'identity.role.assign';

    public const SITE_VIEW = 'identity.site.view';

    public const SITE_MANAGE = 'identity.site.manage';

    /**
     * Vue Direction : les permissions de l'utilisateur valent sur tous les sites
     * (et non sur ses seuls sites d'affectation), et il voit le tableau de bord DG.
     */
    public const ALL_SITES = 'identity.scope.all_sites';

    // Catalog
    public const PRODUCT_VIEW = 'catalog.product.view';

    public const PRODUCT_CREATE = 'catalog.product.create';

    public const PRODUCT_UPDATE = 'catalog.product.update';

    public const PRICE_UPDATE = 'catalog.price.update';

    /** Prix, coûts et valeurs en FCFA : sans elle, le serveur n'envoie aucun montant (voir MoneyGuard). */
    public const VALUE_VIEW = 'catalog.value.view';

    public const CATEGORY_MANAGE = 'catalog.category.manage';

    public const RECIPE_VIEW = 'catalog.recipe.view';

    public const RECIPE_MANAGE = 'catalog.recipe.manage';

    // Inventory
    public const STOCK_VIEW = 'inventory.level.view';

    public const MOVEMENT_IN = 'inventory.movement.in';

    public const MOVEMENT_OUT = 'inventory.movement.out';

    public const MOVEMENT_ADJUST = 'inventory.movement.adjust';

    public const COUNT_MANAGE = 'inventory.count.manage';

    public const TRANSFER_MANAGE = 'inventory.transfer.manage';

    public const STOCK_VIEW_ALL_SITES = 'inventory.level.view_all_sites';

    /** Produits finis et mouvements des bons de livraison dans les écrans de stock ; sans elle, matières premières seulement. */
    public const STOCK_VIEW_FINISHED = 'inventory.level.view_finished';

    public const MINIMUM_MANAGE = 'inventory.minimum.manage';

    // Bons de livraison : magasin central vers site
    public const DELIVERY_CREATE = 'inventory.delivery.create';

    public const DELIVERY_SEND = 'inventory.delivery.send';

    public const DELIVERY_RECEIVE = 'inventory.delivery.receive';

    public const DELIVERY_VIEW_SENT = 'inventory.delivery.view_sent';

    public const DELIVERY_VIEW_RECEIVED = 'inventory.delivery.view_received';

    /** Écarts et alertes. */
    public const ALERT_MANAGE = 'inventory.alert.manage';

    /** Lecture des alertes de péremption de ses sites (gérant) ; les traiter reste à la direction. */
    public const EXPIRY_VIEW = 'inventory.expiry.view';

    /** Sorties de matières du magasin vers les ateliers du site (US-20). */
    public const ISSUE_CREATE = 'inventory.issue.create';

    // Production : qui opère un atelier confirme aussi ses bons de sortie
    public const BAKERY_OPERATE = 'production.bakery.operate';

    public const PASTRY_OPERATE = 'production.pastry.operate';

    public const PRODUCTION_VIEW = 'production.batch.view';

    public const THRESHOLD_MANAGE = 'production.threshold.manage';

    // Sync
    public const CONFLICT_RESOLVE = 'sync.conflict.resolve';

    /** @return array<string, string> nom => libellé (interface en français) */
    public static function all(): array
    {
        return [
            self::USER_VIEW => 'Voir les comptes de son équipe',
            self::USER_MANAGE => 'Créer, désactiver et déverrouiller les comptes',
            self::ROLE_VIEW => 'Consulter les rôles et droits',
            self::ROLE_ASSIGN => 'Attribuer les rôles',
            self::SITE_VIEW => 'Consulter les sites et emplacements',
            self::SITE_MANAGE => 'Gérer les sites',
            self::ALL_SITES => 'Vue Direction : tous les sites',
            self::PRODUCT_VIEW => 'Consulter les produits',
            self::PRODUCT_CREATE => 'Créer des produits',
            self::PRODUCT_UPDATE => 'Modifier des produits',
            self::PRICE_UPDATE => 'Modifier les prix et les coûts de référence',
            self::VALUE_VIEW => 'Voir les prix, coûts et valeurs en FCFA',
            self::CATEGORY_MANAGE => 'Ajouter des catégories de produits',
            self::RECIPE_VIEW => 'Consulter les fiches techniques',
            self::RECIPE_MANAGE => 'Gérer les fiches techniques',
            self::STOCK_VIEW => 'Consulter les niveaux de stock',
            self::MOVEMENT_IN => 'Enregistrer des entrées de stock',
            self::MOVEMENT_OUT => 'Enregistrer des sorties de stock',
            self::MOVEMENT_ADJUST => 'Ajuster le stock',
            self::COUNT_MANAGE => 'Réaliser des inventaires',
            self::TRANSFER_MANAGE => 'Transférer entre sites',
            self::STOCK_VIEW_ALL_SITES => 'Voir le stock de tous les sites',
            self::STOCK_VIEW_FINISHED => 'Voir les produits finis et les livraisons dans les stocks',
            self::MINIMUM_MANAGE => 'Modifier les stocks minimums',
            self::DELIVERY_CREATE => 'Créer, modifier et annuler les bons de livraison, décider des modifications demandées',
            self::DELIVERY_SEND => 'Préparer et envoyer les bons de livraison',
            self::DELIVERY_RECEIVE => 'Réceptionner les livraisons de son site, à l’aveugle',
            self::DELIVERY_VIEW_SENT => 'Voir les quantités envoyées',
            self::DELIVERY_VIEW_RECEIVED => 'Voir les quantités reçues de tous les sites',
            self::ALERT_MANAGE => 'Voir les écarts et traiter les alertes',
            self::EXPIRY_VIEW => 'Voir les alertes de péremption de ses sites',
            self::ISSUE_CREATE => 'Sortir des matières vers les ateliers',
            self::BAKERY_OPERATE => 'Boulangerie : réception des matières, pétrissées et cuissons',
            self::PASTRY_OPERATE => 'Pâtisserie, yaourts et glaces : réception des matières et production',
            self::PRODUCTION_VIEW => 'Consulter la production de ses sites',
            self::THRESHOLD_MANAGE => 'Modifier les seuils de contrôle de la production',
            self::CONFLICT_RESOLVE => 'Résoudre les conflits de synchronisation',
        ];
    }

    /** @return array<string, array{label: string, permissions: list<string>}> */
    public static function defaultRoles(): array
    {
        $productsOnly = [self::PRODUCT_VIEW];
        $storekeeper = [
            self::PRODUCT_VIEW, self::STOCK_VIEW, self::STOCK_VIEW_FINISHED, self::MOVEMENT_IN, self::MOVEMENT_OUT,
            self::COUNT_MANAGE, self::TRANSFER_MANAGE,
        ];

        return [
            // Tout, sauf la saisie de production (B.3 : lecture et validation).
            'director' => ['label' => 'Directeur Général', 'permissions' => array_values(array_diff(
                array_keys(self::all()), [self::BAKERY_OPERATE, self::PASTRY_OPERATE],
            ))],
            'manager' => ['label' => 'Gérant', 'permissions' => [
                self::USER_VIEW, self::SITE_VIEW, self::PRODUCT_VIEW, self::RECIPE_VIEW, self::STOCK_VIEW, self::STOCK_VIEW_FINISHED, self::PRODUCTION_VIEW,
                self::EXPIRY_VIEW,
            ]],
            // Lecture seule des matières premières de tous les sites : ni produits finis, ni bons de livraison.
            'purchasing' => ['label' => 'Responsable Service Achats', 'permissions' => [
                self::PRODUCT_VIEW, self::STOCK_VIEW, self::STOCK_VIEW_ALL_SITES,
            ]],
            'central_storekeeper' => ['label' => 'Magasinier central', 'permissions' => [
                ...$storekeeper, self::PRODUCT_CREATE, self::PRODUCT_UPDATE, self::DELIVERY_SEND, self::DELIVERY_VIEW_SENT,
            ]],
            'site_storekeeper' => ['label' => 'Magasinier de site', 'permissions' => [...$storekeeper, self::ISSUE_CREATE]],
            // Un ou plusieurs par site : réception à l'aveugle, stock de son site en quantités seulement.
            'sales_agent' => ['label' => 'Agent commercial', 'permissions' => [
                self::PRODUCT_VIEW, self::STOCK_VIEW, self::STOCK_VIEW_FINISHED, self::DELIVERY_RECEIVE,
            ]],
            // Pétrissée et cuisson : le rôle enfourneur n'existe plus.
            'baker' => ['label' => 'Boulanger', 'permissions' => [self::PRODUCT_VIEW, self::BAKERY_OPERATE]],
            'pastry_operator' => ['label' => 'Pâtissier / Opératrice yaourts-glaces', 'permissions' => [self::PRODUCT_VIEW, self::PASTRY_OPERATE]],
            'shopkeeper' => ['label' => 'Boutiquier', 'permissions' => $productsOnly],
            'cashier' => ['label' => 'Caissière', 'permissions' => $productsOnly],
            'driver' => ['label' => 'Livreur', 'permissions' => $productsOnly],
        ];
    }

    /** Code du rôle attribué par user:create-admin. */
    public const BOOTSTRAP_ROLE = 'director';
}

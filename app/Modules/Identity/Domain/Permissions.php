<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

/**
 * Catalogue des permissions et matrice des rôles par défaut (cahier des charges B.3).
 * Règle : le code vérifie une permission, jamais un nom de rôle.
 * Seules les permissions des modules livrés (Identity, Catalog, Inventory, Production, Sales, Sync)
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

    /** Supprimer un article jamais utilisé, archiver les autres (direction, magasinier général). */
    public const PRODUCT_DELETE = 'catalog.product.delete';

    /** Voir les articles archivés et les réactiver (direction). */
    public const PRODUCT_RESTORE = 'catalog.product.restore';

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

    // Bons de livraison : site principal vers les autres sites
    public const DELIVERY_CREATE = 'inventory.delivery.create';

    public const DELIVERY_SEND = 'inventory.delivery.send';

    public const DELIVERY_RECEIVE = 'inventory.delivery.receive';

    public const DELIVERY_VIEW_SENT = 'inventory.delivery.view_sent';

    public const DELIVERY_VIEW_RECEIVED = 'inventory.delivery.view_received';

    /** Écarts et alertes. */
    public const ALERT_MANAGE = 'inventory.alert.manage';

    /** Lecture des alertes de péremption de ses sites (gérant) ; les traiter reste à la direction. */
    public const EXPIRY_VIEW = 'inventory.expiry.view';

    /** Lecture des alertes de production de ses sites (responsable de production). */
    public const PRODUCTION_ALERT_VIEW = 'inventory.alert.view_production';

    /** Prendre en charge et clôturer ces mêmes alertes ; toutes les autres (argent, livraisons, péremptions) restent à la direction. */
    public const PRODUCTION_ALERT_MANAGE = 'inventory.alert.manage_production';

    /** Lecture des alertes de caisse de ses sites : écarts de clôture, de fond et de remise (contrôleur). Les traiter reste à la direction. */
    public const CASH_ALERT_VIEW = 'inventory.alert.view_cash';

    /** Demandes de matières pour les ateliers de ses sites (responsable de production, ou direction en son absence, pour tous les sites) ; le magasinier général prépare le bon. */
    public const MATERIAL_REQUEST = 'inventory.request.create';

    /** Bons de sortie du magasin général vers les ateliers (US-20), sur demande seulement. */
    public const ISSUE_CREATE = 'inventory.issue.create';

    /** Sortie directe vers un atelier, sans demande : cas exceptionnel, avec un motif (direction). */
    public const ISSUE_DIRECT = 'inventory.issue.direct';

    /** Mise en rayon : du magasin général vers un emplacement du site principal. Sans effet sur les autres sites (MAIN_SITE_ONLY). */
    public const SHELF_STOCK = 'inventory.shelf.stock';

    /** Corriger un mauvais rangement : déplacer d'un emplacement à un autre du même site, avec un motif (direction). */
    public const SHELF_MOVE = 'inventory.shelf.move';

    /** Droits qui ne servent que sur le site principal : ailleurs, ils n'ouvrent aucun écran du menu. */
    public const MAIN_SITE_ONLY = [self::SHELF_STOCK];

    // Production : qui opère un atelier confirme aussi ses bons de sortie
    public const BAKERY_OPERATE = 'production.bakery.operate';

    /** Four : pâtons reçus, pains cuits, rebuts, répartition. Boulangerie seulement. */
    public const OVEN_OPERATE = 'production.oven.operate';

    public const PASTRY_OPERATE = 'production.pastry.operate';

    /** Yaourts et glaces : le producteur laitier, pour tous les sites. */
    public const DAIRY_OPERATE = 'production.dairy.operate';

    /** Demander des produits laitiers pour son site (gérant). */
    public const DAIRY_REQUEST = 'production.dairy_request.create';

    /** Valider ou refuser ces demandes (direction). */
    public const DAIRY_REQUEST_DECIDE = 'production.dairy_request.decide';

    public const PRODUCTION_VIEW = 'production.batch.view';

    /** Objectifs du jour, par site et par produit, sur ses sites de production. */
    public const TARGET_MANAGE = 'production.target.manage';

    /** Commandes de ses sites : saisir, modifier, annuler. */
    public const ORDER_MANAGE = 'production.order.manage';

    /** Saisir une commande en l'absence du responsable de production, et suivre celles qu'on a saisies. */
    public const ORDER_CREATE = 'production.order.create';

    public const THRESHOLD_MANAGE = 'production.threshold.manage';

    // Sales : qui vend tient sa propre caisse
    public const SALE_CREATE = 'sales.sale.create';

    public const SALE_VIEW = 'sales.sale.view';

    public const SALE_CANCEL = 'sales.sale.cancel';

    /** Montant attendu et écart des sessions de caisse (RG-10). Qui tient la caisse ne voit que l'attendu de sa propre session ouverte. */
    public const CASH_GAP_VIEW = 'sales.session.view_gaps';

    /** Caisse oubliée : clôturer celle d'un autre vendeur. */
    public const SESSION_CLOSE = 'sales.session.close_other';

    /** Remise des recettes : recevoir l'argent des vendeurs. Le gérant du site et la direction confirment chacun de leur côté. */
    public const HANDOVER_CONFIRM = 'sales.handover.confirm';

    /** Remise des recettes, côté direction : confirmer une remise en voyant le montant annoncé, et recevoir le versement du gérant. */
    public const REMITTANCE_CONFIRM = 'sales.remittance.confirm';

    /** Caisses bloquées et leur historique, montants compris (contrôleur sur son site, direction partout). */
    public const CASH_BLOCK_VIEW = 'sales.block.view';

    /** Débloquer une caisse après résolution physique : le contrôleur du site seulement, jamais la direction. */
    public const CASH_BLOCK_RELEASE = 'sales.block.release';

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
            self::PRODUCT_DELETE => 'Supprimer ou archiver des produits',
            self::PRODUCT_RESTORE => 'Voir et réactiver les produits archivés',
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
            self::PRODUCTION_ALERT_VIEW => 'Voir les alertes de production de ses sites',
            self::PRODUCTION_ALERT_MANAGE => 'Traiter les alertes de production de ses sites',
            self::CASH_ALERT_VIEW => 'Voir les alertes de caisse de ses sites',
            self::MATERIAL_REQUEST => 'Demander des matières pour les ateliers de ses sites',
            self::ISSUE_CREATE => 'Préparer les bons de sortie vers les ateliers, sur demande',
            self::ISSUE_DIRECT => 'Sortir des matières vers un atelier sans demande, avec un motif',
            self::SHELF_STOCK => 'Mettre en rayon : sortir les produits du magasin général vers les emplacements du site principal',
            self::SHELF_MOVE => 'Déplacer un produit d’un emplacement à un autre, avec un motif',
            self::BAKERY_OPERATE => 'Boulangerie : réception des matières, pétrissées et pâtons',
            self::OVEN_OPERATE => 'Four : pâtons reçus, cuisson, rebuts et répartition par site',
            self::PASTRY_OPERATE => 'Pâtisserie : réception des matières, production, rebuts et répartition par site',
            self::DAIRY_OPERATE => 'Produits laitiers : demandes validées, réception des matières, production et livraison aux sites',
            self::DAIRY_REQUEST => 'Demander des produits laitiers pour son site',
            self::DAIRY_REQUEST_DECIDE => 'Valider ou refuser les demandes de produits laitiers',
            self::PRODUCTION_VIEW => 'Consulter la production de ses sites',
            self::TARGET_MANAGE => 'Fixer les objectifs de production et voir les écarts',
            self::ORDER_MANAGE => 'Gérer les commandes de ses sites',
            self::ORDER_CREATE => 'Saisir une commande en l’absence du responsable de production',
            self::THRESHOLD_MANAGE => 'Modifier les seuils de contrôle de la production',
            self::SALE_CREATE => 'Tenir sa caisse et vendre sur son site',
            self::SALE_VIEW => 'Consulter tous les tickets de ses sites',
            self::SALE_CANCEL => 'Annuler un ticket, avec un motif',
            self::CASH_GAP_VIEW => 'Voir les sessions de caisse et leurs écarts',
            self::SESSION_CLOSE => 'Clôturer la caisse d’un autre vendeur, avec un motif',
            self::HANDOVER_CONFIRM => 'Recevoir et confirmer les remises de recettes des vendeurs',
            self::REMITTANCE_CONFIRM => 'Recevoir et confirmer les versements des gérants',
            self::CASH_BLOCK_VIEW => 'Voir les caisses bloquées et leur historique',
            self::CASH_BLOCK_RELEASE => 'Débloquer une caisse de son site, avec un rapport et le montant final',
            self::CONFLICT_RESOLVE => 'Résoudre les conflits de synchronisation',
        ];
    }

    /** @return array<string, array{label: string, permissions: list<string>}> */
    public static function defaultRoles(): array
    {
        $seller = [self::PRODUCT_VIEW, self::SALE_CREATE];

        return [
            // Tout, sauf la saisie de production, les demandes laitières des sites (elle les valide), la vente et la réception des bons (B.3 : lecture et validation). Elle débloque les caisses (24/12/2026).
            'director' => ['label' => 'Directeur Général', 'permissions' => array_values(array_diff(
                array_keys(self::all()), [self::BAKERY_OPERATE, self::OVEN_OPERATE, self::PASTRY_OPERATE, self::DAIRY_OPERATE, self::DAIRY_REQUEST, self::SALE_CREATE, self::DELIVERY_RECEIVE],
            ))],
            // Les sites n'ont plus de magasinier : le gérant réceptionne et sort les rebuts. Il ne sert pas les ateliers (18/12/2026).
            'manager' => ['label' => 'Gérant', 'permissions' => [
                self::USER_VIEW, self::SITE_VIEW, self::PRODUCT_VIEW, self::RECIPE_VIEW, self::STOCK_VIEW, self::STOCK_VIEW_FINISHED, self::PRODUCTION_VIEW,
                self::EXPIRY_VIEW, self::DELIVERY_RECEIVE, self::SHELF_STOCK, self::MOVEMENT_OUT, self::SALE_VIEW, self::SALE_CANCEL, self::SESSION_CLOSE, self::HANDOVER_CONFIRM, self::DAIRY_REQUEST,
                self::CASH_BLOCK_VIEW, self::CASH_BLOCK_RELEASE, // débloque les caisses de son site (24/12/2026)
            ]],
            // Un par site de production, limité au sien (décision du 18/12/2026) : objectifs, demandes de matières, commandes, alertes de production (lecture et traitement). Il ne fabrique pas.
            'production_manager' => ['label' => 'Responsable de production', 'permissions' => [
                self::PRODUCT_VIEW, self::PRODUCTION_VIEW, self::TARGET_MANAGE, self::MATERIAL_REQUEST,
                self::ORDER_MANAGE, self::PRODUCTION_ALERT_VIEW, self::PRODUCTION_ALERT_MANAGE,
            ]],
            // Lecture seule des matières premières de tous les sites : ni produits finis, ni bons de livraison.
            'purchasing' => ['label' => 'Responsable Service Achats', 'permissions' => [
                self::PRODUCT_VIEW, self::STOCK_VIEW, self::STOCK_VIEW_ALL_SITES,
            ]],
            'central_storekeeper' => ['label' => 'Magasinier général', 'permissions' => [
                self::PRODUCT_VIEW, self::STOCK_VIEW, self::STOCK_VIEW_FINISHED, self::MOVEMENT_IN, self::MOVEMENT_OUT, self::COUNT_MANAGE, self::TRANSFER_MANAGE,
                self::PRODUCT_CREATE, self::PRODUCT_UPDATE, self::PRODUCT_DELETE, self::DELIVERY_SEND, self::DELIVERY_VIEW_SENT, self::ISSUE_CREATE, self::SHELF_STOCK,
            ]],
            // Un ou plusieurs par site : réception à l'aveugle, stock de son site en quantités seulement. Il ne vend pas en caisse (17/12/2026).
            'sales_agent' => ['label' => 'Agent commercial', 'permissions' => [
                self::PRODUCT_VIEW, self::STOCK_VIEW, self::STOCK_VIEW_FINISHED, self::DELIVERY_RECEIVE,
            ]],
            // Le boulanger fait les pâtons, l'enfourneur les cuit et répartit les pains (décision du 17/12/2026).
            'baker' => ['label' => 'Boulanger', 'permissions' => [self::PRODUCT_VIEW, self::BAKERY_OPERATE]],
            'oven_operator' => ['label' => 'Enfourneur', 'permissions' => [self::PRODUCT_VIEW, self::OVEN_OPERATE]],
            'pastry_operator' => ['label' => 'Pâtissier', 'permissions' => [self::PRODUCT_VIEW, self::PASTRY_OPERATE]],
            // Un seul pour tous les sites (DairyProducerGuard) : il reprend les yaourts et glaces du pâtissier.
            self::DAIRY_PRODUCER_ROLE => ['label' => 'Producteur laitier', 'permissions' => [self::PRODUCT_VIEW, self::DAIRY_OPERATE]],
            'shopkeeper' => ['label' => 'Boutiquier', 'permissions' => $seller],
            'cashier' => ['label' => 'Caissière', 'permissions' => [...$seller, self::ORDER_CREATE]],
            // Un par site (ControllerGuard), pour la caisse seulement (décision du 18/12/2026) : alertes de caisse et déblocage. Il ne vend pas.
            self::CONTROLLER_ROLE => ['label' => 'Contrôleur', 'permissions' => [self::CASH_ALERT_VIEW, self::CASH_BLOCK_VIEW, self::CASH_BLOCK_RELEASE]],
            'driver' => ['label' => 'Livreur', 'permissions' => [self::PRODUCT_VIEW]],
        ];
    }

    /** Code du rôle attribué par user:create-admin. */
    public const BOOTSTRAP_ROLE = 'director';

    /** Code du rôle tenu par une seule personne pour tous les sites. */
    public const DAIRY_PRODUCER_ROLE = 'dairy_producer';

    /** Code du rôle tenu par une seule personne par site. */
    public const CONTROLLER_ROLE = 'cash_controller';
}

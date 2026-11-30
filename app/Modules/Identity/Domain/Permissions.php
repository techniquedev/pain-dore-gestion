<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

/**
 * Catalogue des permissions et matrice des rôles par défaut.
 * Règle : le code vérifie une permission, jamais un nom de rôle.
 * Matrice à valider avec Le Pain Doré au point du 03/12.
 */
final class Permissions
{
    // Identity
    public const USER_VIEW = 'identity.user.view';

    public const USER_MANAGE = 'identity.user.manage';

    public const ROLE_ASSIGN = 'identity.role.assign';

    public const SITE_MANAGE = 'identity.site.manage';

    // Catalog
    public const PRODUCT_VIEW = 'catalog.product.view';

    public const PRODUCT_CREATE = 'catalog.product.create';

    public const PRODUCT_UPDATE = 'catalog.product.update';

    public const PRICE_UPDATE = 'catalog.price.update';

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

    // Sync
    public const CONFLICT_RESOLVE = 'sync.conflict.resolve';

    /** @return array<string, string> nom => libellé (interface en français) */
    public static function all(): array
    {
        return [
            self::USER_VIEW => 'Voir les comptes de son équipe',
            self::USER_MANAGE => 'Créer et modifier les comptes',
            self::ROLE_ASSIGN => 'Attribuer les rôles',
            self::SITE_MANAGE => 'Gérer les boulangeries',
            self::PRODUCT_VIEW => 'Consulter les produits',
            self::PRODUCT_CREATE => 'Créer des produits',
            self::PRODUCT_UPDATE => 'Modifier des produits',
            self::PRICE_UPDATE => 'Modifier les prix',
            self::RECIPE_VIEW => 'Consulter les fiches techniques',
            self::RECIPE_MANAGE => 'Gérer les fiches techniques',
            self::STOCK_VIEW => 'Consulter les niveaux de stock',
            self::MOVEMENT_IN => 'Enregistrer des entrées de stock',
            self::MOVEMENT_OUT => 'Enregistrer des sorties de stock',
            self::MOVEMENT_ADJUST => 'Ajuster le stock',
            self::COUNT_MANAGE => 'Réaliser des inventaires',
            self::TRANSFER_MANAGE => 'Transférer entre sites',
            self::STOCK_VIEW_ALL_SITES => 'Voir le stock de tous les sites',
            self::CONFLICT_RESOLVE => 'Résoudre les conflits de synchronisation',
        ];
    }

    /** @return array<string, array{label: string, permissions: list<string>}> */
    public static function defaultRoles(): array
    {
        $all = array_keys(self::all());

        return [
            'admin' => ['label' => 'Administrateur', 'permissions' => $all],
            'manager' => ['label' => 'Gérant', 'permissions' => [
                self::USER_VIEW, self::PRODUCT_VIEW, self::PRODUCT_CREATE, self::PRODUCT_UPDATE,
                self::PRICE_UPDATE, self::RECIPE_VIEW, self::RECIPE_MANAGE, self::STOCK_VIEW,
                self::MOVEMENT_IN, self::MOVEMENT_OUT, self::MOVEMENT_ADJUST, self::COUNT_MANAGE,
                self::TRANSFER_MANAGE,
            ]],
            'storekeeper' => ['label' => 'Magasinier', 'permissions' => [
                self::PRODUCT_VIEW, self::STOCK_VIEW, self::MOVEMENT_IN, self::MOVEMENT_OUT, self::COUNT_MANAGE,
            ]],
            'baker' => ['label' => 'Boulanger', 'permissions' => [
                self::PRODUCT_VIEW, self::RECIPE_VIEW, self::STOCK_VIEW, self::MOVEMENT_OUT,
            ]],
            'cashier' => ['label' => 'Caissier', 'permissions' => [
                self::PRODUCT_VIEW, self::STOCK_VIEW,
            ]],
        ];
    }
}

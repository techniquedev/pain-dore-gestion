<?php

declare(strict_types=1);

/*
 * Règles d'architecture contrôlées en intégration continue (refus si rouge).
 */

$modules = ['Identity', 'Catalog', 'Inventory', 'Production', 'Sales', 'Sync'];

arch('le domaine ne dépend pas de Laravel')
    ->expect(['App\Modules\Shared\Domain', 'App\Modules\Identity\Domain', 'App\Modules\Inventory\Domain', 'App\Modules\Production\Domain', 'App\Modules\Sales\Domain'])
    ->not->toUse('Illuminate');

arch('Shared ne dépend d’aucun module métier')
    ->expect('App\Modules\Shared')
    ->not->toUse(['App\Modules\Identity', 'App\Modules\Catalog', 'App\Modules\Inventory', 'App\Modules\Production', 'App\Modules\Sales', 'App\Modules\Sync']);

arch('Identity ne dépend que de Shared')
    ->expect('App\Modules\Identity')
    ->not->toUse(['App\Modules\Catalog', 'App\Modules\Inventory', 'App\Modules\Production', 'App\Modules\Sales', 'App\Modules\Sync']);

arch('Catalog dépend seulement de Identity et Shared')
    ->expect('App\Modules\Catalog')
    ->not->toUse(['App\Modules\Inventory', 'App\Modules\Production', 'App\Modules\Sales', 'App\Modules\Sync']);

arch('Inventory dépend seulement de Identity et Shared')
    ->expect('App\Modules\Inventory')
    ->not->toUse(['App\Modules\Catalog', 'App\Modules\Production', 'App\Modules\Sales', 'App\Modules\Sync']);

arch('Production dépend seulement de Identity et Shared (le jeu de démonstration joue les Actions d’Inventory)')
    ->expect('App\Modules\Production')
    ->not->toUse(['App\Modules\Catalog', 'App\Modules\Inventory', 'App\Modules\Sales', 'App\Modules\Sync'])
    ->ignoring(['App\Modules\Production\Database', 'App\Modules\Production\Tests']);

arch('Sales dépend seulement de Identity et Shared (le jeu de démonstration joue une Action d’Inventory)')
    ->expect('App\Modules\Sales')
    ->not->toUse(['App\Modules\Catalog', 'App\Modules\Inventory', 'App\Modules\Production', 'App\Modules\Sync'])
    ->ignoring(['App\Modules\Sales\Database', 'App\Modules\Sales\Tests']);

arch('DB:: seulement dans Application, Infrastructure et Database')
    ->expect('Illuminate\Support\Facades\DB')
    ->toOnlyBeUsedIn(array_merge(
        ['App\Modules\Shared\Application', 'Tests'],
        ...array_map(fn ($m) => ["App\\Modules\\{$m}\\Application", "App\\Modules\\{$m}\\Infrastructure", "App\\Modules\\{$m}\\Database", "App\\Modules\\{$m}\\Tests"], $modules),
    ));

arch('contourner le filtre site_id est réservé à Shared et Sync')
    ->expect('App\Modules\Shared\Infrastructure\Site\SiteScope')
    ->toOnlyBeUsedIn(['App\Modules\Shared', 'App\Modules\Sync']);

arch('modèles Eloquent sans observers')
    ->expect('App\Modules')
    ->not->toUse(['Illuminate\Database\Eloquent\Attributes\ObservedBy']);

arch('pas de float pour les montants et quantités')
    ->expect(['App\Modules\Shared\Domain\Money', 'App\Modules\Shared\Domain\Quantity'])
    ->not->toUse(['floatval', 'round', 'floor', 'ceil']);

arch('pas de fonctions de débogage')
    ->expect('App')
    ->not->toUse(['dd', 'dump', 'ray', 'var_dump']);

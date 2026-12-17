<?php

declare(strict_types=1);

use App\Modules\Identity\Application\Actions\ChangeSiteStatus;
use App\Modules\Identity\Application\Actions\SaveSite;
use App\Modules\Identity\Application\Data\SiteData;
use App\Modules\Identity\Application\Sites;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function siteRow(string $id): object
{
    return DB::table('sites')->where('id', $id)->first();
}

it('crée un site typé puis le modifie, avec audit et outbox', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    $id = app(SaveSite::class)->create($f['admin'], new SiteData('Boutique C', 'shop', 'Akpakpa'));
    app(SaveSite::class)->update($f['admin'], $id, new SiteData('Boutique C (Akpakpa)', 'shop', producesPastry: true));

    $site = siteRow($id);
    expect($site->code)->toBe('SITE-91')
        ->and($site->name)->toBe('Boutique C (Akpakpa)')
        ->and($site->type)->toBe('shop')
        ->and((bool) $site->produces_pastry)->toBeTrue()
        ->and($site->address)->toBeNull()
        ->and((bool) $site->is_active)->toBeTrue()
        ->and($site->version)->toBe(2)
        ->and(DB::table('sync_outbox')->where('entity', 'sites')->orderBy('id')->pluck('type')->all())->toBe(['identity.site.created', 'identity.site.updated']);
});

/** @return array<string, string> type => nom des lieux de stock actifs */
function siteLocations(string $siteId): array
{
    return DB::table('warehouses')->where('site_id', $siteId)->where('is_active', true)->orderBy('code')->pluck('name', 'type')->all();
}

it('crée les trois mêmes emplacements sur chaque site, et un atelier par production cochée', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $three = ['bakery_pastry' => 'Boulangerie-Pâtisserie', 'grocery' => 'Alimentation générale', 'dairy' => 'Produits laitiers'];
    $save = app(SaveSite::class);

    $id = $save->create($f['admin'], new SiteData('Boutique C', 'shop', producesBakery: true, producesPastry: true));
    expect(siteLocations($id))->toBe($three + ['workshop_bakery' => 'Atelier boulangerie', 'workshop_pastry' => 'Atelier pâtisserie'])
        ->and(app(Sites::class)->find($id)['produces'])->toBe(['bakery', 'pastry']);

    // Production décochée puis recochée : le même atelier ferme puis rouvre.
    $pastry = DB::table('warehouses')->where('site_id', $id)->where('type', 'workshop_pastry')->value('id');
    $save->update($f['admin'], $id, new SiteData('Boutique C', 'shop', producesDairy: true));
    expect(siteLocations($id))->toBe($three + ['workshop_dairy' => 'Atelier produits laitiers']);
    $save->update($f['admin'], $id, new SiteData('Boutique C', 'shop', producesPastry: true));
    expect(DB::table('warehouses')->where('site_id', $id)->where('type', 'workshop_pastry')->where('is_active', true)->value('id'))->toBe($pastry);

    // Sans production, un bureau n'a pas de stock.
    expect(siteLocations($save->create($f['admin'], new SiteData('Bureau', 'headquarters'))))->toBe([]);
});

it('refuse de décocher une production dont l’atelier a encore des matières', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $id = app(SaveSite::class)->create($f['admin'], new SiteData('Boutique C', 'shop', producesBakery: true));
    $workshop = (string) DB::table('warehouses')->where('site_id', $id)->where('type', 'workshop_bakery')->value('id');
    DB::table('stock_levels')->insert(['id' => Id::generate(), 'site_id' => $id, 'warehouse_id' => $workshop, 'product_id' => $f['product'], 'quantity' => '3', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);

    expect(fn () => app(SaveSite::class)->update($f['admin'], $id, new SiteData('Boutique C', 'shop')))
        ->toThrow(BusinessRuleViolation::class, 'Vider l’atelier')
        ->and((bool) siteRow($id)->produces_bakery)->toBeTrue();
});

it('garde un seul site principal, avec l’unique magasin général', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    DB::table('warehouses')->where('id', $f['warehouse'])->delete();
    $save = app(SaveSite::class);

    $main = $save->create($f['admin'], new SiteData('Unité', 'production'));
    expect(array_key_first(siteLocations($main)))->toBe('central_store')->and(siteLocations($main))->toHaveCount(4)
        ->and(fn () => $save->create($f['admin'], new SiteData('Autre unité', 'production')))->toThrow(BusinessRuleViolation::class, 'magasin général est unique')
        ->and(fn () => $save->update($f['admin'], $f['site'], new SiteData('Autre unité', 'production')))->toThrow(BusinessRuleViolation::class, 'magasin général est unique')
        ->and(fn () => $save->update($f['admin'], $main, new SiteData('Unité', 'shop')))->toThrow(BusinessRuleViolation::class, 'son type ne change pas')
        ->and(DB::table('warehouses')->where('type', 'central_store')->count())->toBe(1);
});

it('refuse un type inconnu, ou le mode site', function () {
    $f = Fixtures::bakery();

    expect(fn () => app(SaveSite::class)->create($f['admin'], new SiteData('B', 'shop')))
        ->toThrow(BusinessRuleViolation::class, 'central');

    Fixtures::central();
    expect(fn () => app(SaveSite::class)->create($f['admin'], new SiteData('B', 'warehouse')))
        ->toThrow(BusinessRuleViolation::class, 'Type de site inconnu');
    expect(DB::table('sites')->count())->toBe(1);
});

it('refuse la gestion des sites sans la permission', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(SaveSite::class)->create($f['cashier'], new SiteData('Boutique C', 'shop'));
})->throws(AuthorizationException::class);

it('désactive puis réactive un site sans rien supprimer', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $shop = Fixtures::site('SITE-92');

    app(ChangeSiteStatus::class)->deactivate($f['admin'], $shop);
    expect((bool) siteRow($shop)->is_active)->toBeFalse()
        ->and(siteRow($shop)->deleted_at)->toBeNull();

    app(ChangeSiteStatus::class)->reactivate($f['admin'], $shop);
    expect((bool) siteRow($shop)->is_active)->toBeTrue()
        ->and(DB::table('audit_logs')->orderBy('id')->pluck('action')->all())->toBe(['identity.site.deactivated', 'identity.site.reactivated']);
});

it('refuse de désactiver un site où l’auteur a lui-même un rôle', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(ChangeSiteStatus::class)->deactivate($f['admin'], $f['site']);
})->throws(BusinessRuleViolation::class, 'vous-même un rôle');

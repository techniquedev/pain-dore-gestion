<?php

declare(strict_types=1);

use App\Modules\Identity\Application\Actions\ChangeSiteStatus;
use App\Modules\Identity\Application\Actions\SaveSite;
use App\Modules\Identity\Application\Data\SiteData;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function siteRow(string $id): object
{
    return DB::table('sites')->where('id', Id::toBytes($id))->first();
}

it('crée un site typé puis le modifie, avec audit et outbox', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    $id = app(SaveSite::class)->create($f['admin'], new SiteData(' site4 ', 'Boutique C', 'shop', 'Akpakpa'));
    app(SaveSite::class)->update($f['admin'], $id, new SiteData('', 'Boutique C (Akpakpa)', 'production'));

    $site = siteRow($id);
    expect($site->code)->toBe('SITE4')
        ->and($site->name)->toBe('Boutique C (Akpakpa)')
        ->and($site->type)->toBe('production')
        ->and($site->address)->toBeNull()
        ->and((bool) $site->is_active)->toBeTrue()
        ->and($site->version)->toBe(2)
        ->and(DB::table('sync_outbox')->pluck('type')->all())->toBe(['identity.site.created', 'identity.site.updated']);
});

it('refuse un code déjà utilisé, un type inconnu, ou le mode site', function () {
    $f = Fixtures::bakery();

    expect(fn () => app(SaveSite::class)->create($f['admin'], new SiteData('SITE4', 'B', 'shop')))
        ->toThrow(BusinessRuleViolation::class, 'central');

    Fixtures::central();
    expect(fn () => app(SaveSite::class)->create($f['admin'], new SiteData('COT01', 'Doublon', 'shop')))
        ->toThrow(BusinessRuleViolation::class, 'déjà utilisé')
        ->and(fn () => app(SaveSite::class)->create($f['admin'], new SiteData('SITE4', 'B', 'warehouse')))
        ->toThrow(BusinessRuleViolation::class, 'Type de site inconnu');
    expect(DB::table('sites')->count())->toBe(1);
});

it('refuse la gestion des sites sans la permission', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(SaveSite::class)->create($f['cashier'], new SiteData('SITE4', 'Boutique C', 'shop'));
})->throws(AuthorizationException::class);

it('désactive puis réactive un site sans rien supprimer', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $shop = Fixtures::site('SITE2');

    app(ChangeSiteStatus::class)->deactivate($f['admin'], $shop);
    expect((bool) siteRow($shop)->is_active)->toBeFalse()
        ->and(siteRow($shop)->deleted_at)->toBeNull();

    app(ChangeSiteStatus::class)->reactivate($f['admin'], $shop);
    expect((bool) siteRow($shop)->is_active)->toBeTrue()
        ->and(DB::table('audit_logs')->pluck('action')->all())->toBe(['identity.site.deactivated', 'identity.site.reactivated']);
});

it('refuse de désactiver un site où l’auteur a lui-même un rôle', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(ChangeSiteStatus::class)->deactivate($f['admin'], $f['site']);
})->throws(BusinessRuleViolation::class, 'vous-même un rôle');

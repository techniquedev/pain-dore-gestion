<?php

declare(strict_types=1);

use App\Modules\Identity\Application\Actions\AssignRole;
use App\Modules\Identity\Application\Actions\ChangeSiteStatus;
use App\Modules\Identity\Application\Actions\DeactivateUser;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

/** Rôle d'administration informatique (gère les comptes, n'est pas directeur). */
function itAdministrator(string $siteId): string
{
    $now = now('UTC');
    $roleId = Id::toBytes(Id::generate());
    DB::table('roles')->insert(['id' => $roleId, 'code' => 'it_admin', 'label' => 'Informatique', 'created_at' => $now, 'updated_at' => $now]);
    foreach ([Permissions::USER_MANAGE, Permissions::ROLE_ASSIGN, Permissions::SITE_MANAGE, Permissions::ALL_SITES] as $permission) {
        DB::table('role_permission')->insert(['role_id' => $roleId, 'permission_id' => DB::table('permissions')->where('name', $permission)->value('id')]);
    }

    return Fixtures::user('it_admin', $siteId);
}

it('interdit de désactiver le dernier Directeur Général actif', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $it = itAdministrator($f['site']);

    expect(fn () => app(DeactivateUser::class)->handle($it, $f['admin']))
        ->toThrow(BusinessRuleViolation::class, 'il doit rester au moins un Directeur Général actif');
    expect((bool) DB::table('users')->where('id', Id::toBytes($f['admin']))->value('is_active'))->toBeTrue()
        ->and(DB::table('audit_logs')->count())->toBe(0);
});

it('autorise la désactivation d’un directeur s’il en reste un autre', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $second = Fixtures::user('director', $f['site']);

    app(DeactivateUser::class)->handle($f['admin'], $second);

    expect((bool) DB::table('users')->where('id', Id::toBytes($second))->value('is_active'))->toBeFalse();
});

it('interdit au dernier directeur de se retirer son propre rôle', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(AssignRole::class)->handle($f['admin'], $f['admin'], $f['site'], 'controller');
})->throws(BusinessRuleViolation::class, 'Directeur Général actif');

it('interdit de désactiver le site du dernier directeur', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $it = itAdministrator(Fixtures::site('SITE9'));

    app(ChangeSiteStatus::class)->deactivate($it, $f['site']);
})->throws(BusinessRuleViolation::class, 'Directeur Général actif');

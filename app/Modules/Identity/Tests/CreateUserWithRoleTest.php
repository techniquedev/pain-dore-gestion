<?php

declare(strict_types=1);

use App\Modules\Identity\Application\Actions\AssignRole;
use App\Modules\Identity\Application\Actions\CreateUserWithRole;
use App\Modules\Identity\Application\Data\UserData;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Infrastructure\Auth\PermissionResolver;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function staff(string $email = 'koffi@paindore.test', ?string $pin = '1234'): UserData
{
    return new UserData('Koffi Boutiquier', $email, 'motdepasse', pin: $pin);
}

it('crée le compte et son rôle sur le site, tout ou rien', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $shop = Fixtures::site('SITE2');

    $user = app(CreateUserWithRole::class)->handle($f['admin'], staff(), $shop, 'shopkeeper');

    expect(app(PermissionResolver::class)->has($user->id, Permissions::PRODUCT_VIEW, $shop))->toBeTrue()
        ->and(DB::table('sync_outbox')->pluck('type')->sort()->values()->all())
        ->toBe(['identity.role.assigned', 'identity.user.created'])
        ->and(DB::table('audit_logs')->pluck('action')->sort()->values()->all())
        ->toBe(['identity.role.assigned', 'identity.user.created']);
});

it('refuse la création sur un serveur de site', function () {
    $f = Fixtures::bakery();

    app(CreateUserWithRole::class)->handle($f['admin'], staff(), $f['site'], 'cashier');
})->throws(BusinessRuleViolation::class, 'uniquement en ligne, sur le central');

it('refuse sans la permission identity.user.manage', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(CreateUserWithRole::class)->handle($f['cashier'], staff(), $f['site'], 'cashier');
})->throws(AuthorizationException::class);

it('exige un code PIN', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(CreateUserWithRole::class)->handle($f['admin'], staff(pin: null), $f['site'], 'cashier');
})->throws(BusinessRuleViolation::class, 'PIN');

it('n’écrit rien si le rôle est inconnu ou le site désactivé', function (string $role, bool $siteActive) {
    $f = Fixtures::bakery();
    Fixtures::central();
    $site = Fixtures::site('SITE9', active: $siteActive);
    $users = DB::table('users')->count();

    expect(fn () => app(CreateUserWithRole::class)->handle($f['admin'], staff(), $site, $role))
        ->toThrow(BusinessRuleViolation::class);
    expect(DB::table('users')->count())->toBe($users)
        ->and(DB::table('sync_outbox')->count())->toBe(0)
        ->and(DB::table('audit_logs')->count())->toBe(0);
})->with([
    'rôle inconnu' => ['admin', true],
    'site désactivé' => ['cashier', false],
]);

it('AssignRole remplace le rôle d’un compte sur un site', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(AssignRole::class)->handle($f['admin'], $f['cashier'], $f['site'], 'site_storekeeper');

    expect(app(PermissionResolver::class)->has($f['cashier'], Permissions::MOVEMENT_IN, $f['site']))->toBeTrue()
        ->and(DB::table('user_site_roles')->where('user_id', Id::toBytes($f['cashier']))->count())->toBe(1);
});

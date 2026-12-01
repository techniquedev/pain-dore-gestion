<?php

declare(strict_types=1);

use App\Modules\Identity\Application\Actions\DeactivateUser;
use App\Modules\Identity\Application\Actions\ReactivateUser;
use App\Modules\Identity\Application\Actions\RecordLoginAttempt;
use App\Modules\Identity\Application\Actions\UnlockUser;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Infrastructure\Auth\PermissionResolver;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function userRow(string $id): object
{
    return DB::table('users')->where('id', Id::toBytes($id))->first();
}

it('désactive puis réactive un compte, avec audit et outbox, sans le supprimer', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(DeactivateUser::class)->handle($f['admin'], $f['cashier']);
    expect((bool) userRow($f['cashier'])->is_active)->toBeFalse()
        ->and(userRow($f['cashier'])->deleted_at)->toBeNull()
        ->and(app(PermissionResolver::class)->permissionsFor($f['cashier'], null))->toBe([]);

    app(ReactivateUser::class)->handle($f['admin'], $f['cashier']);
    expect((bool) userRow($f['cashier'])->is_active)->toBeTrue()
        ->and(userRow($f['cashier'])->version)->toBe(3)
        ->and(app(PermissionResolver::class)->has($f['cashier'], Permissions::PRODUCT_VIEW))->toBeTrue()
        ->and(DB::table('sync_outbox')->pluck('type')->all())->toBe(['identity.user.deactivated', 'identity.user.reactivated'])
        ->and(DB::table('audit_logs')->pluck('action')->all())->toBe(['identity.user.deactivated', 'identity.user.reactivated']);
});

it('refuse de désactiver sans la permission', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(DeactivateUser::class)->handle($f['cashier'], $f['admin']);
})->throws(AuthorizationException::class);

it('refuse de désactiver son propre compte', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(DeactivateUser::class)->handle($f['admin'], $f['admin']);
})->throws(BusinessRuleViolation::class, 'propre compte');

it('refuse de désactiver sur un serveur de site', function () {
    $f = Fixtures::bakery();

    app(DeactivateUser::class)->handle($f['admin'], $f['cashier']);
})->throws(BusinessRuleViolation::class, 'central');

it('refuse de réactiver un compte déjà actif', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(ReactivateUser::class)->handle($f['admin'], $f['cashier']);
})->throws(BusinessRuleViolation::class, 'déjà actif');

it('verrouille au 5e échec consécutif, puis le directeur déverrouille', function () {
    $f = Fixtures::bakery();
    $attempts = app(RecordLoginAttempt::class);

    foreach (range(1, 4) as $i) {
        expect($attempts->failed($f['cashier']))->toBeFalse();
    }
    expect($attempts->failed($f['cashier']))->toBeTrue()
        ->and(userRow($f['cashier'])->locked_at)->not->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'identity.user.locked')->count())->toBe(1);

    app(UnlockUser::class)->handle($f['admin'], $f['cashier']);
    expect(userRow($f['cashier'])->locked_at)->toBeNull()
        ->and(userRow($f['cashier'])->failed_login_count)->toBe(0)
        ->and(DB::table('sync_outbox')->where('type', 'identity.user.unlocked')->count())->toBe(1);
});

it('remet le compteur à zéro après une connexion réussie', function () {
    $f = Fixtures::bakery();
    $attempts = app(RecordLoginAttempt::class);
    $attempts->failed($f['cashier']);
    $attempts->failed($f['cashier']);

    $attempts->succeeded($f['cashier']);

    expect(userRow($f['cashier'])->failed_login_count)->toBe(0)
        ->and(userRow($f['cashier'])->last_login_at)->not->toBeNull();
});

it('refuse de déverrouiller sans la permission, ou un compte non verrouillé', function () {
    $f = Fixtures::bakery();

    expect(fn () => app(UnlockUser::class)->handle($f['cashier'], $f['admin']))->toThrow(AuthorizationException::class)
        ->and(fn () => app(UnlockUser::class)->handle($f['admin'], $f['cashier']))->toThrow(BusinessRuleViolation::class, 'pas verrouillé');
});

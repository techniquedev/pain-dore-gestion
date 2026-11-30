<?php

declare(strict_types=1);

use App\Modules\Identity\Application\Actions\CreateUser;
use App\Modules\Identity\Application\Data\UserData;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function newUser(string $email = 'awa@paindore.test', string $password = 'motdepasse'): UserData
{
    return new UserData(name: 'Awa Dossou', email: $email, password: $password, phone: '+229 01 00 00 00');
}

it('crée un utilisateur : mot de passe haché, audit et outbox dans la même transaction', function () {
    $f = Fixtures::bakery();

    $user = app(CreateUser::class)->handle($f['admin'], newUser(email: '  Awa@PainDore.test '));

    $row = DB::table('users')->where('id', Id::toBytes($user->id))->first();
    expect($row->email)->toBe('awa@paindore.test')
        ->and($row->name)->toBe('Awa Dossou')
        ->and($row->password)->not->toBe('motdepasse')
        ->and(Hash::check('motdepasse', $row->password))->toBeTrue()
        ->and(Hash::info($row->password)['algoName'])->toBe('argon2id')
        ->and(Id::fromBytes($row->created_by))->toBe($f['admin']);

    $audit = DB::table('audit_logs')->where('action', 'identity.user.created')->first();
    expect($audit)->not->toBeNull()
        ->and(Id::fromBytes($audit->entity_id))->toBe($user->id)
        ->and($audit->after)->not->toContain('password');

    $event = DB::table('sync_outbox')->where('type', 'identity.user.created')->first();
    expect($event)->not->toBeNull()
        ->and(json_decode($event->payload, true))->toMatchArray(['email' => 'awa@paindore.test', 'password_hash' => $row->password])
        ->and($event->payload)->not->toContain('motdepasse');
});

it('refuse une adresse e-mail déjà utilisée, quelle que soit la casse', function () {
    $f = Fixtures::bakery();
    app(CreateUser::class)->handle($f['admin'], newUser());
    $count = DB::table('users')->count();

    expect(fn () => app(CreateUser::class)->handle($f['admin'], newUser(email: 'AWA@paindore.test')))
        ->toThrow(BusinessRuleViolation::class, 'existe déjà');

    expect(DB::table('users')->count())->toBe($count)
        ->and(DB::table('sync_outbox')->where('type', 'identity.user.created')->count())->toBe(1);
});

it('refuse une adresse déjà prise par un compte supprimé', function () {
    $f = Fixtures::bakery();
    $user = app(CreateUser::class)->handle($f['admin'], newUser());
    $user->delete();

    app(CreateUser::class)->handle($f['admin'], newUser());
})->throws(BusinessRuleViolation::class);

it('refuse la création sans la permission identity.user.manage', function () {
    $f = Fixtures::bakery();

    app(CreateUser::class)->handle($f['cashier'], newUser());
})->throws(AuthorizationException::class);

it('refuse un mot de passe de moins de 8 caractères', function () {
    $f = Fixtures::bakery();

    app(CreateUser::class)->handle($f['admin'], newUser(password: 'court12'));
})->throws(BusinessRuleViolation::class, '8 caractères');

it('est atomique : une panne de l’outbox ne laisse aucun compte', function () {
    $f = Fixtures::bakery();
    $count = DB::table('users')->count();
    app()->instance(Outbox::class, new class implements Outbox
    {
        public function record(string $type, string $entity, string $entityId, int $version, array $payload, ?string $siteId): string
        {
            throw new RuntimeException('panne simulée');
        }
    });

    expect(fn () => app(CreateUser::class)->handle($f['admin'], newUser()))->toThrow(RuntimeException::class, 'panne simulée');
    expect(DB::table('users')->count())->toBe($count)
        ->and(DB::table('audit_logs')->where('action', 'identity.user.created')->count())->toBe(0);
});

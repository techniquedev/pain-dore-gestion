<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Infrastructure\Auth\PermissionResolver;
use App\Modules\Identity\Infrastructure\Console\CreateAdminCommand;
use App\Modules\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('crée le site (Direction Générale), le directeur, son PIN et son rôle director', function () {
    $this->artisan('user:create-admin')
        ->expectsQuestion(CreateAdminCommand::SITE_QUESTION, '')
        ->expectsQuestion('Nom du site (ex. Le Pain Doré Cotonou)', 'Le Pain Doré Cotonou')
        ->expectsQuestion("Nom de l'administrateur", 'Koffi Admin')
        ->expectsQuestion('Adresse e-mail', 'admin@paindore.test')
        ->expectsQuestion('Mot de passe (8 caractères minimum)', 'court')
        ->expectsOutputToContain('Au moins 8 caractères.')
        ->expectsQuestion('Mot de passe (8 caractères minimum)', 'motdepasse-solide')
        ->expectsQuestion('Confirmer le mot de passe', 'motdepasse-solide')
        ->expectsQuestion('Code PIN (4 à 6 chiffres)', '12')
        ->expectsOutputToContain('4 à 6 chiffres.')
        ->expectsQuestion('Code PIN (4 à 6 chiffres)', '2026')
        ->expectsQuestion('Confirmer le code PIN', '2026')
        ->expectsOutputToContain('Administrateur créé.')
        ->assertSuccessful();

    $site = DB::table('sites')->where('code', 'SITE-01')->first();
    $user = DB::table('users')->where('email', 'admin@paindore.test')->first();

    expect($site->name)->toBe('Le Pain Doré Cotonou')
        ->and($site->type)->toBe('headquarters')
        ->and(Hash::check('motdepasse-solide', $user->password))->toBeTrue()
        ->and(Hash::check('2026', $user->pin_hash))->toBeTrue()
        ->and(DB::table('user_site_roles as usr')->join('roles as r', 'r.id', '=', 'usr.role_id')->value('r.code'))->toBe('director')
        ->and(app(PermissionResolver::class)->has(
            (string) $user->id, Permissions::USER_MANAGE, (string) $site->id,
        ))->toBeTrue()
        ->and(DB::table('sync_outbox')->pluck('type')->sort()->values()->all())
        ->toBe(['identity.role.assigned', 'identity.site.created', 'identity.user.created']);
});

it('rattache l’administrateur à un site existant sans le recréer', function () {
    $now = now('UTC');
    DB::table('sites')->insert(['id' => Id::generate(), 'code' => 'SITE-01', 'name' => 'Cotonou', 'created_at' => $now, 'updated_at' => $now]);

    $this->artisan('user:create-admin')
        ->expectsQuestion(CreateAdminCommand::SITE_QUESTION, 'site-01')
        ->expectsOutputToContain('Site existant : Cotonou')
        ->expectsQuestion("Nom de l'administrateur", 'Koffi Admin')
        ->expectsQuestion('Adresse e-mail', 'admin@paindore.test')
        ->expectsQuestion('Mot de passe (8 caractères minimum)', 'motdepasse-solide')
        ->expectsQuestion('Confirmer le mot de passe', 'motdepasse-solide')
        ->expectsQuestion('Code PIN (4 à 6 chiffres)', '2026')
        ->expectsQuestion('Confirmer le code PIN', '2026')
        ->assertSuccessful();

    expect(DB::table('sites')->count())->toBe(1)
        ->and(DB::table('user_site_roles')->count())->toBe(1);
});

it('échoue sans rien écrire si l’e-mail est déjà pris', function () {
    $now = now('UTC');
    DB::table('users')->insert([
        'id' => Id::generate(), 'name' => 'Existant', 'email' => 'admin@paindore.test',
        'password' => Hash::make('secret-secret'), 'created_at' => $now, 'updated_at' => $now,
    ]);

    $this->artisan('user:create-admin')
        ->expectsQuestion(CreateAdminCommand::SITE_QUESTION, '')
        ->expectsQuestion('Nom du site (ex. Le Pain Doré Cotonou)', 'Porto-Novo')
        ->expectsQuestion("Nom de l'administrateur", 'Koffi Admin')
        ->expectsQuestion('Adresse e-mail', 'admin@paindore.test')
        ->expectsQuestion('Mot de passe (8 caractères minimum)', 'motdepasse-solide')
        ->expectsQuestion('Confirmer le mot de passe', 'motdepasse-solide')
        ->expectsQuestion('Code PIN (4 à 6 chiffres)', '2026')
        ->expectsQuestion('Confirmer le code PIN', '2026')
        ->expectsOutputToContain('existe déjà')
        ->assertFailed();

    expect(DB::table('sites')->count())->toBe(0)
        ->and(DB::table('user_site_roles')->count())->toBe(0)
        ->and(DB::table('sync_outbox')->count())->toBe(0);
});

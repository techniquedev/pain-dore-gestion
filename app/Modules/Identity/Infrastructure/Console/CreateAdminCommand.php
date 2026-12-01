<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Console;

use App\Modules\Identity\Application\Actions\BootstrapAdmin;
use App\Modules\Identity\Application\Actions\CreateUser;
use App\Modules\Identity\Application\Data\UserData;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Closure;
use Illuminate\Console\Command;

/**
 * Amorçage : crée le premier administrateur d'un site (et le site s'il n'existe pas).
 * Interactive. Sous Windows, lancer depuis PowerShell ou cmd pour que la saisie
 * du mot de passe soit masquée.
 */
final class CreateAdminCommand extends Command
{
    private const MAX_ATTEMPTS = 3;

    protected $signature = 'user:create-admin';

    protected $description = "Crée le Directeur Général (rôle director) sur un site, créé s'il n'existe pas";

    public function handle(BootstrapAdmin $bootstrap, Sites $sites, IdentitySeeder $seeder): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Commande interactive : relancer sans --no-interaction.');

            return self::FAILURE;
        }

        // Rôles et permissions à jour (seeder idempotent).
        $seeder->run();

        $this->info("Création d'un administrateur Le Pain Doré");

        $siteCode = $this->askValid(
            fn () => (string) $this->ask('Code du site (ex. COT01)'),
            fn (string $v) => preg_match(BootstrapAdmin::SITE_CODE_PATTERN, mb_strtoupper(trim($v))) === 1
                ? null : '2 à 20 caractères parmi A-Z, 0-9, « - » et « _ ».',
        );
        if ($siteCode === null) {
            return self::FAILURE;
        }

        $siteName = null;
        $existing = $sites->findByCode($siteCode);
        if ($existing !== null && $existing['deleted']) {
            $this->error("Le site {$siteCode} a été supprimé : choisir un autre code.");

            return self::FAILURE;
        }
        if ($existing !== null) {
            $this->line("Site existant : {$existing['name']}. L'administrateur y sera rattaché.");
        } else {
            $siteName = $this->askValid(
                fn () => (string) $this->ask('Nom du site (ex. Le Pain Doré Cotonou)'),
                fn (string $v) => trim($v) !== '' ? null : 'Le nom du site est obligatoire.',
            );
            if ($siteName === null) {
                return self::FAILURE;
            }
        }

        $name = $this->askValid(
            fn () => (string) $this->ask("Nom de l'administrateur"),
            fn (string $v) => trim($v) !== '' ? null : 'Le nom est obligatoire.',
        );
        $email = $name === null ? null : $this->askValid(
            fn () => (string) $this->ask('Adresse e-mail'),
            fn (string $v) => filter_var(trim($v), FILTER_VALIDATE_EMAIL) !== false ? null : 'Adresse e-mail invalide.',
        );
        $password = $email === null ? null : $this->askPassword();
        $pin = $password === null ? null : $this->askPin();
        if ($name === null || $email === null || $password === null || $pin === null) {
            return self::FAILURE;
        }

        try {
            $result = $bootstrap->handle($siteCode, $siteName, new UserData($name, $email, $password, pin: $pin));
        } catch (BusinessRuleViolation $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Administrateur créé.');
        $this->table(['', ''], [
            ['Site', mb_strtoupper(trim($siteCode)).($result['site_created'] ? ' (créé)' : ' (existant)')],
            ['Id du site', $result['site_id']],
            ['Utilisateur', mb_strtolower(trim($email))],
            ['Rôle', Permissions::defaultRoles()[Permissions::BOOTSTRAP_ROLE]['label']],
        ]);
        if (config('pain_dore.role') === 'site' && ! config('pain_dore.site_id')) {
            $this->line("Serveur de site : renseigner PAIN_DORE_SITE_ID={$result['site_id']} dans .env pour activer le filtrage par site.");
        }

        return self::SUCCESS;
    }

    private function askPassword(): ?string
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $password = (string) $this->secret('Mot de passe ('.CreateUser::MIN_PASSWORD_LENGTH.' caractères minimum)');
            if (mb_strlen($password) < CreateUser::MIN_PASSWORD_LENGTH) {
                $this->error('Au moins '.CreateUser::MIN_PASSWORD_LENGTH.' caractères.');

                continue;
            }
            if ($password !== (string) $this->secret('Confirmer le mot de passe')) {
                $this->error('Les deux saisies diffèrent.');

                continue;
            }

            return $password;
        }
        $this->error('Trop de tentatives.');

        return null;
    }

    private function askPin(): ?string
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $pin = (string) $this->secret('Code PIN (4 à 6 chiffres)');
            if (preg_match(CreateUser::PIN_PATTERN, $pin) !== 1) {
                $this->error('4 à 6 chiffres.');

                continue;
            }
            if ($pin !== (string) $this->secret('Confirmer le code PIN')) {
                $this->error('Les deux saisies diffèrent.');

                continue;
            }

            return $pin;
        }
        $this->error('Trop de tentatives.');

        return null;
    }

    /**
     * @param  Closure(): string  $ask
     * @param  Closure(string): ?string  $validate  message d'erreur, ou null si valide
     */
    private function askValid(Closure $ask, Closure $validate): ?string
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $value = $ask();
            $error = $validate($value);
            if ($error === null) {
                return trim($value);
            }
            $this->error($error);
        }
        $this->error('Trop de tentatives.');

        return null;
    }
}

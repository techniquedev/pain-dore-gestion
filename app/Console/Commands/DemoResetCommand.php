<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Shared\Application\DemoResets;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

/**
 * Remet la démo à zéro (migrate:fresh puis DemoSeeder) une seule fois par jeton : lancé au démarrage du conteneur
 * avec la variable DEMO_RESET, pour Render gratuit qui n'a pas de Shell. Le jeton est gardé dans demo_resets ;
 * tant qu'il ne change pas, rien n'est refait. Refusé en production.
 */
final class DemoResetCommand extends Command
{
    protected $signature = 'demo:reset {token? : Jeton de réinitialisation (variable DEMO_RESET)}';

    protected $description = 'Réinitialise la base de démonstration une fois par nouveau jeton (refusé en production)';

    public function handle(DemoResets $resets): int
    {
        $token = trim((string) $this->argument('token'));
        if ($token === '') {
            return self::SUCCESS;
        }

        if (app()->environment('production')) {
            $this->error('[pain-dore] DEMO_RESET refusé : APP_ENV=production. Retirez la variable.');

            return self::FAILURE;
        }

        if (mb_strlen($token) > 100) {
            $this->error('[pain-dore] DEMO_RESET refusé : jeton de plus de 100 caractères.');

            return self::FAILURE;
        }

        if ($resets->applied($token)) {
            $this->line("[pain-dore] DEMO_RESET « {$token} » déjà appliqué : pas de réinitialisation");

            return self::SUCCESS;
        }

        $this->warn("[pain-dore] DEMO_RESET « {$token} » : réinitialisation de la démo (migrate:fresh + DemoSeeder)");
        foreach ([['migrate:fresh', ['--force' => true]], ['db:seed', ['--class' => DemoSeeder::class, '--force' => true]]] as [$command, $options]) {
            $code = $this->call($command, $options);
            if ($code !== self::SUCCESS) {
                return $code;
            }
        }

        // Après migrate:fresh, la table ne contient que ce jeton : seul le dernier compte.
        $resets->record($token);
        $this->info('[pain-dore] Démo réinitialisée.');

        return self::SUCCESS;
    }
}

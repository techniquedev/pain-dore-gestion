<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Vide toute la base (migrate:fresh, sans seeder) avant l'import des vraies données du client.
 * Irréversible : demande une confirmation, puis la saisie du nom de la base.
 */
final class DemoPurgeCommand extends Command
{
    protected $signature = 'demo:purge';

    protected $description = 'Supprime TOUTES les données (données de démonstration comprises) et recrée les tables vides';

    public function handle(): int
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        $this->warn("Toutes les données de la base « {$database} » vont être supprimées définitivement.");
        $this->warn('Faites une sauvegarde avant (voir docs/serveur-production.md).');

        if (! $this->confirm('Continuer ?', false)) {
            $this->info('Purge annulée.');

            return self::FAILURE;
        }

        if ($this->ask('Pour confirmer, tapez le nom de la base') !== $database) {
            $this->error('Nom de base incorrect : purge annulée.');

            return self::FAILURE;
        }

        $code = $this->call('migrate:fresh', ['--force' => true]);
        if ($code !== self::SUCCESS) {
            return $code;
        }

        $this->info('Base vidée : tables recréées, aucune donnée. Créez le premier compte avec php artisan user:create-admin.');

        return self::SUCCESS;
    }
}

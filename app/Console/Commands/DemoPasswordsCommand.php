<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Identity\Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Applique DEMO_PASSWORD et DEMO_PIN (.env) aux comptes de démonstration existants (…@paindore.demo).
 * Sert à changer le mot de passe de la démo sans la recharger. Les autres comptes ne sont pas touchés.
 */
final class DemoPasswordsCommand extends Command
{
    protected $signature = 'demo:passwords';

    protected $description = 'Applique DEMO_PASSWORD et DEMO_PIN du .env aux comptes de démonstration existants';

    public function handle(): int
    {
        if (! DemoSeeder::hasSecrets()) {
            $this->error('[pain-dore] DEMO_PASSWORD et DEMO_PIN doivent être renseignés dans .env.');

            return self::FAILURE;
        }

        $password = DemoSeeder::password();
        $pin = Hash::make(DemoSeeder::pin());
        $count = 0;
        User::query()->where('email', 'like', '%@paindore.demo')->each(function (User $user) use ($password, $pin, &$count) {
            $user->password = $password;
            $user->pin_hash = $pin;
            $user->failed_login_count = 0;
            $user->locked_at = null;
            $user->version++;
            $user->save();
            $count++;
        });

        $this->info("[pain-dore] Mot de passe et PIN de démo appliqués à {$count} compte(s).");

        return self::SUCCESS;
    }
}

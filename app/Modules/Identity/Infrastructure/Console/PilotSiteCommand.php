<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Console;

use App\Modules\Identity\Application\Actions\BootstrapAdmin;
use App\Modules\Identity\Application\Actions\CreateUserWithRole;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Data\UserData;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\StorageLocations;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Livraison pilote : un seul site (magasin général + 3 emplacements, sans production)
 * et ses 4 comptes : Directrice Générale, magasinier, caissière, gérant.
 * Mots de passe et PIN tirés au hasard, affichés une seule fois : jamais dans le dépôt.
 * Base vierge attendue (après migrate:fresh et le catalogue) : refuse s'il existe déjà un site.
 */
final class PilotSiteCommand extends Command
{
    /** rôle => [nom, préfixe de l'e-mail] */
    public const ACCOUNTS = [
        'director' => ['Directrice Générale', 'directrice'],
        'central_storekeeper' => ['Magasinier', 'magasinier'],
        'cashier' => ['Caissière', 'caissiere'],
        'manager' => ['Gérant', 'gerant'],
    ];

    protected $signature = 'site:pilote
        {nom=VODJE : nom du site}
        {--domaine=paindore.horygin.com : domaine des adresses e-mail de connexion}';

    protected $description = 'Crée le site pilote (magasin général + 3 emplacements) et ses 4 comptes';

    public function handle(
        IdentitySeeder $roles,
        BootstrapAdmin $bootstrap,
        CreateUserWithRole $createUser,
        StorageLocations $locations,
        CodeGenerator $codes,
        AuditTrail $audit,
        Outbox $outbox,
    ): int {
        $name = trim((string) $this->argument('nom'));
        $domain = mb_strtolower(trim((string) $this->option('domaine')));
        if ($name === '' || $domain === '') {
            $this->error('Nom du site et domaine obligatoires.');

            return self::FAILURE;
        }
        if (DB::table('sites')->whereNull('deleted_at')->exists()) {
            $this->error('Des sites existent déjà : le site pilote se crée sur une base vierge (migrate:fresh puis catalogue).');

            return self::FAILURE;
        }

        $roles->run();
        $credentials = array_map(
            fn (array $account) => [$account[0], "{$account[1]}@{$domain}", Str::password(14), (string) random_int(100000, 999999)],
            self::ACCOUNTS,
        );

        try {
            $site = Transaction::run(function () use ($name, $credentials, $bootstrap, $createUser, $locations, $codes, $audit, $outbox) {
                $now = now('UTC');
                $siteId = Id::generate();
                $code = $codes->site();
                $values = [
                    'name' => $name, 'type' => SiteType::Main->value, 'address' => null,
                    'produces_bakery' => false, 'produces_pastry' => false, 'produces_dairy' => false,
                ];
                DB::table('sites')->insert($values + [
                    'id' => $siteId, 'code' => $code, 'is_active' => true, 'version' => 1,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $locations->arrange(null, $siteId, $code, true, true, []);

                [$label, $email, $password, $pin] = $credentials[Permissions::BOOTSTRAP_ROLE];
                $director = $bootstrap->handle($code, null, new UserData($label, $email, $password, pin: $pin))['user_id'];

                $after = ['code' => $code] + $values + ['is_active' => true];
                $audit->record($director, 'identity.site.created', 'sites', $siteId, $siteId, null, $after);
                $outbox->record('identity.site.created', 'sites', $siteId, 1, $after, $siteId);

                foreach ($credentials as $role => [$label, $email, $password, $pin]) {
                    if ($role !== Permissions::BOOTSTRAP_ROLE) {
                        $createUser->handle($director, new UserData($label, $email, $password, pin: $pin), $siteId, $role);
                    }
                }

                return ['code' => $code, 'id' => $siteId];
            });
        } catch (BusinessRuleViolation $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line("# Le Pain Doré : site pilote {$name}");
        $this->line('');
        $this->line("Site {$site['code']} ({$name}) : magasin général, Boulangerie-Pâtisserie, Alimentation générale, Produits laitiers.");
        $this->line("À mettre dans .env : PAIN_DORE_SITE_LABEL=\"{$name}\"");
        $this->line('');
        $this->line('| Rôle | Identifiant | Mot de passe | PIN |');
        $this->line('|---|---|---|---|');
        foreach ($credentials as [$label, $email, $password, $pin]) {
            $this->line("| {$label} | ".strstr($email, '@', true)." | `{$password}` | {$pin} |");
        }

        return self::SUCCESS;
    }
}

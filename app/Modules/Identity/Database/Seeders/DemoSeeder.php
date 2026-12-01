<?php

declare(strict_types=1);

namespace App\Modules\Identity\Database\Seeders;

use App\Modules\Identity\Application\Actions\CreateUser;
use App\Modules\Identity\Application\Data\UserData;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Démonstration : les 4 sites de l'enseigne et un compte par rôle.
 * Mot de passe commun Demo@2026, PIN 2026. Idempotent : un site (même code)
 * ou un compte (même e-mail) existant est conservé tel quel.
 * Les comptes passent par CreateUser (hachage, audit, outbox).
 */
final class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo@2026';

    public const PIN = '2026';

    /** code => [nom, type] */
    public const SITES = [
        'DG' => ['Direction Générale', SiteType::Headquarters],
        'SITE1' => ['Unité de production et magasin central', SiteType::Production],
        'SITE2' => ['Boutique A', SiteType::Shop],
        'SITE3' => ['Boutique B', SiteType::Shop],
    ];

    /** rôle => [nom, e-mail, code du site] */
    public const ACCOUNTS = [
        'director' => ['Directeur Général (démo)', 'directeur@paindore.demo', 'DG'],
        'controller' => ['Contrôleur central (démo)', 'controleur@paindore.demo', 'DG'],
        'purchasing' => ['Responsable Achats (démo)', 'achats@paindore.demo', 'DG'],
        'manager' => ['Gérant Boutique A (démo)', 'gerant@paindore.demo', 'SITE2'],
        'central_storekeeper' => ['Magasinier central (démo)', 'magasinier.central@paindore.demo', 'SITE1'],
        'site_storekeeper' => ['Magasinier Boutique A (démo)', 'magasinier.site@paindore.demo', 'SITE2'],
        'baker' => ['Boulanger (démo)', 'boulanger@paindore.demo', 'SITE1'],
        'oven_operator' => ['Enfourneur (démo)', 'enfourneur@paindore.demo', 'SITE1'],
        'pastry_operator' => ['Pâtissière (démo)', 'patissiere@paindore.demo', 'SITE1'],
        'shopkeeper' => ['Boutiquier Boutique A (démo)', 'boutiquier@paindore.demo', 'SITE2'],
        'cashier' => ['Caissière Boutique A (démo)', 'caissiere@paindore.demo', 'SITE2'],
        'driver' => ['Livreur (démo)', 'livreur@paindore.demo', 'SITE1'],
    ];

    public function __construct(private readonly CreateUser $createUser) {}

    public function run(): void
    {
        $now = now('UTC');

        foreach (self::SITES as $code => [$name, $type]) {
            DB::table('sites')->insertOrIgnore([
                'id' => Id::toBytes(Id::generate()), 'code' => $code, 'name' => $name, 'type' => $type->value,
                'is_active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $siteIds = DB::table('sites')->whereIn('code', array_keys(self::SITES))->pluck('id', 'code');
        $roleIds = DB::table('roles')->pluck('id', 'code');

        foreach (self::ACCOUNTS as $role => [$name, $email, $site]) {
            if (DB::table('users')->where('email', $email)->exists() || ! isset($roleIds[$role])) {
                continue;
            }
            $user = $this->createUser->handle(null, new UserData($name, $email, self::PASSWORD, pin: self::PIN));
            DB::table('user_site_roles')->insert([
                'id' => Id::toBytes(Id::generate()), 'user_id' => Id::toBytes($user->id),
                'site_id' => $siteIds[$site], 'role_id' => $roleIds[$role],
                'version' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}

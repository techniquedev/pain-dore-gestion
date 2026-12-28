<?php

declare(strict_types=1);

namespace App\Modules\Identity\Database\Seeders;

use App\Modules\Identity\Application\Actions\CreateUser;
use App\Modules\Identity\Application\Data\UserData;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Démonstration : les 4 sites de l'enseigne, un compte par rôle
 * et, par boutique, un agent commercial (réception), un contrôleur et de quoi tenir la caisse.
 * Mot de passe et PIN communs lus dans DEMO_PASSWORD et DEMO_PIN (.env du serveur, jamais dans le dépôt).
 * Idempotent : un site (même code)
 * ou un compte (même e-mail) existant est conservé tel quel.
 * Les comptes passent par CreateUser (hachage, audit, outbox).
 */
final class DemoSeeder extends Seeder
{
    private static ?string $testPassword = null;

    private static ?string $testPin = null;

    /** Mot de passe commun des comptes de démo : DEMO_PASSWORD, ou tiré au hasard en test. */
    public static function password(): string
    {
        $value = config('pain_dore.demo_password');
        if (is_string($value) && $value !== '') {
            return $value;
        }
        if (app()->environment('testing')) {
            return self::$testPassword ??= Str::password(16);
        }

        throw new RuntimeException('DEMO_PASSWORD manquant dans .env : mot de passe des comptes de démo (jamais dans le dépôt).');
    }

    /** PIN commun des comptes de démo : DEMO_PIN, ou tiré au hasard en test. */
    public static function pin(): string
    {
        $value = config('pain_dore.demo_pin');
        if (is_string($value) && $value !== '') {
            return $value;
        }
        if (app()->environment('testing')) {
            return self::$testPin ??= (string) random_int(100000, 999999);
        }

        throw new RuntimeException('DEMO_PIN manquant dans .env : PIN des comptes de démo (4 à 6 chiffres, jamais dans le dépôt).');
    }

    /** Vrai si les comptes de démo peuvent être créés ou vérifiés ici. */
    public static function hasSecrets(): bool
    {
        return app()->environment('testing')
            || (is_string(config('pain_dore.demo_password')) && config('pain_dore.demo_password') !== ''
                && is_string(config('pain_dore.demo_pin')) && config('pain_dore.demo_pin') !== '');
    }

    /** code => [nom, type, productions] : deux sites produisent la boulangerie et la pâtisserie (décision du 17/12/2026) */
    public const SITES = [
        'SITE-01' => ['Unité de production et magasin général', SiteType::Main, ['bakery', 'pastry', 'dairy']],
        'SITE-02' => ['Boutique A', SiteType::Shop, ['bakery', 'pastry']],
        'SITE-03' => ['Boutique B', SiteType::Shop, []],
        'SITE-04' => ['Direction Générale', SiteType::Headquarters, []],
    ];

    /** @var list<array{0: string, 1: string, 2: string, 3: string}> rôle, nom, e-mail, code du site */
    public const ACCOUNTS = [
        ['director', 'Directeur Général (démo)', 'directeur@paindore.demo', 'SITE-04'],
        ['purchasing', 'Responsable Achats (démo)', 'achats@paindore.demo', 'SITE-04'],
        ['manager', 'Gérant Boutique A (démo)', 'gerant@paindore.demo', 'SITE-02'],
        ['central_storekeeper', 'Magasinier général (démo)', 'magasinier.central@paindore.demo', 'SITE-01'],
        ['manager', 'Gérant Unité de production (démo)', 'gerant.site1@paindore.demo', 'SITE-01'],
        ['sales_agent', 'Agent commercial Boutique A (démo)', 'agent.site2@paindore.demo', 'SITE-02'],
        ['sales_agent', 'Agent commercial Boutique B (démo)', 'agent.site3@paindore.demo', 'SITE-03'],
        ['production_manager', 'Responsable de production (démo)', 'responsable.production@paindore.demo', 'SITE-01'],
        ['production_manager', 'Responsable de production Boutique A (démo)', 'responsable.production.site2@paindore.demo', 'SITE-02'],
        ['baker', 'Boulanger (démo)', 'boulanger@paindore.demo', 'SITE-01'],
        ['oven_operator', 'Enfourneur (démo)', 'enfourneur@paindore.demo', 'SITE-01'],
        ['pastry_operator', 'Pâtissière (démo)', 'patissiere@paindore.demo', 'SITE-01'],
        ['dairy_producer', 'Producteur laitier (démo)', 'laitier@paindore.demo', 'SITE-01'],
        ['baker', 'Boulanger Boutique A (démo)', 'boulanger.site2@paindore.demo', 'SITE-02'],
        ['oven_operator', 'Enfourneur Boutique A (démo)', 'enfourneur.site2@paindore.demo', 'SITE-02'],
        ['pastry_operator', 'Pâtissière Boutique A (démo)', 'patissiere.site2@paindore.demo', 'SITE-02'],
        ['shopkeeper', 'Boutiquier Boutique A (démo)', 'boutiquier@paindore.demo', 'SITE-02'],
        ['cashier', 'Caissière Boutique A (démo)', 'caissiere@paindore.demo', 'SITE-02'],
        ['cashier', 'Caissière Unité de production (démo)', 'caissiere.site1@paindore.demo', 'SITE-01'],
        ['cashier', 'Caissière Boutique B (démo)', 'caissiere.site3@paindore.demo', 'SITE-03'],
        ['cash_controller', 'Contrôleur Unité de production (démo)', 'controleur.site1@paindore.demo', 'SITE-01'],
        ['cash_controller', 'Contrôleur Boutique A (démo)', 'controleur.site2@paindore.demo', 'SITE-02'],
        ['cash_controller', 'Contrôleur Boutique B (démo)', 'controleur.site3@paindore.demo', 'SITE-03'],
        ['driver', 'Livreur (démo)', 'livreur@paindore.demo', 'SITE-01'],
    ];

    public function __construct(private readonly CreateUser $createUser) {}

    public function run(): void
    {
        $now = now('UTC');

        foreach (self::SITES as $code => [$name, $type, $lines]) {
            DB::table('sites')->insertOrIgnore([
                'id' => Id::generate(), 'code' => $code, 'name' => $name, 'type' => $type->value,
                'produces_bakery' => in_array('bakery', $lines, true), 'produces_pastry' => in_array('pastry', $lines, true), 'produces_dairy' => in_array('dairy', $lines, true),
                'is_active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        CodeGenerator::reserve(CodeGenerator::SITE, count(self::SITES));
        $siteIds = DB::table('sites')->whereIn('code', array_keys(self::SITES))->pluck('id', 'code');
        $roleIds = DB::table('roles')->pluck('id', 'code');

        foreach (self::ACCOUNTS as [$role, $name, $email, $site]) {
            if (DB::table('users')->where('email', $email)->exists() || ! isset($roleIds[$role])) {
                continue;
            }
            $user = $this->createUser->handle(null, new UserData($name, $email, self::password(), pin: self::pin()));
            DB::table('user_site_roles')->insert([
                'id' => Id::generate(), 'user_id' => $user->id,
                'site_id' => $siteIds[$site], 'role_id' => $roleIds[$role],
                'version' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}

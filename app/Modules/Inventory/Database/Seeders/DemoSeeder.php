<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Database\Seeders;

use App\Modules\Identity\Application\Sites;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Entrepôts de démonstration (Magasin, Vitrine) sur le premier site.
 * Idempotent : un entrepôt existant (même site, même code) est conservé.
 * Le site est obtenu par l'interface publique d'Identity, pas par sa table.
 */
final class DemoSeeder extends Seeder
{
    /** code => nom */
    private const WAREHOUSES = [
        'MAG' => 'Magasin',
        'VIT' => 'Vitrine',
    ];

    public function __construct(private readonly Sites $sites) {}

    public function run(): void
    {
        $siteId = $this->sites->firstId();
        if ($siteId === null) {
            $this->command?->warn('Aucun site : entrepôts non créés. Lancer d’abord php artisan user:create-admin.');

            return;
        }

        $now = now('UTC');
        $site = Id::toBytes($siteId);

        foreach (self::WAREHOUSES as $code => $name) {
            DB::table('warehouses')->insertOrIgnore([
                'id' => Id::toBytes(Id::generate()), 'site_id' => $site, 'code' => $code, 'name' => $name,
                'is_active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}

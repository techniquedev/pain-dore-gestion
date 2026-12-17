<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Database\Seeders;

use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Inventory\Application\Actions\ArrangeSite;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Lieux de stock des sites de démonstration, créés comme par l'écran Sites & emplacements :
 * - SITE-01 : E01 magasin général, E02 à E04 emplacements, E05 à E07 ateliers ;
 * - SITE-02 : E01 à E03 emplacements, E04 et E05 ateliers boulangerie et pâtisserie ;
 * - SITE-03 : E01 à E03 emplacements.
 * Idempotent : un lieu existant est gardé. Les sites sont lus par l'interface publique d'Identity.
 */
final class DemoSeeder extends Seeder
{
    public const SITES = ['SITE-01', 'SITE-02', 'SITE-03'];

    public function __construct(private readonly Sites $sites, private readonly ArrangeSite $arrange) {}

    public function run(): void
    {
        $sites = array_column($this->sites->all(), null, 'code');
        foreach (self::SITES as $code) {
            $site = $sites[$code] ?? null;
            if ($site === null) {
                $this->command?->warn("Site {$code} absent : emplacements non créés (lancer le DemoSeeder Identity).");

                continue;
            }
            DB::transaction(fn () => $this->arrange->handle(null, $site['id'], $code, $site['type'] === SiteType::Main->value, true, $site['produces']));
        }
    }
}

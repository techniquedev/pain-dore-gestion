<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\Sites;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductPrices;
use App\Modules\Shared\Application\Contracts\SalesStock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lecture pour l'écran de caisse. Aucun total de la session n'en sort : la clôture se
 * fait à l'aveugle (US-28).
 */
final class Register
{
    public function __construct(
        private readonly ProductLookup $products,
        private readonly ProductPrices $prices,
        private readonly SalesStock $stock,
        private readonly Sites $sites,
    ) {}

    /** @return array{number: string, site: string, warehouse_id: string, opened_at: string}|null session ouverte de la personne */
    public function session(string $userId): ?array
    {
        $session = DB::table('cash_sessions')->where('cashier_id', $userId)->where('status', 'open')->first(['number', 'site_id', 'warehouse_id', 'opened_at']);
        if ($session === null) {
            return null;
        }
        $site = $this->sites->find((string) $session->site_id);

        return [
            'number' => (string) $session->number, 'site' => $site === null ? '' : "{$site['code']} · {$site['name']}",
            'warehouse_id' => (string) $session->warehouse_id,
            'opened_at' => CarbonImmutable::parse((string) $session->opened_at, 'UTC')->toIso8601ZuluString(),
        ];
    }

    /** @return list<array{id: string, sku: string, name: string, category: string, unit_price: int, stock: int}> produits finis ayant un prix détail */
    public function products(string $warehouseId): array
    {
        $prices = $this->prices->retail();
        $levels = $this->stock->sellable($warehouseId);
        $rows = [];
        foreach ($this->products->finishedProducts() as $p) {
            if (($prices[$p->id] ?? 0) > 0) {
                $rows[] = [
                    'id' => $p->id, 'sku' => $p->sku, 'name' => $p->title(), 'category' => $p->category ?? 'Autres',
                    'unit_price' => $prices[$p->id], 'stock' => (int) ($levels[$p->id] ?? '0'),       // vente à la pièce entière
                ];
            }
        }

        return $rows;
    }
}

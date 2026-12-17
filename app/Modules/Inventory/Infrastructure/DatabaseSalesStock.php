<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure;

use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\StockLots;
use App\Modules\Inventory\Application\StockUnits;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Application\Contracts\SalesStock;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Quantity;
use App\Modules\Shared\Domain\StockLocation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Une caisse vend le stock des trois emplacements de son site, chaque produit dans ceux que sa fiche autorise.
 *
 * @phpstan-type Level array{warehouse: string, usable: Quantity, expired: bool}
 */
final class DatabaseSalesStock implements SalesStock
{
    public function __construct(
        private readonly RecordStockMovement $movements,
        private readonly StockLots $lots,
        private readonly ProductLookup $products,
    ) {}

    public function sellingSites(array $siteIds): array
    {
        return array_values(DB::table('warehouses')->whereIn('site_id', $siteIds)->whereIn('type', StockLocation::values())
            ->where('is_active', true)->whereNull('deleted_at')->distinct()->orderBy('site_id')->pluck('site_id')->map(fn ($id) => (string) $id)->all());
    }

    public function sellable(string $siteId): array
    {
        $levels = $this->levels($siteId);
        $infos = $this->products->stockInfos(array_map(strval(...), array_keys($levels)));
        $result = [];
        foreach ($levels as $productId => $byLocation) {
            $total = Quantity::zero('stock');
            foreach (isset($infos[$productId]) ? $this->inOrder($infos[$productId], $byLocation) : [] as $level) {
                $total = $total->add($level['usable']);
            }
            if ($total->isPositive()) {
                $result[(string) $productId] = Decimal::trim($total->toDecimal());
            }
        }

        return $result;
    }

    public function sell(string $actorId, string $permission, string $siteId, array $quantities, string $reason, array $reference): void
    {
        $ids = array_map(strval(...), array_keys($quantities));
        $infos = $this->products->stockInfos($ids);

        // Niveaux verrouillés avant la répartition : un autre mouvement ne peut plus la fausser.
        Transaction::run(function () use ($actorId, $permission, $siteId, $quantities, $reason, $reference, $ids, $infos) {
            $levels = $this->levels($siteId, $ids);
            $lines = [];
            foreach ($quantities as $productId => $quantity) {
                $info = $infos[$productId] ?? throw new BusinessRuleViolation('Produit introuvable ou inactif.');
                $asked = $left = Quantity::of($quantity, 'stock');
                $expired = false;
                foreach ($this->inOrder($info, $levels[$productId] ?? []) as $level) {
                    $expired = $expired || $level['expired'];
                    $taken = $left->subtract($level['usable'])->isNegative() ? $left : $level['usable'];
                    if ($taken->isPositive()) {
                        $lines[] = new MovementLine($level['warehouse'], $info->id, MovementType::Out, $taken->toDecimal(), $reason, neverNegative: true);
                        $left = $left->subtract($taken);
                    }
                }
                if ($left->isPositive()) {
                    throw new BusinessRuleViolation(sprintf('Stock insuffisant pour %s%s : disponible %s, demandé %s.',
                        $info->title(), $expired ? ' hors lots périmés' : '', StockUnits::display($asked->subtract($left), $info), StockUnits::display($asked, $info)));
                }
            }
            $this->movements->handle($actorId, $lines, $reference, null, $permission);
        });
    }

    public function restore(string $actorId, string $permission, string $reason, array $reference): void
    {
        $lines = [];
        foreach (DB::table('stock_movements')->where('reference_type', $reference['type'])->where('reference_id', $reference['id'])
            ->where('type', MovementType::Out->value)->get(['warehouse_id', 'product_id', 'quantity', 'lots']) as $m) {
            $lines[] = new MovementLine(
                (string) $m->warehouse_id, (string) $m->product_id, MovementType::In, ltrim((string) $m->quantity, '-'), $reason,
                lots: $m->lots === null ? [] : json_decode((string) $m->lots, true, 512, JSON_THROW_ON_ERROR),
            );
        }
        if ($lines === []) {
            throw new BusinessRuleViolation('Aucun mouvement de stock à annuler.');
        }
        $this->movements->handle($actorId, $lines, $reference, null, $permission);
    }

    /**
     * Stock vendable dans les trois emplacements d'un site, hors lots périmés.
     *
     * @param  list<string>|null  $lockFor  verrouille les niveaux de ces produits, dans l'ordre de RecordStockMovement ; null : lecture de tous
     * @return array<string, array<string, Level>> produit => emplacement (StockLocation) => stock
     */
    private function levels(string $siteId, ?array $lockFor = null): array
    {
        $rows = DB::table('stock_levels as l')->join('warehouses as w', 'w.id', '=', 'l.warehouse_id')
            ->where('w.site_id', $siteId)->whereIn('w.type', StockLocation::values())->where('w.is_active', true)->whereNull('w.deleted_at')
            ->when($lockFor !== null, fn (Builder $q) => $q->whereIn('l.product_id', $lockFor ?? [])->lock('for update of l'))
            ->orderBy('l.product_id')->orderBy('l.warehouse_id')->get(['l.product_id', 'l.warehouse_id', 'l.quantity', 'w.type']);
        $lots = $this->lots->available(array_values($rows->pluck('warehouse_id')->map(fn ($id) => (string) $id)->unique()->all()));

        $result = [];
        foreach ($rows as $row) {
            $usable = Quantity::of((string) $row->quantity, 'stock');
            $expired = false;
            foreach ($lots[(string) $row->warehouse_id][(string) $row->product_id] ?? [] as $lot) {
                if ($lot['expired']) {
                    $usable = $usable->subtract(Quantity::of($lot['quantity'], 'stock'));
                    $expired = true;
                }
            }
            $result[(string) $row->product_id][(string) $row->type] = [
                'warehouse' => (string) $row->warehouse_id, 'usable' => $usable->isPositive() ? $usable : Quantity::zero('stock'), 'expired' => $expired,
            ];
        }

        return $result;
    }

    /**
     * Emplacement principal du produit, puis ses autres emplacements autorisés.
     *
     * @param  array<string, Level>  $levels
     * @return list<Level>
     */
    private function inOrder(ProductStockInfo $info, array $levels): array
    {
        $locations = array_unique([$info->mainLocation, ...$info->locations]);

        return array_values(array_filter(array_map(fn (string $l) => $levels[$l] ?? null, $locations)));
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lots datés par emplacement (US-23) : la date limite la plus proche part d'abord,
 * et un lot périmé ne sort qu'au rebut.
 * Seul le stock entré avec un lot et une date limite est suivi ; le reste est « sans lot ».
 *
 * put() et take() sont appelées par RecordStockMovement, qui tient déjà le verrou du
 * niveau de stock : il protège aussi les lots de ce produit dans cet emplacement.
 *
 * @phpstan-type Lot array{lot_number: string, expires_on: string, quantity: string}
 * @phpstan-type LotOption array{id: string, lot_number: string, expires_on: string, quantity: string, expired: bool}
 */
final class StockLots
{
    private const SCRAP_ONLY = 'Un lot périmé ne peut sortir qu’au rebut, avec un motif.';

    /**
     * Lots en stock, par date limite, périmés compris (« expired ») : l'écran ne les propose que pour un rebut.
     *
     * @param  list<string>  $warehouseIds
     * @return array<string, array<string, list<LotOption>>> emplacement => produit => lots
     */
    public function available(array $warehouseIds): array
    {
        $result = [];
        foreach (DB::table('stock_lots')->whereIn('warehouse_id', $warehouseIds)->where('quantity', '>', 0)
            ->orderBy('expires_on')->orderBy('lot_number')->get() as $lot) {
            $result[(string) $lot->warehouse_id][(string) $lot->product_id][] = [
                'id' => (string) $lot->id, 'lot_number' => (string) $lot->lot_number, 'expires_on' => (string) $lot->expires_on,
                'quantity' => Decimal::trim((string) $lot->quantity), 'expired' => $this->expired($lot),
            ];
        }

        return $result;
    }

    /**
     * Lot choisi par l'utilisateur, après contrôle.
     *
     * @return array{lot_number: string, expires_on: string}|null null : pas de choix, l'ordre des dates limites s'applique
     */
    public function chosen(?string $lotId, string $warehouseId, string $productId): ?array
    {
        if ($lotId === null || $lotId === '') {
            return null;
        }
        $lot = DB::table('stock_lots')->where('id', $lotId)->where('warehouse_id', $warehouseId)->where('product_id', $productId)
            ->where('quantity', '>', 0)->first() ?? throw new BusinessRuleViolation('Le lot choisi n’est plus en stock : recharger la page et choisir un autre lot.');

        return ['lot_number' => (string) $lot->lot_number, 'expires_on' => (string) $lot->expires_on];
    }

    /**
     * Lots entrés avec un mouvement.
     *
     * @param  list<Lot>  $lots
     * @param  Quantity  $balance  stock après l'entrée : si le stock était négatif, les lots ne le dépassent pas
     * @return list<Lot>
     */
    public function put(string $actorId, string $siteId, string $warehouseId, string $productId, array $lots, Quantity $balance): array
    {
        $added = [];
        foreach ($lots as $lot) {
            $quantity = self::min(Quantity::of($lot['quantity'], 'stock'), $balance);
            if (! $quantity->isPositive()) {
                continue;
            }
            $balance = $balance->subtract($quantity);
            $key = ['warehouse_id' => $warehouseId, 'product_id' => $productId, 'lot_number' => $lot['lot_number'], 'expires_on' => $lot['expires_on']];
            $row = DB::table('stock_lots')->where($key)->first();
            if ($row === null) {
                DB::table('stock_lots')->insert($key + [
                    'id' => Id::generate(), 'site_id' => $siteId, 'quantity' => $quantity->toDecimal(),
                    'version' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'), 'created_by' => $actorId,
                ]);
            } else {
                $this->update($row, Quantity::of((string) $row->quantity, 'stock')->add($quantity));
            }
            $added[] = ['lot_number' => $lot['lot_number'], 'expires_on' => $lot['expires_on'], 'quantity' => $quantity->toDecimal()];
        }

        return $added;
    }

    /**
     * Un lot périmé ne sort qu'au rebut : refuse la sortie si elle le désigne, ou si le
     * stock hors lots périmés ne suffit pas.
     *
     * @param  Quantity  $stock  stock de l'emplacement avant la sortie
     * @param  array{lot_number: string, expires_on: string}|null  $first
     */
    public function ensureNotExpired(string $warehouseId, ProductStockInfo $info, Quantity $stock, Quantity $out, ?array $first): void
    {
        $blocked = Quantity::zero('stock');
        $labels = [];
        foreach ($this->inStock($warehouseId, $info->id) as $lot) {
            if (! $this->expired($lot)) {
                continue;
            }
            $label = "{$lot->lot_number} (date limite ".CarbonImmutable::parse((string) $lot->expires_on)->format('d/m/Y').')';
            if (self::same($lot, $first)) {
                throw new BusinessRuleViolation("{$info->title()} : le lot {$label} est périmé. ".self::SCRAP_ONLY);
            }
            $blocked = $blocked->add(Quantity::of((string) $lot->quantity, 'stock'));
            $labels[] = $label;
        }
        $usable = $stock->subtract($blocked);
        if ($labels !== [] && $usable->subtract($out)->isNegative()) {
            throw new BusinessRuleViolation(sprintf('Stock insuffisant pour %s hors lots périmés : disponible %s, demandé %s. Périmé : %s. %s',
                $info->title(), StockUnits::display($usable, $info), StockUnits::display($out, $info), implode(', ', $labels), self::SCRAP_ONLY));
        }
    }

    /**
     * Sortie : le lot choisi d'abord, puis les dates limites les plus proches, puis le stock sans lot.
     *
     * @param  array{lot_number: string, expires_on: string}|null  $first
     * @param  bool  $withExpired  rebut ou correction de stock ; sinon, les lots périmés ne bougent pas (voir ensureNotExpired)
     * @return list<Lot> lots sortis ; leur total est inférieur à $out si du stock sans lot est parti
     */
    public function take(string $warehouseId, string $productId, Quantity $out, ?array $first, bool $withExpired): array
    {
        $rows = array_filter($this->inStock($warehouseId, $productId), fn (stdClass $l) => $withExpired || ! $this->expired($l));
        $taken = [];
        foreach ([...array_filter($rows, fn (stdClass $l) => self::same($l, $first)), ...array_filter($rows, fn (stdClass $l) => ! self::same($l, $first))] as $row) {
            $available = Quantity::of((string) $row->quantity, 'stock');
            $quantity = self::min($available, $out);
            if (! $quantity->isPositive()) {
                break;
            }
            $this->update($row, $available->subtract($quantity));
            $out = $out->subtract($quantity);
            $taken[] = ['lot_number' => (string) $row->lot_number, 'expires_on' => (string) $row->expires_on, 'quantity' => $quantity->toDecimal()];
        }

        return $taken;
    }

    /**
     * Lots sortis pour un bon de livraison.
     *
     * @return array<string, list<Lot>> par produit
     */
    public function sent(string $deliveryId): array
    {
        $result = [];
        foreach (DB::table('stock_movements')->where('reference_type', 'transfer')->where('reference_id', $deliveryId)
            ->where('type', 'transfer_out')->whereNotNull('lots')->get(['product_id', 'lots']) as $m) {
            $result[(string) $m->product_id] = json_decode((string) $m->lots, true, 512, JSON_THROW_ON_ERROR);
        }

        return $result;
    }

    /** @return array<int, stdClass> par date limite */
    private function inStock(string $warehouseId, string $productId): array
    {
        return DB::table('stock_lots')->where('warehouse_id', $warehouseId)->where('product_id', $productId)->where('quantity', '>', 0)
            ->orderBy('expires_on')->orderBy('lot_number')->get()->all();
    }

    /** @param array{lot_number: string, expires_on: string}|null $lot */
    private static function same(stdClass $row, ?array $lot): bool
    {
        return $lot !== null && $row->lot_number === $lot['lot_number'] && $row->expires_on === $lot['expires_on'];
    }

    private function expired(stdClass $lot): bool
    {
        return (string) $lot->expires_on < now((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'))->format('Y-m-d');
    }

    private function update(stdClass $lot, Quantity $quantity): void
    {
        DB::table('stock_lots')->where('id', $lot->id)->update([
            'quantity' => $quantity->toDecimal(), 'version' => (int) $lot->version + 1, 'updated_at' => now('UTC'),
        ]);
    }

    private static function min(Quantity $a, Quantity $b): Quantity
    {
        return $a->subtract($b)->isNegative() ? $a : $b;
    }
}

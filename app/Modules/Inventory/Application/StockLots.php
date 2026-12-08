<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lots datés par emplacement (US-23) : la date limite la plus proche part d'abord.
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
    /**
     * Lots en stock, dans l'ordre proposé.
     *
     * @param  list<string>  $warehouseIds
     * @param  bool  $shipping  expédition : les lots périmés sont proposés en dernier
     * @return array<string, array<string, list<LotOption>>> emplacement => produit => lots
     */
    public function available(array $warehouseIds, bool $shipping = true): array
    {
        $result = [];
        foreach ($this->ordered(DB::table('stock_lots')->whereIn('warehouse_id', $warehouseIds)->where('quantity', '>', 0)
            ->orderBy('expires_on')->orderBy('lot_number')->get()->all(), $shipping) as $lot) {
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
     * Sortie : le lot choisi d'abord, puis les dates limites les plus proches, puis le stock
     * sans lot. Pour une expédition, un lot périmé non choisi ne part qu'en dernier recours.
     *
     * @param  Quantity  $stock  stock avant la sortie
     * @param  array{lot_number: string, expires_on: string}|null  $first
     * @return list<Lot> lots sortis ; leur total est inférieur à $out si du stock sans lot est parti
     */
    public function take(string $warehouseId, string $productId, Quantity $stock, Quantity $out, ?array $first, bool $shipping): array
    {
        $rows = $this->ordered(DB::table('stock_lots')->where('warehouse_id', $warehouseId)->where('product_id', $productId)->where('quantity', '>', 0)
            ->orderBy('expires_on')->orderBy('lot_number')->get()->all(), $shipping);
        $untracked = $stock;
        foreach ($rows as $row) {
            $untracked = $untracked->subtract(Quantity::of((string) $row->quantity, 'stock'));
        }
        $isFirst = fn (stdClass $l) => $first !== null && $l->lot_number === $first['lot_number'] && $l->expires_on === $first['expires_on'];
        $rows = [...array_filter($rows, $isFirst), ...array_filter($rows, fn (stdClass $l) => ! $isFirst($l))];

        $taken = [];
        foreach ($rows as $row) {
            if ($shipping && $this->expired($row) && ! $isFirst($row) && $untracked->isPositive()) {
                $out = $out->subtract(self::min($out, $untracked));
                $untracked = Quantity::zero('stock');
            }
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

    /**
     * @param  array<int, stdClass>  $lots  par date limite
     * @return list<stdClass>
     */
    private function ordered(array $lots, bool $shipping): array
    {
        return $shipping
            ? [...array_filter($lots, fn (stdClass $l) => ! $this->expired($l)), ...array_filter($lots, fn (stdClass $l) => $this->expired($l))]
            : array_values($lots);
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

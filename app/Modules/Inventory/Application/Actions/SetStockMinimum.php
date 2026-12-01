<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Surcharge, pour un site, le stock minimum global d'une matière (US-16).
 * $quantity null retire la surcharge (le minimum global s'applique de nouveau).
 * Toute modification est tracée dans le journal d'audit.
 */
final class SetStockMinimum
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly ProductLookup $products,
        private readonly Sites $sites,
    ) {}

    public function handle(string $actorId, string $siteId, string $productId, ?string $quantity): void
    {
        $this->authorizer->ensure($actorId, Permissions::MINIMUM_MANAGE, $siteId);

        $site = $this->sites->find($siteId) ?? throw new BusinessRuleViolation('Site inconnu.');
        $product = $this->products->stockInfo($productId);
        if ($product === null || $product->type !== 'raw') {
            throw new BusinessRuleViolation('Matière première inconnue.');
        }
        $value = null;
        if ($quantity !== null) {
            try {
                $parsed = Quantity::of($quantity, $product->stockUnitCode);
            } catch (InvalidArgumentException) {
                throw new BusinessRuleViolation('Quantité invalide (3 décimales au plus).');
            }
            if ($parsed->isNegative()) {
                throw new BusinessRuleViolation('Le stock minimum ne peut pas être négatif.');
            }
            $value = $parsed->toDecimal();
        }

        Transaction::run(function () use ($actorId, $site, $productId, $value) {
            $siteBin = Id::toBytes($site['id']);
            $existing = DB::table('stock_minimums')->where('site_id', $siteBin)->where('product_id', Id::toBytes($productId))
                ->lockForUpdate()->first(['id', 'quantity', 'version']);
            $now = now('UTC');

            if ($existing === null) {
                $id = Id::generate();
                $version = 1;
                DB::table('stock_minimums')->insert([
                    'id' => Id::toBytes($id), 'site_id' => $siteBin, 'product_id' => Id::toBytes($productId), 'quantity' => $value,
                    'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => Id::toBytes($actorId),
                ]);
            } else {
                $id = (string) Id::fromBytes($existing->id);
                $version = (int) $existing->version + 1;
                DB::table('stock_minimums')->where('id', $existing->id)->update(['quantity' => $value, 'version' => $version, 'updated_at' => $now]);
            }

            $payload = ['site_id' => $site['id'], 'product_id' => $productId, 'quantity' => $value];
            $this->audit->record($actorId, 'inventory.minimum.changed', 'stock_minimums', $id, $site['id'],
                ['quantity' => $existing?->quantity === null ? null : (string) $existing->quantity], $payload);
            $this->outbox->record('inventory.minimum.changed', 'stock_minimums', $id, $version, $payload, $site['id']);
        });
    }
}

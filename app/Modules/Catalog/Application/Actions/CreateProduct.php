<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Actions;

use App\Modules\Catalog\Application\Data\ProductData;
use App\Modules\Catalog\Infrastructure\Models\Product;
use App\Modules\Catalog\Infrastructure\Models\ProductPrice;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use Illuminate\Support\Facades\DB;

/**
 * Crée un produit (fini ou matière première) et, s'il est fourni, son prix
 * enseigne. Une transaction : produit + prix + audit + outbox, ou rien.
 */
final class CreateProduct
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
    ) {
    }

    public function handle(string $actorId, ProductData $data): Product
    {
        $this->authorizer->ensure($actorId, Permissions::PRODUCT_CREATE);

        if (! in_array($data->type, ['finished', 'raw'], true)) {
            throw new BusinessRuleViolation('Type de produit invalide.');
        }
        $threshold = Quantity::of($data->alertThreshold, 'base');
        if ($threshold->isNegative()) {
            throw new BusinessRuleViolation("Le seuil d'alerte ne peut pas être négatif.");
        }
        $data->price?->assertNotNegative();

        return Transaction::run(function () use ($actorId, $data, $threshold) {
            $product = Product::create([
                'sku' => $data->sku,
                'name' => $data->name,
                'type' => $data->type,
                'category_id' => $data->categoryId,
                'stock_unit_id' => $data->stockUnitId,
                'alert_threshold' => $threshold->toDecimal(),
                'allow_negative_stock' => $data->allowNegativeStock,
                'created_by' => $actorId,
            ]);

            if ($data->price !== null) {
                ProductPrice::create([
                    'product_id' => $product->id,
                    'site_id' => null,
                    'amount' => $data->price->amount,
                    'valid_from' => now('UTC'),
                    'created_by' => $actorId,
                ]);
            }

            $payload = [
                'sku' => $data->sku, 'name' => $data->name, 'type' => $data->type,
                'category_id' => $data->categoryId, 'stock_unit_id' => $data->stockUnitId,
                'alert_threshold' => $threshold->toDecimal(), 'allow_negative_stock' => $data->allowNegativeStock,
                'price' => $data->price?->amount,
            ];

            DB::table('audit_logs')->insert([
                'id' => Id::toBytes(Id::generate()),
                'site_id' => null,
                'user_id' => Id::toBytes($actorId),
                'action' => 'catalog.product.created', 'entity' => 'products',
                'entity_id' => Id::toBytes($product->id),
                'before' => null, 'after' => json_encode($payload), 'created_at' => now('UTC'),
            ]);

            $this->outbox->record('catalog.product.created', 'products', $product->id, 1, $payload, null);

            return $product;
        });
    }
}

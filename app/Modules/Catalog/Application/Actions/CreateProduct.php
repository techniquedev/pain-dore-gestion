<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Actions;

use App\Modules\Catalog\Application\Data\ProductData;
use App\Modules\Catalog\Application\ProductNames;
use App\Modules\Catalog\Application\ProductRules;
use App\Modules\Catalog\Domain\PriceType;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Crée un produit fini ou une matière première, avec ses prix ou son coût s'ils
 * sont fournis (direction seulement). Une transaction : produit + prix + audit +
 * outbox, ou rien. Le code est automatique ; le stock commence à 0 (aucun mouvement).
 */
final class CreateProduct
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly CodeGenerator $codes,
        private readonly ProductRules $rules,
        private readonly ProductNames $names,
        private readonly ChangeProductPrice $prices,
        private readonly ChangeReferenceCost $costs,
    ) {}

    /** @return array{id: string, sku: string} */
    public function handle(string $actorId, ProductData $data): array
    {
        $this->authorizer->ensure($actorId, Permissions::PRODUCT_CREATE);
        if ($data->hasPrices()) {
            $this->authorizer->ensure($actorId, Permissions::PRICE_UPDATE);
        }
        if (! in_array($data->type, ['finished', 'raw'], true)) {
            throw new BusinessRuleViolation('Type de produit invalide.');
        }

        return Transaction::run(function () use ($actorId, $data) {
            $sheet = $this->rules->values($actorId, $data->sheet, $data->type, $data->stockUnitId);
            $this->names->ensureFree($data->sheet->name);
            $id = Id::generate();
            $sku = $this->codes->product($data->type);
            $now = now('UTC');
            $values = ['sku' => $sku, 'type' => $data->type, 'stock_unit_id' => $data->stockUnitId] + $sheet;
            DB::table('products')->insert($values + [
                'id' => $id, 'allow_negative_stock' => false, 'is_active' => true, 'version' => 1,
                'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
            ]);

            $this->audit->record($actorId, 'catalog.product.created', 'products', $id, null, null, $values);
            $this->outbox->record('catalog.product.created', 'products', $id, 1, $values, null);

            if ($data->retailPrice !== null) {
                $this->prices->handle($actorId, $id, PriceType::Retail, $data->retailPrice);
            }
            if ($data->wholesalePrice !== null) {
                $this->prices->handle($actorId, $id, PriceType::Wholesale, $data->wholesalePrice);
            }
            if ($data->referenceCost !== null) {
                $this->costs->handle($actorId, $id, $data->referenceCost);
            }

            return ['id' => $id, 'sku' => $sku];
        });
    }
}

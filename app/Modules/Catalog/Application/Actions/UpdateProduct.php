<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Actions;

use App\Modules\Catalog\Application\Data\ProductSheet;
use App\Modules\Catalog\Application\ProductRules;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Modifie la fiche d'un produit. Le code, le type et l'unité de stock ne changent
 * pas (le journal des stocks en dépend) ; les prix ont leurs propres Actions.
 *
 * Verrouillage optimiste : l'écran envoie la version qu'il a lue ; si le produit
 * a été modifié entre-temps, rien n'est écrit.
 */
final class UpdateProduct
{
    public const CONFLICT = 'Ce produit a été modifié entre-temps, rechargez la page.';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly ProductRules $rules,
    ) {}

    public function handle(string $actorId, string $productId, int $expectedVersion, ProductSheet $sheet, bool $isActive = true): void
    {
        $this->authorizer->ensure($actorId, Permissions::PRODUCT_UPDATE);

        Transaction::run(function () use ($actorId, $productId, $expectedVersion, $sheet, $isActive) {
            $product = DB::table('products')->where('id', $productId)->whereNull('deleted_at')->lockForUpdate()->first();
            if ($product === null) {
                throw new BusinessRuleViolation('Produit inconnu.');
            }
            if ((int) $product->version !== $expectedVersion) {
                throw new BusinessRuleViolation(self::CONFLICT);
            }

            $values = $this->rules->values($actorId, $sheet, (string) $product->type, (string) $product->stock_unit_id) + ['is_active' => $isActive];
            $version = $expectedVersion + 1;
            DB::table('products')->where('id', $productId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);

            $before = array_intersect_key((array) $product, $values);
            $this->audit->record($actorId, 'catalog.product.updated', 'products', $productId, null, $before, $values);
            $this->outbox->record('catalog.product.updated', 'products', $productId, $version, $values, null);
        });
    }
}

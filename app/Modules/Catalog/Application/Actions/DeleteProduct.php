<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Actions;

use App\Modules\Catalog\Application\ProductInUse;
use App\Modules\Catalog\Application\ProductUsages;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Infrastructure\PhotoStore;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Supprime réellement un article jamais utilisé, avec ses prix et ses minimums. Un article qui a
 * servi est refusé (ProductInUse). Son code n'est jamais réattribué : la séquence ne recule pas.
 */
final class DeleteProduct
{
    private const FOREIGN_KEY_VIOLATION = '23503';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly ProductUsages $usages,
        private readonly PhotoStore $photos,
    ) {}

    /** @return array{sku: string, type: string} */
    public function handle(string $actorId, string $productId): array
    {
        $this->authorizer->ensure($actorId, Permissions::PRODUCT_DELETE);

        try {
            return Transaction::run(function () use ($actorId, $productId) {
                $product = DB::table('products')->where('id', $productId)->whereNull('deleted_at')->lockForUpdate()->first()
                    ?? throw new BusinessRuleViolation('Produit inconnu.');
                if ($this->usages->isUsed($productId)) {
                    throw new ProductInUse;
                }
                $this->usages->forget($productId);
                DB::table('products')->where('id', $productId)->delete();

                $before = array_diff_key((array) $product, array_flip(['id', 'version', 'created_at', 'updated_at', 'created_by', 'deleted_at']));
                $this->audit->record($actorId, 'catalog.product.deleted', 'products', $productId, null, $before);
                $this->outbox->record('catalog.product.deleted', 'products', $productId, (int) $product->version + 1, ['sku' => $product->sku], null);
                if ($product->photo_path !== null) {
                    Transaction::afterCommit(fn () => $this->photos->delete((string) $product->photo_path));
                }

                return ['sku' => (string) $product->sku, 'type' => (string) $product->type];
            });
        } catch (QueryException $e) {
            // Dernier filet : une table cite encore l'article, ou il vient de servir.
            throw $e->getCode() === self::FOREIGN_KEY_VIOLATION ? new ProductInUse : $e;
        }
    }
}

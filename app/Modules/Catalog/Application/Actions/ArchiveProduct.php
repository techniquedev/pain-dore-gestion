<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Actions;

use App\Modules\Catalog\Application\ProductNames;
use App\Modules\Catalog\Application\ProductUsages;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Archive un article (is_active = false) : il quitte les listes et les choix, son historique reste.
 * La direction peut le réactiver.
 */
final class ArchiveProduct
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly ProductUsages $usages,
        private readonly ProductNames $names,
    ) {}

    /** @return array{sku: string, type: string} */
    public function archive(string $actorId, string $productId): array
    {
        $this->authorizer->ensure($actorId, Permissions::PRODUCT_DELETE);

        return Transaction::run(function () use ($actorId, $productId) {
            $product = $this->locked($productId);
            if (! $product->is_active) {
                throw new BusinessRuleViolation('Cet article est déjà archivé.');
            }
            // Un article archivé ne bouge plus : son stock et ses bons en cours resteraient bloqués.
            $pending = $this->usages->pending($productId);
            if ($pending !== []) {
                throw new BusinessRuleViolation('Impossible d’archiver cet article pour le moment. Encore en cours : '.implode(', ', $pending).'.');
            }

            return $this->switch($actorId, $product, false, 'catalog.product.archived');
        });
    }

    /** @return array{sku: string, type: string} */
    public function restore(string $actorId, string $productId): array
    {
        $this->authorizer->ensure($actorId, Permissions::PRODUCT_RESTORE);

        return Transaction::run(function () use ($actorId, $productId) {
            $product = $this->locked($productId);
            if ($product->is_active) {
                throw new BusinessRuleViolation('Cet article est déjà actif.');
            }
            $this->names->ensureFree((string) $product->name, $productId, true, $product->format === null ? null : (string) $product->format);

            return $this->switch($actorId, $product, true, 'catalog.product.restored');
        });
    }

    private function locked(string $productId): stdClass
    {
        return DB::table('products')->where('id', $productId)->whereNull('deleted_at')->lockForUpdate()->first()
            ?? throw new BusinessRuleViolation('Produit inconnu.');
    }

    /** @return array{sku: string, type: string} */
    private function switch(string $actorId, stdClass $product, bool $active, string $event): array
    {
        $id = (string) $product->id;
        $version = (int) $product->version + 1;
        DB::table('products')->where('id', $id)->update(['is_active' => $active, 'version' => $version, 'updated_at' => now('UTC')]);
        $this->audit->record($actorId, $event, 'products', $id, null, ['is_active' => ! $active], ['is_active' => $active]);
        $this->outbox->record($event, 'products', $id, $version, ['is_active' => $active], null);

        return ['sku' => (string) $product->sku, 'type' => (string) $product->type];
    }
}

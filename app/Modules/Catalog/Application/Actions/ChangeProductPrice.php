<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Actions;

use App\Modules\Catalog\Domain\PriceType;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Change le prix détail ou gros d'un produit fini (prix de l'enseigne).
 * Rien n'est modifié ni supprimé : le prix en cours est clos (valid_to) et un
 * nouveau prix daté est créé. $amount null retire le prix (ex. pas de prix gros
 * pour un gâteau sur commande). Réservé à la direction (catalog.price.update).
 */
final class ChangeProductPrice
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(string $actorId, string $productId, PriceType $type, ?int $amount): void
    {
        $this->authorizer->ensure($actorId, Permissions::PRICE_UPDATE);
        if ($amount !== null && $amount <= 0) {
            throw new BusinessRuleViolation('Le prix doit être un montant positif en FCFA.');
        }

        Transaction::run(function () use ($actorId, $productId, $type, $amount) {
            $product = DB::table('products')->where('id', Id::toBytes($productId))->whereNull('deleted_at')
                ->lockForUpdate()->first(['type']);
            if ($product === null || $product->type !== 'finished') {
                throw new BusinessRuleViolation('Les prix de vente ne concernent que les produits finis.');
            }

            $current = DB::table('product_prices')->where('product_id', Id::toBytes($productId))
                ->where('price_type', $type->value)->whereNull('site_id')->whereNull('valid_to')
                ->lockForUpdate()->first(['id', 'amount', 'valid_from']);
            $before = $current === null ? null : (int) $current->amount;
            if ($before === $amount) {
                throw new BusinessRuleViolation('Le prix est inchangé.');
            }

            // Instant du changement, toujours postérieur au début du prix clos (contrainte valid_to > valid_from).
            $now = CarbonImmutable::now('UTC');
            if ($current !== null && CarbonImmutable::parse((string) $current->valid_from, 'UTC')->greaterThanOrEqualTo($now)) {
                $now = CarbonImmutable::parse((string) $current->valid_from, 'UTC')->addMicrosecond();
            }
            $at = $now->format('Y-m-d H:i:s.u');   // chaîne : le query builder tronquerait les microsecondes
            if ($current !== null) {
                DB::table('product_prices')->where('id', $current->id)->update(['valid_to' => $at, 'version' => DB::raw('version + 1'), 'updated_at' => $at]);
            }
            $priceId = Id::generate();
            if ($amount !== null) {
                DB::table('product_prices')->insert([
                    'id' => Id::toBytes($priceId), 'product_id' => Id::toBytes($productId), 'price_type' => $type->value,
                    'site_id' => null, 'amount' => $amount, 'valid_from' => $at, 'version' => 1,
                    'created_at' => $at, 'updated_at' => $at, 'created_by' => Id::toBytes($actorId),
                ]);
            }

            $payload = ['product_id' => $productId, 'price_type' => $type->value, 'amount' => $amount, 'valid_from' => $at];
            $this->audit->record($actorId, 'catalog.price.changed', 'products', $productId, null, ['price_type' => $type->value, 'amount' => $before], $payload);
            $this->outbox->record('catalog.price.changed', 'product_prices', $priceId, 1, $payload, null);
        });
    }
}

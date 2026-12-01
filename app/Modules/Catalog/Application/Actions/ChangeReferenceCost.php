<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Actions;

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
 * Coût de référence d'une matière première (FCFA par unité d'achat), saisi par
 * la direction en attendant le prix moyen pondéré des achats (S6). Historisé
 * comme les prix. Les coûts de revient des fiches techniques sont calculés à la
 * lecture : ils suivent immédiatement le nouveau coût (US-13 critère 3).
 */
final class ChangeReferenceCost
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(string $actorId, string $productId, int $amount): void
    {
        $this->authorizer->ensure($actorId, Permissions::PRICE_UPDATE);
        if ($amount <= 0) {
            throw new BusinessRuleViolation('Le coût de référence doit être un montant positif en FCFA.');
        }

        Transaction::run(function () use ($actorId, $productId, $amount) {
            $product = DB::table('products')->where('id', Id::toBytes($productId))->whereNull('deleted_at')
                ->lockForUpdate()->first(['type']);
            if ($product === null || $product->type !== 'raw') {
                throw new BusinessRuleViolation('Le coût de référence ne concerne que les matières premières.');
            }

            $current = DB::table('product_costs')->where('product_id', Id::toBytes($productId))->whereNull('valid_to')
                ->lockForUpdate()->first(['id', 'amount', 'valid_from']);
            if ($current !== null && (int) $current->amount === $amount) {
                throw new BusinessRuleViolation('Le coût de référence est inchangé.');
            }

            // Instant du changement, toujours postérieur au début du prix clos (contrainte valid_to > valid_from).
            $now = CarbonImmutable::now('UTC');
            if ($current !== null && CarbonImmutable::parse((string) $current->valid_from, 'UTC')->greaterThanOrEqualTo($now)) {
                $now = CarbonImmutable::parse((string) $current->valid_from, 'UTC')->addMicrosecond();
            }
            $at = $now->format('Y-m-d H:i:s.u');   // chaîne : le query builder tronquerait les microsecondes
            if ($current !== null) {
                DB::table('product_costs')->where('id', $current->id)->update(['valid_to' => $at, 'version' => DB::raw('version + 1'), 'updated_at' => $at]);
            }
            $costId = Id::generate();
            DB::table('product_costs')->insert([
                'id' => Id::toBytes($costId), 'product_id' => Id::toBytes($productId), 'amount' => $amount,
                'valid_from' => $at, 'version' => 1, 'created_at' => $at, 'updated_at' => $at, 'created_by' => Id::toBytes($actorId),
            ]);

            $payload = ['product_id' => $productId, 'amount' => $amount, 'valid_from' => $at];
            $this->audit->record($actorId, 'catalog.reference_cost.changed', 'products', $productId, null, ['amount' => $current === null ? null : (int) $current->amount], $payload);
            $this->outbox->record('catalog.reference_cost.changed', 'product_costs', $costId, 1, $payload, null);
        });
    }
}

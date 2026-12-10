<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\CashBook;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Remise des recettes, étape 2 : le gérant verse à la direction toutes les remises d'un site
 * qu'il a reçues et pas encore versées, sauf celles que la direction a déjà reçues elle-même.
 * Montant versé = somme de ce qu'il a reçu.
 */
final class RemitToDirection
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly CodeGenerator $codes,
        private readonly CashBook $book,
    ) {}

    /** @return string numéro du versement */
    public function handle(string $actorId, string $siteId): string
    {
        $this->codes->ensureAvailable();

        return Transaction::run(function () use ($actorId, $siteId) {
            $this->authorizer->ensure($actorId, Permissions::HANDOVER_CONFIRM, $siteId);
            $handovers = DB::table('cash_handovers')->where('site_id', $siteId)->where('received_by', $actorId)
                ->whereNull('direction_by')->whereNull('remittance_id')->orderBy('number')->lockForUpdate()->get(['id', 'number', 'received_amount', 'version']);
            if ($handovers->isEmpty()) {
                throw new BusinessRuleViolation('Aucune remise à verser à la direction pour ce site.');
            }
            $number = $this->codes->remittance();
            $id = Id::generate();
            $values = [
                'number' => $number, 'status' => 'pending', 'declared_amount' => (int) $handovers->sum('received_amount'),
                'declared_by' => $actorId, 'declared_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            ];
            DB::table('cash_remittances')->insert($values + ['id' => $id, 'site_id' => $siteId] + $this->book->common($actorId));
            $this->book->trace($actorId, 'sales.remittance.declared', 'cash_remittances', $id, 1, $siteId, null, $values + ['handovers' => $handovers->pluck('number')->all()]);

            foreach ($handovers as $h) {
                $version = (int) $h->version + 1;
                DB::table('cash_handovers')->where('id', $h->id)->update(['remittance_id' => $id, 'version' => $version, 'updated_at' => now('UTC')]);
                $this->book->trace($actorId, 'sales.handover.remitted', 'cash_handovers', (string) $h->id, $version, $siteId, ['remittance_id' => null], ['remittance_id' => $id]);
            }

            return $number;
        });
    }
}

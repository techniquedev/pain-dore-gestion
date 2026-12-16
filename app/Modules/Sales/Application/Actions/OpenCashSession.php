<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\CashBook;
use App\Modules\Sales\Application\DrawerFund;
use App\Modules\Sales\Application\SalesAccess;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Ouverture de caisse avec le fond compté dans le tiroir (US-28). Une seule session ouverte par personne (RG-07).
 * Un fond différent de celui laissé à la clôture précédente alerte le gérant et la direction (DrawerFund).
 */
final class OpenCashSession
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly SalesAccess $access,
        private readonly CodeGenerator $codes,
        private readonly CashBook $book,
        private readonly DrawerFund $drawer,
    ) {}

    /** @return array{id: string, number: string} */
    public function handle(string $actorId, string $warehouseId, int $openingAmount): array
    {
        $this->codes->ensureAvailable();
        if ($openingAmount < 0) {
            throw new BusinessRuleViolation('Le fond de caisse ne peut pas être négatif.');
        }
        $location = array_column($this->access->locations($actorId), null, 'id')[$warehouseId]
            ?? throw new BusinessRuleViolation('Point de vente introuvable, inactif ou hors de vos sites.');
        $this->authorizer->ensure($actorId, Permissions::SALE_CREATE, $location['site_id']);

        return Transaction::run(function () use ($actorId, $warehouseId, $openingAmount, $location) {
            // Le verrou de la séquence sérialise les ouvertures : le contrôle qui suit est sûr.
            $number = $this->codes->cashSession();
            if (DB::table('cash_sessions')->where('cashier_id', $actorId)->where('status', 'open')->exists()) {
                throw new BusinessRuleViolation('Votre caisse est déjà ouverte : la clôturer avant d’en ouvrir une autre.');
            }
            $id = Id::generate();
            $values = [
                'number' => $number, 'warehouse_id' => $warehouseId, 'cashier_id' => $actorId, 'status' => 'open',
                'opened_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'opening_amount' => $openingAmount,
            ];
            DB::table('cash_sessions')->insert($values + ['id' => $id, 'site_id' => $location['site_id']] + $this->book->common($actorId));
            $this->book->trace($actorId, 'sales.session.opened', 'cash_sessions', $id, 1, $location['site_id'], null, $values);
            $this->drawer->checkOpening($actorId, $id, $warehouseId);

            return ['id' => $id, 'number' => $number];
        });
    }
}

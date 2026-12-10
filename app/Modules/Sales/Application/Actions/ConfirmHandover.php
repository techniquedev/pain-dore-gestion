<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application\Actions;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\CashBook;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Money;
use Illuminate\Support\Facades\DB;

/**
 * Remise des recettes : le gérant du site et la direction confirment chacun ce qu'ils reçoivent, indépendamment
 * et dans n'importe quel ordre. Le gérant compte sans connaître le montant remis ; la direction le voit.
 * Une remise reçue par le gérant, et pas par la direction, lui reste à verser. La direction ne confirme plus
 * une remise déjà versée : elle confirme le versement. Tout écart ouvre une alerte à la direction.
 */
final class ConfirmHandover
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Accounts $accounts,
        private readonly CodeGenerator $codes,
        private readonly CashBook $book,
        private readonly AlertBook $alerts,
    ) {}

    public function handle(string $actorId, string $handoverId, int $receivedAmount): void
    {
        $this->codes->ensureAvailable();
        if ($receivedAmount < 0) {
            throw new BusinessRuleViolation('Le montant reçu ne peut pas être négatif.');
        }

        Transaction::run(function () use ($actorId, $handoverId, $receivedAmount) {
            $handover = DB::table('cash_handovers')->where('id', $handoverId)->lockForUpdate()->first() ?? throw new BusinessRuleViolation('Remise introuvable.');
            $siteId = (string) $handover->site_id;
            $this->authorizer->ensure($actorId, Permissions::HANDOVER_CONFIRM, $siteId);
            $direction = $this->authorizer->allows($actorId, Permissions::REMITTANCE_CONFIRM, $siteId);
            if ((string) $handover->declared_by === $actorId) {
                throw new BusinessRuleViolation('Une remise est confirmée par une autre personne que celle qui remet l’argent.');
            }
            if (($direction ? $handover->direction_by : $handover->received_by) !== null) {
                throw new BusinessRuleViolation("La remise {$handover->number} est déjà confirmée par ".($direction ? 'la direction.' : 'le gérant.'));
            }
            if ($direction && $handover->remittance_id !== null) {
                throw new BusinessRuleViolation("La remise {$handover->number} est déjà versée à la direction : confirmez le versement.");
            }
            $gap = $receivedAmount - (int) $handover->declared_amount;
            $version = (int) $handover->version + 1;
            $at = now('UTC')->format('Y-m-d H:i:s.u');
            $values = $direction
                ? ['direction_amount' => $receivedAmount, 'direction_by' => $actorId, 'direction_at' => $at, 'direction_gap' => $gap]
                : ['received_amount' => $receivedAmount, 'received_by' => $actorId, 'received_at' => $at, 'gap_amount' => $gap];
            $values['status'] = 'confirmed';
            DB::table('cash_handovers')->where('id', $handoverId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
            $this->book->trace($actorId, 'sales.handover.confirmed', 'cash_handovers', $handoverId, $version, $siteId, ['status' => (string) $handover->status], $values);

            if ($gap !== 0) {
                $names = $this->accounts->names([(string) $handover->declared_by, $actorId]);
                $money = fn (int $amount) => Money::fcfa($amount)->format();
                $this->alerts->open($actorId, 'handover_gap', 'high', $siteId, sprintf(
                    'Remise %s : %s de %s. %s remis par %s, %s reçus par %s (%s).',
                    $handover->number, $gap < 0 ? 'manquant' : 'excédent', $money(abs($gap)),
                    $money((int) $handover->declared_amount), $names[(string) $handover->declared_by] ?? 'compte inconnu',
                    $money($receivedAmount), $names[$actorId] ?? 'compte inconnu', $direction ? 'direction' : 'gérant du site',
                ), ['type' => CashBook::SESSION, 'id' => (string) $handover->session_id, 'number' => (string) DB::table('cash_sessions')->where('id', $handover->session_id)->value('number')]);
            }
        });
    }
}

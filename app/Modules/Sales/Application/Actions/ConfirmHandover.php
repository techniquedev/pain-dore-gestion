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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Remise des recettes, étape 1 : le gérant du site compte ce qu'il reçoit du vendeur, sans
 * connaître le montant remis, puis le versera à la direction. La direction ne confirme que
 * sur un site sans gérant actif : l'argent est alors arrivé. Tout écart ouvre une alerte à la direction.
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
            $manager = $this->authorizer->allows($actorId, Permissions::HANDOVER_CONFIRM, $siteId);
            if (! $manager && ! $this->directionMayConfirm($actorId, $siteId)) {
                throw new AuthorizationException('Seul le gérant du site confirme cette remise.');
            }
            if ($handover->status !== 'pending') {
                throw new BusinessRuleViolation("La remise {$handover->number} est déjà confirmée.");
            }
            if ((string) $handover->declared_by === $actorId) {
                throw new BusinessRuleViolation('Une remise est confirmée par une autre personne que celle qui remet l’argent.');
            }
            $gap = $receivedAmount - (int) $handover->declared_amount;
            $version = (int) $handover->version + 1;
            $values = [
                'status' => 'confirmed', 'received_amount' => $receivedAmount, 'received_by' => $actorId,
                'received_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'gap_amount' => $gap, 'needs_remittance' => $manager,
            ];
            DB::table('cash_handovers')->where('id', $handoverId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
            $this->book->trace($actorId, 'sales.handover.confirmed', 'cash_handovers', $handoverId, $version, $siteId, ['status' => 'pending'], $values);

            if ($gap !== 0) {
                $names = $this->accounts->names([(string) $handover->declared_by, $actorId]);
                $money = fn (int $amount) => Money::fcfa($amount)->format();
                $this->alerts->open($actorId, 'handover_gap', 'high', $siteId, sprintf(
                    'Remise %s : %s de %s. %s remis par %s, %s reçus par %s.',
                    $handover->number, $gap < 0 ? 'manquant' : 'excédent', $money(abs($gap)),
                    $money((int) $handover->declared_amount), $names[(string) $handover->declared_by] ?? 'compte inconnu', $money($receivedAmount), $names[$actorId] ?? 'compte inconnu',
                ), ['type' => CashBook::SESSION, 'id' => (string) $handover->session_id, 'number' => (string) DB::table('cash_sessions')->where('id', $handover->session_id)->value('number')]);
            }
        });
    }

    /** La direction reçoit elle-même la remise d'un site qui n'a aucun gérant actif. */
    private function directionMayConfirm(string $actorId, string $siteId): bool
    {
        return $this->authorizer->allows($actorId, Permissions::REMITTANCE_CONFIRM, $siteId)
            && $this->accounts->holders(Permissions::HANDOVER_CONFIRM, $siteId) === [];
    }
}

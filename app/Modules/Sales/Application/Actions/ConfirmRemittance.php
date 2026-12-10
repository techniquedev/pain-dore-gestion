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
 * Remise des recettes, étape 2 (suite) : la direction compte ce qu'elle reçoit du gérant, sans
 * connaître le montant versé. Tout écart ouvre une alerte à la direction.
 */
final class ConfirmRemittance
{
    public const SUBJECT = 'cash_remittance';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Accounts $accounts,
        private readonly CodeGenerator $codes,
        private readonly CashBook $book,
        private readonly AlertBook $alerts,
    ) {}

    public function handle(string $actorId, string $remittanceId, int $receivedAmount): void
    {
        $this->codes->ensureAvailable();
        if ($receivedAmount < 0) {
            throw new BusinessRuleViolation('Le montant reçu ne peut pas être négatif.');
        }

        Transaction::run(function () use ($actorId, $remittanceId, $receivedAmount) {
            $remittance = DB::table('cash_remittances')->where('id', $remittanceId)->lockForUpdate()->first() ?? throw new BusinessRuleViolation('Versement introuvable.');
            $siteId = (string) $remittance->site_id;
            $this->authorizer->ensure($actorId, Permissions::REMITTANCE_CONFIRM, $siteId);
            if ($remittance->status !== 'pending') {
                throw new BusinessRuleViolation("Le versement {$remittance->number} est déjà confirmé.");
            }
            if ((string) $remittance->declared_by === $actorId) {
                throw new BusinessRuleViolation('Un versement est confirmé par une autre personne que celle qui verse l’argent.');
            }
            $gap = $receivedAmount - (int) $remittance->declared_amount;
            $version = (int) $remittance->version + 1;
            $values = [
                'status' => 'confirmed', 'received_amount' => $receivedAmount, 'received_by' => $actorId,
                'received_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'gap_amount' => $gap,
            ];
            DB::table('cash_remittances')->where('id', $remittanceId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
            $this->book->trace($actorId, 'sales.remittance.confirmed', 'cash_remittances', $remittanceId, $version, $siteId, ['status' => 'pending'], $values);

            if ($gap !== 0) {
                $names = $this->accounts->names([(string) $remittance->declared_by, $actorId]);
                $money = fn (int $amount) => Money::fcfa($amount)->format();
                $handovers = DB::table('cash_handovers')->where('remittance_id', $remittanceId)->orderBy('number')->pluck('number')->implode(', ');
                $this->alerts->open($actorId, 'remittance_gap', 'high', $siteId, sprintf(
                    "Versement %s : %s de %s. %s versés par %s, %s reçus par %s.\nRemises : %s.",
                    $remittance->number, $gap < 0 ? 'manquant' : 'excédent', $money(abs($gap)),
                    $money((int) $remittance->declared_amount), $names[(string) $remittance->declared_by] ?? 'compte inconnu',
                    $money($receivedAmount), $names[$actorId] ?? 'compte inconnu', $handovers,
                ), ['type' => self::SUBJECT, 'id' => $remittanceId, 'number' => (string) $remittance->number]);
            }
        });
    }
}

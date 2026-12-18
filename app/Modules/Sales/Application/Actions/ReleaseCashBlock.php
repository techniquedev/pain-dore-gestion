<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application\Actions;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\CashBook;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Déblocage d'une caisse par le contrôleur du site, après résolution physique : rapport et montant final constaté.
 * Ce montant devient le comptage officiel de la session, sur lequel la recette est remise ; celui saisi à la
 * clôture reste dans cash_blocks. Le contrôleur ne débloque pas une caisse qu'il a tenue ou comptée.
 */
final class ReleaseCashBlock
{
    public function __construct(private readonly Authorizer $authorizer, private readonly Accounts $accounts, private readonly CashBook $book) {}

    /** @return string numéro de la session */
    public function handle(string $actorId, string $sessionId, string $cause, string $resolution, int $finalAmount): string
    {
        [$cause, $resolution] = [trim($cause), trim($resolution)];
        if ($cause === '' || $resolution === '') {
            throw new BusinessRuleViolation('Le rapport est obligatoire : ce qui s’est passé et comment c’est résolu.');
        }
        if ($finalAmount < 0) {
            throw new BusinessRuleViolation('Le montant final ne peut pas être négatif.');
        }

        return Transaction::run(function () use ($actorId, $sessionId, $cause, $resolution, $finalAmount) {
            [$session, $block] = $this->book->lockBlocked($sessionId);
            $siteId = (string) $session->site_id;
            $this->authorizer->ensure($actorId, Permissions::CASH_BLOCK_RELEASE, $siteId);
            if (in_array($actorId, [(string) $session->cashier_id, (string) $block->counted_by], true)) {
                throw new BusinessRuleViolation('Une caisse est débloquée par une autre personne que celle qui l’a tenue ou comptée.');
            }
            // Un compte désactivé ne peut plus s'expliquer : le rapport suffit, sinon la caisse du site resterait bloquée.
            if ($block->explanation_kind === null && $this->accounts->isActive((string) $block->counted_by)) {
                throw new BusinessRuleViolation('La personne qui a compté doit d’abord donner son explication.');
            }

            $at = now('UTC')->format('Y-m-d H:i:s.u');
            $version = (int) $block->version + 1;
            $report = ['report_cause' => $cause, 'report_resolution' => $resolution, 'final_amount' => $finalAmount, 'released_by' => $actorId, 'released_at' => $at];
            DB::table('cash_blocks')->where('id', $block->id)->update($report + ['version' => $version, 'updated_at' => now('UTC')]);
            $this->book->trace($actorId, 'sales.block.released', 'cash_blocks', (string) $block->id, $version, $siteId, null, $report);

            // Les coupures comptées par la vendeuse ne correspondent plus au montant officiel : elles restent sur le blocage.
            $before = ['status' => 'blocked', 'counted_amount' => (int) $session->counted_amount, 'gap_amount' => (int) $session->gap_amount];
            $values = ['status' => 'closed', 'counted_amount' => $finalAmount, 'gap_amount' => $finalAmount - (int) $session->expected_amount, 'counted_detail' => null];
            $version = (int) $session->version + 1;
            DB::table('cash_sessions')->where('id', $sessionId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
            $this->book->trace($actorId, 'sales.session.released', 'cash_sessions', $sessionId, $version, $siteId, $before, $values);

            return (string) $session->number;
        });
    }
}

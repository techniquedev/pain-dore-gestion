<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application\Actions;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\CashBook;
use App\Modules\Sales\Domain\CashCount;
use App\Modules\Sales\Domain\PaymentMethod;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\CashTolerance;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Money;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Clôture par comptage des espèces. L’écart est figé et signalé à la direction au-delà de la tolérance.
 */
final class CloseCashSession
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Accounts $accounts,
        private readonly CodeGenerator $codes,
        private readonly CashBook $book,
        private readonly CashTolerance $tolerance,
        private readonly AlertBook $alerts,
        private readonly DeclareHandover $handovers,
    ) {}

    /** Par la personne qui tient la caisse. */
    public function handle(string $actorId, CashCount $count, ?int $keptAmount = null): void
    {
        $this->codes->ensureAvailable();

        Transaction::run(function () use ($actorId, $count, $keptAmount) {
            $session = $this->book->lockMine($actorId);
            $this->authorizer->ensure($actorId, Permissions::SALE_CREATE, (string) $session->site_id);
            $this->close($actorId, $session, $count, null);
            if ($keptAmount !== null) {
                $this->handovers->handle($actorId, (string) $session->id, $keptAmount);
            }
        });
    }

    /** Caisse oubliée : par le gérant du site ou la direction, avec son propre comptage et un motif. */
    public function forSeller(string $actorId, string $sessionId, CashCount $count, string $reason): void
    {
        $this->codes->ensureAvailable();
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleViolation('Le motif de la clôture est obligatoire.');
        }

        Transaction::run(function () use ($actorId, $sessionId, $count, $reason) {
            $session = $this->book->lockOpen($sessionId, 'Cette caisse est déjà clôturée ou n’existe pas.');
            $this->authorizer->ensure($actorId, Permissions::SESSION_CLOSE, (string) $session->site_id);
            if ((string) $session->cashier_id === $actorId) {
                throw new BusinessRuleViolation('Clôturer sa propre caisse depuis l’écran Caisse.');
            }
            $this->close($actorId, $session, $count, $reason);
            if ($this->authorizer->allows($actorId, Permissions::CASH_GAP_VIEW, (string) $session->site_id)) {
                $this->handedToDirection($actorId, $session, $count);
            }
        });
    }

    private function close(string $actorId, stdClass $session, CashCount $count, ?string $reason): void
    {
        $siteId = (string) $session->site_id;
        $sales = DB::table('sales')->where('session_id', $session->id)->get(['status', 'payment_method', 'total_amount']);
        $kept = $sales->where('status', 'completed');
        $cash = (int) $kept->where('payment_method', PaymentMethod::Cash->value)->sum('total_amount');
        $expected = (int) $session->opening_amount + $cash;
        $gap = $count->total - $expected;
        $version = (int) $session->version + 1;
        $values = [
            'status' => 'closed', 'closed_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'closed_by' => $actorId, 'close_reason' => $reason,
            'cash_total' => $cash, 'mobile_total' => (int) $kept->where('payment_method', PaymentMethod::MobileMoney->value)->sum('total_amount'),
            'sales_count' => $kept->count(), 'cancelled_count' => $sales->count() - $kept->count(),
            'expected_amount' => $expected, 'counted_amount' => $count->total, 'gap_amount' => $gap,
            'counted_detail' => json_encode((object) $count->pieces, JSON_THROW_ON_ERROR),
        ];
        DB::table('cash_sessions')->where('id', $session->id)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
        $this->book->trace($actorId, 'sales.session.closed', 'cash_sessions', (string) $session->id, $version, $siteId, ['status' => 'open'], $values);

        $tolerance = $this->tolerance->maxCashGap($siteId);
        if (abs($gap) <= $tolerance) {
            return;
        }
        $money = fn (int $amount) => Money::fcfa($amount)->format();
        $cashierId = (string) $session->cashier_id;
        $names = $this->accounts->names([$cashierId, $actorId]);
        $this->alerts->open($actorId, 'cash_gap', 'high', $siteId, sprintf(
            "%s de %s (tolérance %s) : %s comptés, %s attendus (fond %s + ventes en espèces %s).\nCaisse tenue par %s%s.",
            $gap < 0 ? 'Manquant' : 'Excédent', $money(abs($gap)), $money($tolerance), $money($count->total), $money($expected),
            $money((int) $session->opening_amount), $money($cash), $names[$cashierId] ?? 'compte inconnu',
            $reason === null ? '' : ', comptée par '.($names[$actorId] ?? 'compte inconnu')." : {$reason}",
        ), ['type' => CashBook::SESSION, 'id' => (string) $session->id, 'number' => (string) $session->number]);
    }

    /** La direction a compté elle-même : elle a déjà tout l'argent, fond compris. La remise est confirmée d'office. */
    private function handedToDirection(string $actorId, stdClass $session, CashCount $count): void
    {
        $id = Id::generate();
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        $values = [
            'number' => $this->codes->handover(), 'session_id' => (string) $session->id, 'status' => 'confirmed', 'kept_amount' => 0,
            'declared_amount' => $count->total, 'declared_by' => $actorId, 'declared_at' => $now,
            'direction_amount' => $count->total, 'direction_by' => $actorId, 'direction_at' => $now, 'direction_gap' => 0,
        ];
        DB::table('cash_handovers')->insert($values + ['id' => $id, 'site_id' => (string) $session->site_id] + $this->book->common($actorId));
        $this->book->trace($actorId, 'sales.handover.confirmed', 'cash_handovers', $id, 1, (string) $session->site_id, null, $values);
    }
}

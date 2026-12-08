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
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\Money;
use Illuminate\Support\Facades\DB;

/**
 * Clôture à l'aveugle par la personne qui tient la caisse (US-28) : elle donne ses
 * espèces par coupure, sans connaître le montant attendu. L'écart et les totaux sont
 * figés ; au-delà de la tolérance, alerte à la direction. Rien n'est rendu à l'appelant.
 */
final class CloseCashSession
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Accounts $accounts,
        private readonly CodeGenerator $codes,
        private readonly CashBook $book,
        private readonly AlertBook $alerts,
    ) {}

    public function handle(string $actorId, CashCount $count): void
    {
        $this->codes->ensureAvailable();

        Transaction::run(function () use ($actorId, $count) {
            $session = $this->book->lockMine($actorId);
            $siteId = (string) $session->site_id;
            $this->authorizer->ensure($actorId, Permissions::SALE_CREATE, $siteId);

            $sales = DB::table('sales')->where('session_id', $session->id)->get(['status', 'payment_method', 'total_amount']);
            $kept = $sales->where('status', 'completed');
            $cash = (int) $kept->where('payment_method', PaymentMethod::Cash->value)->sum('total_amount');
            $expected = (int) $session->opening_amount + $cash;
            $gap = $count->total - $expected;
            $version = (int) $session->version + 1;
            $values = [
                'status' => 'closed', 'closed_at' => now('UTC')->format('Y-m-d H:i:s.u'),
                'cash_total' => $cash, 'mobile_total' => (int) $kept->where('payment_method', PaymentMethod::MobileMoney->value)->sum('total_amount'),
                'sales_count' => $kept->count(), 'cancelled_count' => $sales->count() - $kept->count(),
                'expected_amount' => $expected, 'counted_amount' => $count->total, 'gap_amount' => $gap,
                'counted_detail' => json_encode((object) $count->pieces, JSON_THROW_ON_ERROR),
            ];
            DB::table('cash_sessions')->where('id', $session->id)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
            $this->book->trace($actorId, 'sales.session.closed', 'cash_sessions', (string) $session->id, $version, $siteId, ['status' => 'open'], $values);

            if (abs($gap) > (int) config('pain_dore.sales.max_cash_gap')) {
                $money = fn (int $amount) => Money::fcfa($amount)->format();
                $this->alerts->open($actorId, 'cash_gap', 'high', $siteId, sprintf(
                    "%s de %s : %s comptés, %s attendus (fond %s + ventes en espèces %s).\nCaisse tenue par %s.",
                    $gap < 0 ? 'Manquant' : 'Excédent', $money(abs($gap)), $money($count->total), $money($expected),
                    $money((int) $session->opening_amount), $money($cash), $this->accounts->names([$actorId])[$actorId] ?? 'compte inconnu',
                ), ['type' => CashBook::SESSION, 'id' => (string) $session->id, 'number' => (string) $session->number]);
            }
        });
    }
}

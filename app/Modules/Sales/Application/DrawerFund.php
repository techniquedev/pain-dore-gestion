<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Domain\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Passage du fond d'une vendeuse à la suivante (décision du 16/12/2026) : le fond compté à l'ouverture est
 * comparé au fond laissé à la clôture précédente du même point de vente. Toute différence ouvre une alerte,
 * sans rien dire à la vendeuse. À appeler dans la transaction de l'Action.
 */
final class DrawerFund
{
    public function __construct(private readonly AlertBook $alerts, private readonly Accounts $accounts) {}

    /** Session qui vient d'ouvrir, comparée à la dernière clôture si personne n'a ouvert entre les deux. */
    public function checkOpening(string $actorId, string $sessionId, string $warehouseId): void
    {
        $previous = DB::table('cash_sessions')->where('warehouse_id', $warehouseId)->where('status', 'closed')
            ->orderByDesc('closed_at')->orderByDesc('number')->value('id');
        if ($previous !== null) {
            $this->check($actorId, (string) $previous, $sessionId);
        }
    }

    /** Remise déclarée après l'ouverture suivante : le fond laissé n'est connu que maintenant. */
    public function checkHandover(string $actorId, string $closedSessionId): void
    {
        $this->check($actorId, $closedSessionId, null);
    }

    private function check(string $actorId, string $previousId, ?string $openedId): void
    {
        $previous = DB::table('cash_sessions as c')->join('cash_handovers as h', 'h.session_id', '=', 'c.id')->where('c.id', $previousId)
            ->first(['c.number', 'c.warehouse_id', 'c.cashier_id', 'c.closed_by', 'c.closed_at', 'h.kept_amount']);
        if ($previous === null) {
            return;     // fond laissé pas encore déclaré : contrôle fait à la remise
        }
        $next = DB::table('cash_sessions')->where('warehouse_id', $previous->warehouse_id)->where('id', '<>', $previousId)
            ->where('opened_at', '>=', $previous->closed_at)->orderBy('opened_at')->orderBy('number')
            ->first(['id', 'number', 'site_id', 'cashier_id', 'opened_at', 'opening_amount']);
        if ($next === null || ($openedId !== null && (string) $next->id !== $openedId)) {
            return;
        }
        // Une clôture plus récente a précédé cette ouverture : c'est elle qui sert de référence.
        $newer = DB::table('cash_sessions')->where('warehouse_id', $previous->warehouse_id)->where('status', 'closed')->where('id', '<>', $next->id)
            ->where('closed_at', '>', $previous->closed_at)->where('closed_at', '<=', $next->opened_at)->exists();
        $gap = (int) $next->opening_amount - (int) $previous->kept_amount;
        if ($newer || $gap === 0) {
            return;
        }

        $names = $this->accounts->names(array_values(array_unique([(string) $previous->cashier_id, (string) $previous->closed_by, (string) $next->cashier_id])));
        $name = fn (mixed $id) => $names[(string) $id] ?? 'compte inconnu';
        $money = fn (int $amount) => Money::fcfa($amount)->format();
        $at = fn (string $date) => CarbonImmutable::parse($date, 'UTC')
            ->setTimezone((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'))->format('d/m/Y à H:i');
        $this->alerts->open($actorId, 'opening_gap', 'high', (string) $next->site_id, sprintf(
            "%s de %s dans le tiroir à l’ouverture.\nFond laissé : %s, caisse de %s%s, clôturée le %s (%s).\nFond trouvé : %s par %s, à l’ouverture du %s (%s).",
            $gap < 0 ? 'Manquant' : 'Excédent', $money(abs($gap)),
            $money((int) $previous->kept_amount), $name($previous->cashier_id),
            $previous->closed_by === $previous->cashier_id ? '' : ' comptée par '.$name($previous->closed_by), $at((string) $previous->closed_at), $previous->number,
            $money((int) $next->opening_amount), $name($next->cashier_id), $at((string) $next->opened_at), $next->number,
        ), ['type' => CashBook::SESSION, 'id' => (string) $next->id, 'number' => (string) $next->number]);
    }
}

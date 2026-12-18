<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Écritures communes aux Actions de la caisse, dans leur transaction.
 * Vente, annulation et clôture verrouillent d'abord la session : les montants de la
 * clôture ne peuvent pas changer pendant ou après le calcul.
 */
final class CashBook
{
    public const SALE = 'sale';

    public const SESSION = 'cash_session';

    public const BLOCKED = 'Caisse bloquée : montant non conforme à la clôture. Seul le contrôleur du site peut la débloquer.';

    public function __construct(private readonly AuditTrail $audit, private readonly Outbox $outbox) {}

    public function lockOpen(string $sessionId, string $message): stdClass
    {
        $session = DB::table('cash_sessions')->where('id', $sessionId)->lockForUpdate()->first();
        if ($session === null || $session->status !== 'open') {
            throw new BusinessRuleViolation($session?->status === 'blocked' ? self::BLOCKED : $message);
        }

        return $session;
    }

    /** Session ouverte de la personne, verrouillée. */
    public function lockMine(string $actorId): stdClass
    {
        $session = DB::table('cash_sessions')->where('cashier_id', $actorId)->where('status', 'open')->lockForUpdate()->first();

        if ($session === null) {
            $blocked = DB::table('cash_sessions')->where('cashier_id', $actorId)->where('status', 'blocked')->exists();
            throw new BusinessRuleViolation($blocked ? self::BLOCKED : 'Votre caisse n’est pas ouverte : ouvrir une session avant de continuer.');
        }

        return $session;
    }

    /** @return array{0: stdClass, 1: stdClass} session bloquée et son blocage, verrouillés dans cet ordre */
    public function lockBlocked(string $sessionId): array
    {
        $session = DB::table('cash_sessions')->where('id', $sessionId)->lockForUpdate()->first();
        $block = DB::table('cash_blocks')->where('session_id', $sessionId)->lockForUpdate()->first();
        if ($session === null || $block === null || $session->status !== 'blocked') {
            throw new BusinessRuleViolation('Cette caisse n’est pas bloquée, ou elle est déjà débloquée.');
        }

        return [$session, $block];
    }

    /** @return array<string, mixed> */
    public function common(string $actorId): array
    {
        $now = now('UTC');

        return ['version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId];
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    public function trace(string $actorId, string $event, string $table, string $id, int $version, string $siteId, ?array $before, array $after): void
    {
        $this->audit->record($actorId, $event, $table, $id, $siteId, $before, $after);
        $this->outbox->record($event, $table, $id, $version, $after, $siteId);
    }
}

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

    public function __construct(private readonly AuditTrail $audit, private readonly Outbox $outbox) {}

    public function lockOpen(string $sessionId, string $message): stdClass
    {
        $session = DB::table('cash_sessions')->where('id', $sessionId)->lockForUpdate()->first();
        if ($session === null || $session->status !== 'open') {
            throw new BusinessRuleViolation($message);
        }

        return $session;
    }

    /** Session ouverte de la personne, verrouillée. */
    public function lockMine(string $actorId): stdClass
    {
        $session = DB::table('cash_sessions')->where('cashier_id', $actorId)->where('status', 'open')->lockForUpdate()->first();

        return $session ?? throw new BusinessRuleViolation('Votre caisse n’est pas ouverte : ouvrir une session avant de continuer.');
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

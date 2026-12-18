<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\CashBook;
use App\Modules\Sales\Application\DrawerFund;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Remise des recettes (US-30) : la personne qui a compté la caisse remet les espèces, moins
 * le fond qu'elle laisse dans le tiroir. Après un blocage, le montant compté est celui constaté par le contrôleur. Une seule remise par session. Si c'est le gérant du site
 * (caisse oubliée), il a déjà l'argent : sa confirmation est faite d'office et il le versera à la direction.
 */
final class DeclareHandover
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly CodeGenerator $codes,
        private readonly CashBook $book,
        private readonly DrawerFund $drawer,
    ) {}

    /** @return string numéro du bordereau */
    public function handle(string $actorId, string $sessionId, int $keptAmount): string
    {
        $this->codes->ensureAvailable();

        return Transaction::run(function () use ($actorId, $sessionId, $keptAmount) {
            $session = DB::table('cash_sessions')->where('id', $sessionId)->lockForUpdate()->first() ?? throw new BusinessRuleViolation('Session de caisse introuvable.');
            if ($session->status !== 'closed') {
                throw new BusinessRuleViolation($session->status === 'blocked' ? CashBook::BLOCKED : 'La caisse doit être clôturée avant la remise des recettes.');
            }
            $siteId = (string) $session->site_id;
            if ((string) $session->closed_by !== $actorId || ! ($this->authorizer->allows($actorId, Permissions::SALE_CREATE, $siteId) || $this->authorizer->allows($actorId, Permissions::SESSION_CLOSE, $siteId))) {
                throw new AuthorizationException('La recette est remise par la personne qui a compté la caisse.');
            }
            if (DB::table('cash_handovers')->where('session_id', $sessionId)->exists()) {
                throw new BusinessRuleViolation('La recette de cette caisse est déjà remise.');
            }
            $counted = (int) $session->counted_amount;
            if ($keptAmount < 0 || $keptAmount > $counted) {
                throw new BusinessRuleViolation('Le fond laissé dans le tiroir est compris entre 0 et le montant compté ('.Money::fcfa($counted)->format().').');
            }
            $number = $this->codes->handover();
            $id = Id::generate();
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            $declared = $counted - $keptAmount;
            $values = [
                'number' => $number, 'session_id' => $sessionId, 'status' => 'pending', 'kept_amount' => $keptAmount, 'declared_amount' => $declared,
                'declared_by' => $actorId, 'declared_at' => $now,
            ];
            if ($this->authorizer->allows($actorId, Permissions::REMITTANCE_CONFIRM, $siteId)) {
                $values = ['status' => 'confirmed', 'direction_amount' => $declared, 'direction_by' => $actorId, 'direction_at' => $now, 'direction_gap' => 0] + $values;
            } elseif ($this->authorizer->allows($actorId, Permissions::HANDOVER_CONFIRM, $siteId)) {
                $values = ['status' => 'confirmed', 'received_amount' => $declared, 'received_by' => $actorId, 'received_at' => $now, 'gap_amount' => 0] + $values;
            }
            DB::table('cash_handovers')->insert($values + ['id' => $id, 'site_id' => $siteId] + $this->book->common($actorId));
            $this->book->trace($actorId, $values['status'] === 'pending' ? 'sales.handover.declared' : 'sales.handover.confirmed', 'cash_handovers', $id, 1, $siteId, null, $values);
            $this->drawer->checkHandover($actorId, $sessionId);

            return $number;
        });
    }
}

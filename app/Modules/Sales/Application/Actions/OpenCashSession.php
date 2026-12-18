<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\CashBook;
use App\Modules\Sales\Application\DrawerFund;
use App\Modules\Sales\Application\SalesAccess;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Ouverture de caisse avec le fond compté dans le tiroir (US-28). Un site a une seule caisse, qui vend ses trois
 * emplacements : une seule session ouverte par site, et par personne (RG-07).
 * Une caisse bloquée ne se rouvre qu'après le passage du contrôleur du site.
 * Un fond différent de celui laissé à la clôture précédente alerte le gérant et la direction (DrawerFund).
 */
final class OpenCashSession
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly SalesAccess $access,
        private readonly CodeGenerator $codes,
        private readonly CashBook $book,
        private readonly DrawerFund $drawer,
    ) {}

    /** @return array{id: string, number: string} */
    public function handle(string $actorId, string $siteId, int $openingAmount): array
    {
        $this->codes->ensureAvailable();
        if ($openingAmount < 0) {
            throw new BusinessRuleViolation('Le fond de caisse ne peut pas être négatif.');
        }
        if (! in_array($siteId, array_column($this->access->registers($actorId), 'id'), true)) {
            throw new BusinessRuleViolation('Point de vente introuvable, inactif ou hors de vos sites.');
        }
        $this->authorizer->ensure($actorId, Permissions::SALE_CREATE, $siteId);

        return Transaction::run(function () use ($actorId, $siteId, $openingAmount) {
            // Le verrou de la séquence sérialise les ouvertures : le contrôle qui suit est sûr.
            $number = $this->codes->cashSession();
            if (DB::table('cash_sessions')->where('cashier_id', $actorId)->where('status', 'open')->exists()) {
                throw new BusinessRuleViolation('Votre caisse est déjà ouverte : la clôturer avant d’en ouvrir une autre.');
            }
            if (DB::table('cash_sessions')->where('site_id', $siteId)->where('status', 'open')->exists()) {
                throw new BusinessRuleViolation('La caisse de ce site est déjà ouverte par une autre personne. Elle doit d’abord la clôturer ; si elle l’a oubliée, le gérant peut le faire.');
            }
            if (DB::table('cash_sessions')->where('site_id', $siteId)->where('status', 'blocked')->exists()) {
                throw new BusinessRuleViolation(CashBook::BLOCKED);
            }
            $id = Id::generate();
            $values = [
                'number' => $number, 'cashier_id' => $actorId, 'status' => 'open',
                'opened_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'opening_amount' => $openingAmount,
            ];
            DB::table('cash_sessions')->insert($values + ['id' => $id, 'site_id' => $siteId] + $this->book->common($actorId));
            $this->book->trace($actorId, 'sales.session.opened', 'cash_sessions', $id, 1, $siteId, null, $values);
            $this->drawer->checkOpening($actorId, $id, $siteId);

            return ['id' => $id, 'number' => $number];
        });
    }
}

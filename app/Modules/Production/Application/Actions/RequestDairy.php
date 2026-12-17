<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\DairyRequests;
use App\Modules\Production\Application\Dispatches;
use App\Modules\Production\Application\ProductionBook;
use App\Modules\Production\Domain\DairyRequestStatus;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Demande de produits laitiers : le gérant la fait pour son site, la direction la valide ou la refuse, le
 * producteur laitier la sert en livrant ses lots (DispatchBatch). Aucun stock ne bouge ici.
 */
final class RequestDairy
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly DairyRequests $requests,
        private readonly Dispatches $dispatches,
        private readonly ProductionBook $book,
        private readonly ProductLookup $products,
        private readonly CodeGenerator $codes,
        private readonly AuditTrail $audit,
        private readonly Outbox $outbox,
    ) {}

    /**
     * @param  array<string, int>  $quantities  produit => pièces
     * @return array{id: string, number: string}
     */
    public function create(string $actorId, string $siteId, array $quantities, ?string $comment = null): array
    {
        $this->codes->ensureAvailable();
        $this->authorizer->ensure($actorId, Permissions::DAIRY_REQUEST, $siteId);
        if (! in_array($siteId, array_column($this->dispatches->destinations(), 'id'), true)) {
            throw new BusinessRuleViolation('Choisir un site actif, qui a des emplacements de stock.');
        }
        if ($quantities === []) {
            throw new BusinessRuleViolation('Ajouter au moins un produit.');
        }
        $infos = $this->products->stockInfos(array_keys($quantities));
        foreach ($quantities as $productId => $quantity) {
            $info = $infos[$productId] ?? null;
            if ($info === null || ! $info->isActive || $info->productionLine !== ProductionLine::Dairy->value) {
                throw new BusinessRuleViolation(($info === null ? 'Ce produit' : $info->title()).' n’est pas un produit laitier du catalogue.');
            }
            if ($quantity <= 0) {
                throw new BusinessRuleViolation("{$info->title()} : quantité invalide.");
            }
        }
        $comment = trim((string) $comment);

        return Transaction::run(function () use ($actorId, $siteId, $quantities, $comment) {
            $id = Id::generate();
            $values = [
                'number' => $this->codes->dairyRequest(), 'status' => DairyRequestStatus::Requested->value,
                'comment' => $comment === '' ? null : mb_substr($comment, 0, 500),
            ];
            DB::table('dairy_requests')->insert(['id' => $id, 'site_id' => $siteId] + $values + $this->book->common($actorId));
            $position = 0;
            foreach ($quantities as $productId => $quantity) {
                DB::table('dairy_request_lines')->insert([
                    'id' => Id::generate(), 'request_id' => $id, 'product_id' => $productId, 'position' => $position++, 'quantity' => $quantity,
                ] + $this->book->common($actorId));
            }
            $after = $values + ['lines' => $quantities];
            $this->audit->record($actorId, 'production.dairy_request.created', 'dairy_requests', $id, $siteId, null, $after);
            $this->outbox->record('production.dairy_request.created', 'dairy_requests', $id, 1, $after, $siteId);

            return ['id' => $id, 'number' => $values['number']];
        });
    }

    /** Le gérant retire sa demande, avant la décision de la direction. */
    public function cancel(string $actorId, string $requestId, string $reason): void
    {
        $reason = self::reason($reason);
        Transaction::run(function () use ($actorId, $requestId, $reason) {
            $siteId = DB::table('dairy_requests')->where('id', $requestId)->value('site_id') ?? throw new BusinessRuleViolation('Demande de produits laitiers inconnue.');
            $this->authorizer->ensure($actorId, Permissions::DAIRY_REQUEST, (string) $siteId);
            $this->requests->advance($actorId, $this->requests->lock($requestId, DairyRequestStatus::Requested), DairyRequestStatus::Cancelled, ['reason' => $reason]);
        });
    }

    public function approve(string $actorId, string $requestId): void
    {
        $this->decide($actorId, $requestId, DairyRequestStatus::Approved, []);
    }

    /** Refus de la direction, avec un motif que le gérant lit. */
    public function refuse(string $actorId, string $requestId, string $reason): void
    {
        $this->decide($actorId, $requestId, DairyRequestStatus::Refused, ['reason' => self::reason($reason)]);
    }

    /** Le producteur laitier ne livrera pas le reste : sans rendement fixe, une demande peut rester incomplète. */
    public function close(string $actorId, string $requestId, string $reason): void
    {
        if (! $this->requests->produces($actorId)) {
            throw new AuthorizationException('Permission refusée : '.Permissions::DAIRY_OPERATE);
        }
        $reason = self::reason($reason);
        Transaction::run(function () use ($actorId, $requestId, $reason) {
            $this->requests->advance($actorId, $this->requests->lock($requestId, DairyRequestStatus::Approved), DairyRequestStatus::Done, ['reason' => $reason]);
        });
    }

    /** @param array<string, string> $values */
    private function decide(string $actorId, string $requestId, DairyRequestStatus $to, array $values): void
    {
        if (! $this->requests->decides($actorId)) {
            throw new AuthorizationException('Permission refusée : '.Permissions::DAIRY_REQUEST_DECIDE);
        }
        Transaction::run(function () use ($actorId, $requestId, $to, $values) {
            $request = $this->requests->lock($requestId, DairyRequestStatus::Requested);
            if ((string) $request->created_by === $actorId) {
                throw new BusinessRuleViolation('On ne décide pas de sa propre demande.');
            }
            $this->requests->advance($actorId, $request, $to, $values + ['decided_by' => $actorId, 'decided_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
        });
    }

    private static function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new BusinessRuleViolation('Le motif est obligatoire (500 caractères au plus).');
        }

        return $reason;
    }
}

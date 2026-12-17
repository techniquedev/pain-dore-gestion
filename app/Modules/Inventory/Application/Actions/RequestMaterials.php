<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\MaterialRequests;
use App\Modules\Inventory\Application\StockUnits;
use App\Modules\Inventory\Application\WorkshopIssues;
use App\Modules\Inventory\Domain\RequestStatus;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Le responsable de production, ou la direction en son absence, demande des matières pour l'atelier d'un site de production, pour un ou
 * plusieurs jours. Aucun stock ne bouge : le magasinier général y répond par un bon de sortie.
 */
final class RequestMaterials
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly ProductLookup $products,
        private readonly CodeGenerator $codes,
        private readonly WorkshopIssues $issues,
        private readonly MaterialRequests $requests,
    ) {}

    /**
     * @param  list<DeliveryLine>  $lines
     * @return array{id: string, number: string}
     */
    public function handle(string $actorId, string $workshopId, string $neededOn, int $days, array $lines, ?string $comment = null): array
    {
        $this->codes->ensureAvailable();
        $this->ensureRequester($actorId);
        $workshop = $this->issues->warehouse($workshopId);
        if (WarehouseType::from((string) $workshop->type)->line() === null) {
            throw new BusinessRuleViolation('Choisir l’atelier d’un site de production.');
        }
        $today = CarbonImmutable::now((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'))->format('Y-m-d');
        if ($neededOn < $today) {
            throw new BusinessRuleViolation('La date du besoin est déjà passée.');
        }
        if ($days < 1 || $days > 31) {
            throw new BusinessRuleViolation('Une demande couvre de 1 à 31 jours.');
        }
        if ($lines === []) {
            throw new BusinessRuleViolation('Ajouter au moins une matière.');
        }
        $quantities = [];
        foreach ($lines as $line) {
            $info = $this->products->stockInfo($line->productId);
            if ($info === null || ! $info->isActive || $info->type !== 'raw') {
                throw new BusinessRuleViolation('Matière première introuvable ou inactive.');
            }
            if (isset($quantities[$info->id])) {
                throw new BusinessRuleViolation("{$info->name} est en double.");
            }
            $quantity = StockUnits::toStock($line->quantity, $line->unit, $info);
            if (! $quantity->isPositive()) {
                throw new BusinessRuleViolation("Quantité invalide pour {$info->name}.");
            }
            $quantities[$info->id] = $quantity->toDecimal();
        }
        $comment = trim((string) $comment);

        return Transaction::run(function () use ($actorId, $workshop, $neededOn, $days, $quantities, $comment) {
            $id = Id::generate();
            $siteId = (string) $workshop->site_id;
            $common = ['version' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'), 'created_by' => $actorId];
            $values = [
                'number' => $this->codes->materialRequest(), 'workshop_id' => (string) $workshop->id, 'status' => RequestStatus::Requested->value,
                'needed_on' => $neededOn, 'days' => $days, 'comment' => $comment === '' ? null : mb_substr($comment, 0, 500),
            ];
            DB::table('material_requests')->insert(['id' => $id, 'site_id' => $siteId] + $values + $common);
            $position = 0;
            foreach ($quantities as $productId => $quantity) {
                DB::table('material_request_lines')->insert([
                    'id' => Id::generate(), 'request_id' => $id, 'product_id' => $productId, 'position' => $position++, 'quantity' => $quantity,
                ] + $common);
            }
            $after = $values + ['lines' => $quantities];
            $this->audit->record($actorId, 'inventory.request.created', 'material_requests', $id, $siteId, null, $after);
            $this->outbox->record('inventory.request.created', 'material_requests', $id, 1, $after, $siteId);

            return ['id' => $id, 'number' => $values['number']];
        });
    }

    /** Avant l'envoi du bon seulement, avec un motif. */
    public function cancel(string $actorId, string $requestId, string $reason): void
    {
        $this->ensureRequester($actorId);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new BusinessRuleViolation('Le motif de l’annulation est obligatoire (500 caractères au plus).');
        }
        Transaction::run(function () use ($actorId, $requestId, $reason) {
            $this->requests->lock($requestId, RequestStatus::Requested);
            $this->requests->advance($actorId, $requestId, RequestStatus::Cancelled, ['cancel_reason' => $reason]);
        });
    }

    /** Le droit vaut pour tous les sites, quel que soit celui du compte. */
    private function ensureRequester(string $actorId): void
    {
        if (! $this->authorizer->holdsAnywhere($actorId, Permissions::MATERIAL_REQUEST)) {
            throw new AuthorizationException('Permission refusée : '.Permissions::MATERIAL_REQUEST);
        }
    }
}

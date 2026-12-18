<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\MaterialRequests;
use App\Modules\Inventory\Application\StockLots;
use App\Modules\Inventory\Application\StockUnits;
use App\Modules\Inventory\Application\WorkshopIssues;
use App\Modules\Inventory\Domain\IssueStatus;
use App\Modules\Inventory\Domain\RequestStatus;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use Illuminate\Support\Facades\DB;

/**
 * US-20, première validation. Le stock ne bouge qu'à la confirmation de l'atelier. Un seul circuit (décision du
 * 18/12/2026) : sur demande du responsable de production ou de la direction, le magasinier général prépare le bon au
 * magasin général, pour l'atelier de n'importe quel site de production.
 * Exception : la direction sort des matières sans demande, avec un motif, du magasin général vers tout atelier ou d'un
 * emplacement vers un atelier du même site.
 * Un bon peut couvrir plusieurs jours : le stock reste dans l'atelier.
 * Sans choix, le lot proposé est celui dont la date limite est la plus proche (US-23).
 */
final class IssueMaterials
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly ProductLookup $products,
        private readonly CodeGenerator $codes,
        private readonly WorkshopIssues $issues,
        private readonly StockLots $lots,
        private readonly MaterialRequests $requests,
    ) {}

    /**
     * @param  list<DeliveryLine>  $lines
     * @return array{id: string, number: string}
     */
    public function handle(string $actorId, string $fromWarehouseId, string $workshopId, array $lines, int $days = 1, ?string $requestId = null, ?string $reason = null): array
    {
        $this->codes->ensureAvailable();
        $from = $this->issues->warehouse($fromWarehouseId);
        $workshop = $this->issues->warehouse($workshopId);
        $siteId = (string) $from->site_id;
        $this->authorizer->ensure($actorId, Permissions::ISSUE_CREATE, $siteId);
        if (! in_array((string) $from->type, WarehouseType::stores(), true)) {
            throw new BusinessRuleViolation('Les matières partent du magasin général ou d’un emplacement du site.');
        }
        $central = (string) $from->type === WarehouseType::CentralStore->value;
        $reason = $requestId === null ? trim((string) $reason) : null;
        if ($requestId === null) {
            $this->authorizer->ensure($actorId, Permissions::ISSUE_DIRECT, (string) $workshop->site_id);
            if ($reason === '' || mb_strlen((string) $reason) > 500) {
                throw new BusinessRuleViolation('Le motif d’une sortie sans demande est obligatoire (500 caractères au plus).');
            }
        }
        if ($requestId !== null && (! $central || ! $this->requests->prepares($actorId))) {
            throw new BusinessRuleViolation('Une demande de matières est préparée au magasin général, par le magasinier général.');
        }
        if (WarehouseType::from((string) $workshop->type)->line() === null) {
            throw new BusinessRuleViolation('Choisir un atelier.');
        }
        if (! $central && (string) $workshop->site_id !== $siteId) {
            throw new BusinessRuleViolation('Un emplacement ne sert que les ateliers de son site. Pour un autre site, partir du magasin général.');
        }
        if ($days < 1 || $days > 31) {
            throw new BusinessRuleViolation('Un bon couvre de 1 à 31 jours.');
        }
        if ($lines === []) {
            throw new BusinessRuleViolation('Ajouter au moins une matière.');
        }

        $quantities = [];
        $lots = [];
        $available = $this->lots->available([$fromWarehouseId])[$fromWarehouseId] ?? [];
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
            $level = DB::table('stock_levels')->where('warehouse_id', $fromWarehouseId)->where('product_id', $info->id)->value('quantity');
            $inStock = Quantity::of((string) ($level ?? '0'), 'stock');
            if ($inStock->subtract($quantity)->isNegative()) {
                throw new BusinessRuleViolation(sprintf('Stock insuffisant pour %s : disponible %s, demandé %s.',
                    $info->name, StockUnits::display($inStock, $info), StockUnits::display($quantity, $info)));
            }
            $quantities[$info->id] = $quantity->toDecimal();
            $this->lots->ensureNotExpired($fromWarehouseId, $info, $inStock, $quantity, $this->lots->chosen($line->lotId, $fromWarehouseId, $info->id));
            $fresh = array_values(array_filter($available[$info->id] ?? [], fn (array $lot) => ! $lot['expired']));
            $lots[$info->id] = $line->lotId ?? $fresh[0]['id'] ?? null;
        }

        return Transaction::run(function () use ($actorId, $siteId, $fromWarehouseId, $workshopId, $quantities, $lots, $days, $requestId, $reason) {
            if ($requestId !== null) {
                $request = $this->requests->lock($requestId, RequestStatus::Requested);
                $asked = DB::table('material_request_lines')->where('request_id', $requestId)->pluck('product_id')->all();
                if ((string) $request->workshop_id !== $workshopId || array_diff(array_keys($quantities), $asked) !== []) {
                    throw new BusinessRuleViolation("Le bon doit reprendre l’atelier et les matières de la demande {$request->number}.");
                }
            }
            $id = Id::generate();
            $number = $this->codes->issue();
            $common = ['version' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'), 'created_by' => $actorId];
            $values = [
                'number' => $number, 'from_warehouse_id' => $fromWarehouseId, 'workshop_id' => $workshopId, 'status' => IssueStatus::Issued->value,
                'days' => $days, 'request_id' => $requestId, 'direct_reason' => $reason,
            ];
            DB::table('workshop_issues')->insert(['id' => $id, 'site_id' => $siteId] + $values + $common);
            $position = 0;
            foreach ($quantities as $productId => $quantity) {
                DB::table('workshop_issue_lines')->insert([
                    'id' => Id::generate(), 'issue_id' => $id, 'product_id' => $productId, 'position' => $position++, 'quantity' => $quantity, 'lot_id' => $lots[$productId],
                ] + $common);
            }
            $after = $values + ['lines' => $quantities, 'lots' => array_filter($lots)];
            $this->audit->record($actorId, 'inventory.issue.created', 'workshop_issues', $id, $siteId, null, $after);
            $this->outbox->record('inventory.issue.created', 'workshop_issues', $id, 1, $after, $siteId);
            if ($requestId !== null) {
                $this->requests->advance($actorId, $requestId, RequestStatus::Prepared);
            }

            return ['id' => $id, 'number' => $number];
        });
    }
}

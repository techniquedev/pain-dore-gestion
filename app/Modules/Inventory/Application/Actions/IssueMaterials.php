<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\StockLots;
use App\Modules\Inventory\Application\StockUnits;
use App\Modules\Inventory\Application\WorkshopIssues;
use App\Modules\Inventory\Domain\IssueStatus;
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
 * US-20, première validation : le magasinier général (site principal) ou le gérant émet un
 * bon de sortie vers un atelier de son site, depuis le magasin général ou un des trois emplacements. Le stock ne bouge qu'à la confirmation de l'atelier.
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
    ) {}

    /**
     * @param  list<DeliveryLine>  $lines
     * @return array{id: string, number: string}
     */
    public function handle(string $actorId, string $fromWarehouseId, string $workshopId, array $lines): array
    {
        $this->codes->ensureAvailable();
        $from = $this->issues->warehouse($fromWarehouseId);
        $workshop = $this->issues->warehouse($workshopId);
        $siteId = (string) $from->site_id;
        $this->authorizer->ensure($actorId, Permissions::ISSUE_CREATE, $siteId);
        if (! in_array((string) $from->type, WarehouseType::stores(), true)) {
            throw new BusinessRuleViolation('Les matières partent du magasin général ou d’un emplacement du site.');
        }
        if (WarehouseType::from((string) $workshop->type)->line() === null || (string) $workshop->site_id !== $siteId) {
            throw new BusinessRuleViolation('Choisir un atelier du même site.');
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

        return Transaction::run(function () use ($actorId, $siteId, $fromWarehouseId, $workshopId, $quantities, $lots) {
            $id = Id::generate();
            $number = $this->codes->issue();
            $common = ['version' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'), 'created_by' => $actorId];
            $values = [
                'number' => $number, 'from_warehouse_id' => $fromWarehouseId, 'workshop_id' => $workshopId, 'status' => IssueStatus::Issued->value,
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

            return ['id' => $id, 'number' => $number];
        });
    }
}

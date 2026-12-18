<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\IssueStatus;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Bons de sortie vers les ateliers : lectures des deux côtés (magasin, atelier). Aucun montant. */
final class WorkshopIssues
{
    /** reference_type des mouvements ; « transfer » est réservé aux bons de livraison. */
    public const REFERENCE = 'workshop_issue';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Sites $sites,
        private readonly Accounts $accounts,
        private readonly ProductLookup $products,
        private readonly StockLots $lots,
    ) {}

    public function warehouse(string $id): stdClass
    {
        return DB::table('warehouses')->where('id', $id)->where('is_active', true)->whereNull('deleted_at')->first()
            ?? throw new BusinessRuleViolation('Emplacement introuvable ou inactif.');
    }

    /** @return list<array<string, mixed>> bons des sites où l'utilisateur émet des sorties */
    public function forStore(string $userId): array
    {
        return $this->rows($userId, 'site_id', $this->storeSites($userId), false);
    }

    /** @return list<array<string, mixed>> bons des ateliers dont l'utilisateur est responsable */
    public function forWorkshop(string $userId): array
    {
        return $this->rows($userId, 'workshop_id', $this->operated($userId), true);
    }

    /** Bons émis qui attendent l'utilisateur. */
    public function pending(string $userId): int
    {
        $workshops = $this->operated($userId);

        return $workshops === [] ? 0 : DB::table('workshop_issues')->whereIn('workshop_id', $workshops)
            ->where('status', IssueStatus::Issued->value)->where('created_by', '<>', $userId)->count();
    }

    /** @return array<string, mixed> magasin général, matières et stock disponible ; emplacements et ateliers seulement pour qui fait une sortie directe */
    public function form(string $userId): array
    {
        $direct = $this->storeSites($userId, Permissions::ISSUE_DIRECT);
        $warehouses = DB::table('warehouses')->whereIn('site_id', $this->storeSites($userId))->where('is_active', true)->whereNull('deleted_at')
            ->orderBy('code')->get(['id', 'site_id', 'code', 'name', 'type']);
        $map = fn (stdClass $w) => ['id' => (string) $w->id, 'code' => (string) $w->code, 'name' => (string) $w->name, 'site_id' => (string) $w->site_id, 'type' => (string) $w->type];
        $stores = array_values($warehouses->whereIn('type', WarehouseType::stores())
            ->filter(fn (stdClass $w) => $w->type === WarehouseType::CentralStore->value || in_array((string) $w->site_id, $direct, true))->map($map)->all());
        $levels = [];
        foreach (DB::table('stock_levels')->whereIn('warehouse_id', array_column($stores, 'id'))->where('quantity', '>', 0)->get() as $l) {
            $levels[(string) $l->warehouse_id][(string) $l->product_id] = Decimal::trim((string) $l->quantity);
        }

        return [
            'direct' => $direct !== [],
            'stores' => $stores,
            'workshops' => array_values($warehouses->filter(fn (stdClass $w) => WarehouseType::from((string) $w->type)->line() !== null && in_array((string) $w->site_id, $direct, true))->map($map)->all()),
            'products' => array_map(fn (ProductStockInfo $p) => [
                'id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'type' => $p->type,
                'stock_unit_short' => $p->stockUnitShort, 'stock_unit_plural' => $p->stockUnitPlural,
                'purchase_unit_label' => $p->purchaseUnitLabel, 'purchase_factor' => $p->purchaseFactor,
            ], $this->products->rawMaterials()),
            'levels' => $levels,
            'lots' => $this->lots->available(array_column($stores, 'id')),
        ];
    }

    /** @return list<string> */
    private function storeSites(string $userId, string $permission = Permissions::ISSUE_CREATE): array
    {
        $sites = array_filter($this->sites->all(), fn (array $s) => $s['is_active'] && $this->authorizer->allows($userId, $permission, $s['id']));

        return array_values(array_column($sites, 'id'));
    }

    /** @return list<string> ateliers dont l'utilisateur est responsable */
    private function operated(string $userId): array
    {
        $result = [];
        foreach (DB::table('warehouses')->where('type', 'like', 'workshop%')->whereNull('deleted_at')->get(['id', 'site_id', 'type']) as $w) {
            $permission = WarehouseType::from((string) $w->type)->operator();
            if ($permission !== null && $this->authorizer->allows($userId, $permission, (string) $w->site_id)) {
                $result[] = (string) $w->id;
            }
        }

        return $result;
    }

    /**
     * Bons émis d'abord, puis les plus récents.
     *
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    private function rows(string $userId, string $column, array $ids, bool $decides): array
    {
        $rows = DB::table('workshop_issues as i')->join('warehouses as f', 'f.id', '=', 'i.from_warehouse_id')->join('warehouses as w', 'w.id', '=', 'i.workshop_id')
            ->whereIn("i.{$column}", $ids)
            ->orderByRaw("CASE WHEN i.status = 'issued' THEN 0 ELSE 1 END")->orderByDesc('i.created_at')->orderByDesc('i.number')->limit(200)
            ->leftJoin('material_requests as r', 'r.id', '=', 'i.request_id')
            ->get(['i.*', 'f.name as from_name', 'f.site_id as from_site', 'w.name as workshop_name', 'w.site_id as workshop_site', 'w.code as workshop_code', 'w.type as workshop_type', 'r.number as request_number']);
        $lines = DB::table('workshop_issue_lines as l')->leftJoin('stock_lots as s', 's.id', '=', 'l.lot_id')
            ->whereIn('l.issue_id', $rows->pluck('id')->all())->orderBy('l.position')->get(['l.*', 's.lot_number', 's.expires_on']);
        $infos = $this->products->stockInfos(array_values($lines->map(fn (stdClass $l) => (string) $l->product_id)->unique()->all()));
        $names = $this->accounts->names(array_values($rows->pluck('created_by')->merge($rows->pluck('decided_by'))->filter()->map(fn ($id) => (string) $id)->unique()->all()));
        $sites = array_column($this->sites->all(), null, 'id');
        $iso = fn (string $at) => CarbonImmutable::parse($at, 'UTC')->toIso8601ZuluString();

        return array_values($rows->map(fn (stdClass $i) => [
            'id' => (string) $i->id,
            'number' => (string) $i->number,
            'status' => (string) $i->status,
            'status_label' => IssueStatus::from((string) $i->status)->label(),
            'from' => $i->from_name.(isset($sites[(string) $i->from_site]) ? " ({$sites[(string) $i->from_site]['code']})" : ''),
            'workshop' => (string) $i->workshop_name,
            'workshop_code' => (string) $i->workshop_code,
            'site' => isset($sites[(string) $i->workshop_site]) ? "{$sites[(string) $i->workshop_site]['code']} · {$sites[(string) $i->workshop_site]['name']}" : '',
            'created_at' => $iso((string) $i->created_at),
            'created_by' => $names[(string) $i->created_by] ?? null,
            'decided_at' => $i->decided_at === null ? null : $iso((string) $i->decided_at),
            'decided_by' => $names[(string) $i->decided_by] ?? null,
            'refusal_reason' => $i->refusal_reason,
            'days' => (int) $i->days,
            'request_number' => $i->request_number,
            'direct_reason' => $i->direct_reason,
            'bakery' => $i->workshop_type === WarehouseType::WorkshopBakery->value,
            'can_decide' => $decides && $i->status === IssueStatus::Issued->value && (string) $i->created_by !== $userId,
            'lines' => array_values($lines->where('issue_id', $i->id)->map(function (stdClass $l) use ($infos) {
                $info = $infos[(string) $l->product_id] ?? null;
                $quantity = Decimal::trim((string) $l->quantity);

                return [
                    'name' => $info->name ?? 'Matière inconnue',
                    'quantity' => $quantity,
                    'lot_number' => $l->lot_number,
                    'expires_on' => $l->expires_on,
                    'unit_short' => $info->stockUnitShort ?? '',
                    'unit_plural' => $info->stockUnitPlural ?? '',
                    'quantity_purchase' => $info?->purchaseFactor === null ? null : Decimal::trim(Decimal::round(Decimal::div($quantity, $info->purchaseFactor), 2)),
                    'purchase_unit_short' => $info?->purchaseUnitShort,
                    'purchase_unit_plural' => $info?->purchaseUnitPlural,
                ];
            })->all()),
        ])->all());
    }
}

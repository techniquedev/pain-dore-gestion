<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\StockLocation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Lectures de la mise en rayon et des déplacements entre emplacements : formulaires et dernières opérations. Aucun montant. */
final class Shelving
{
    /** reference_type des mouvements ; « transfer » est réservé aux bons de livraison. */
    public const REFERENCE = 'shelving';

    public const LABEL = 'Mise en rayon';

    /** Suivi du motif, dans le journal des mouvements. */
    public const MOVE_LABEL = 'Changement d’emplacement';

    private const RECENT = 50;

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Sites $sites,
        private readonly Accounts $accounts,
        private readonly ProductLookup $products,
        private readonly StockLots $lots,
    ) {}

    /**
     * Magasin général, seul départ d'une mise en rayon ; null s'il n'y en a pas d'actif.
     *
     * @return array{id: string, site_id: string, code: string, name: string}|null
     */
    public function centralStore(): ?array
    {
        $siteId = $this->sites->mainId();
        $store = $siteId === null ? null : DB::table('warehouses')->where('site_id', $siteId)->where('type', WarehouseType::CentralStore->value)
            ->where('is_active', true)->whereNull('deleted_at')->first(['id', 'code', 'name']);

        return $store === null ? null : ['id' => (string) $store->id, 'site_id' => (string) $siteId, 'code' => (string) $store->code, 'name' => (string) $store->name];
    }

    /** Sans magasin général sur ses sites, l'écran ne sert qu'à la direction, pour déplacer. */
    public function canOpen(string $userId): bool
    {
        return $this->siteIds($userId) !== [];
    }

    /** @return array<string, mixed> magasin général (null sans droit), emplacements d'où déplacer (direction), produits et stock disponible */
    public function form(string $userId): array
    {
        $store = $this->centralStore();
        if ($store !== null && ! $this->authorizer->allows($userId, Permissions::SHELF_STOCK, $store['site_id'])) {
            $store = null;
        }
        $locations = array_values(DB::table('warehouses')->whereIn('site_id', $this->movableSiteIds($userId))->where('is_active', true)->whereNull('deleted_at')
            ->whereIn('type', StockLocation::values())->orderBy('code')->get(['id', 'site_id', 'code', 'name', 'type'])->map(fn (stdClass $w) => [
                'id' => (string) $w->id, 'code' => (string) $w->code, 'name' => (string) $w->name, 'site_id' => (string) $w->site_id, 'type' => (string) $w->type,
            ])->all());
        $from = [...($store === null ? [] : [$store['id']]), ...array_column($locations, 'id')];
        $levels = [];
        foreach (DB::table('stock_levels')->whereIn('warehouse_id', $from)->where('quantity', '>', 0)->get(['warehouse_id', 'product_id', 'quantity']) as $l) {
            $levels[(string) $l->warehouse_id][(string) $l->product_id] = Decimal::trim((string) $l->quantity);
        }

        return [
            'store' => $store,
            'locations' => $locations,
            'products' => array_map(fn (ProductStockInfo $p) => [
                'id' => $p->id, 'sku' => $p->sku, 'name' => $p->title(), 'type' => $p->type,
                'stock_unit_short' => $p->stockUnitShort, 'stock_unit_plural' => $p->stockUnitPlural,
                'purchase_unit_label' => null, 'purchase_factor' => null, 'locations' => $p->locations, 'main_location' => $p->mainLocation,
            ], [...$this->products->finishedProducts(), ...$this->products->rawMaterials()]),
            'levels' => $levels,
            'lots' => $this->lots->available($from),
        ];
    }

    /** @return list<array<string, mixed>> articles mis en rayon ou déplacés, du plus récent au plus ancien */
    public function recent(string $userId): array
    {
        $rows = DB::table('stock_movements as m')->join('warehouses as w', 'w.id', '=', 'm.warehouse_id')
            ->whereIn('m.site_id', $this->siteIds($userId))->where('m.reference_type', self::REFERENCE)->where('m.type', MovementType::TransferIn->value)
            ->orderByDesc('m.occurred_at')->orderByDesc('m.id')->limit(self::RECENT)->get(['m.*', 'w.code as warehouse_code', 'w.name as warehouse_name']);
        $infos = $this->products->stockInfos(array_values($rows->map(fn (stdClass $m) => (string) $m->product_id)->unique()->all()));
        $names = $this->accounts->names(array_values($rows->map(fn (stdClass $m) => (string) $m->created_by)->unique()->all()));

        return array_values($rows->map(fn (stdClass $m) => [
            'id' => (string) $m->id,
            'at' => CarbonImmutable::parse((string) $m->occurred_at, 'UTC')->toIso8601ZuluString(),
            'to' => "{$m->warehouse_code} · {$m->warehouse_name}",
            'product' => isset($infos[(string) $m->product_id]) ? $infos[(string) $m->product_id]->title() : 'Produit inconnu',
            'quantity' => Decimal::trim((string) $m->quantity),
            'lots' => $m->lots === null ? [] : array_column(json_decode((string) $m->lots, true, 512, JSON_THROW_ON_ERROR), 'lot_number'),
            'reason' => (string) $m->reason,
            'author' => $names[(string) $m->created_by] ?? null,
        ])->all());
    }

    /** @return list<string> site principal pour qui met en rayon, tous les sites pour qui déplace */
    private function siteIds(string $userId): array
    {
        $store = $this->centralStore();
        $main = $store !== null && $this->authorizer->allows($userId, Permissions::SHELF_STOCK, $store['site_id']) ? [$store['site_id']] : [];

        return array_values(array_unique([...$main, ...$this->movableSiteIds($userId)]));
    }

    /** @return list<string> */
    private function movableSiteIds(string $userId): array
    {
        return array_values(array_column(array_filter($this->sites->all(),
            fn (array $s) => $s['is_active'] && $this->authorizer->allows($userId, Permissions::SHELF_MOVE, $s['id'])), 'id'));
    }
}

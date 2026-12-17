<?php

declare(strict_types=1);

use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retours cliente du 15/12 (décisions du 17/12/2026) : trois emplacements sur chaque site, un seul
 * magasin général sur le site principal, un atelier par production du site.
 *
 * Reprise d'une base existante :
 * - le premier stock de vente d'un site devient « Boulangerie-Pâtisserie » (son id reste : caisses, journal) ;
 * - les autres anciens emplacements sont vidés par des mouvements au journal, vers le magasin général
 *   (site principal) ou l'emplacement principal du produit (autres sites), puis fermés ;
 * - un atelier qui a servi, ou qui a du stock, coche la production du site ; les autres sont fermés ;
 * - l'emplacement d'arrivée passe du bon de livraison à chacune de ses lignes.
 */
return new class extends Migration
{
    private const OLD = "'central_store', 'raw_materials', 'cold_room', 'workshop_bakery', 'workshop_pastry', 'workshop_dairy', 'finished_goods', 'sales_stock'";

    private const NEW = "'central_store', 'bakery_pastry', 'grocery', 'dairy', 'workshop_bakery', 'workshop_pastry', 'workshop_dairy', 'retired'";

    private const LOCATIONS = ['bakery_pastry' => 'Boulangerie-Pâtisserie', 'grocery' => 'Alimentation générale', 'dairy' => 'Produits laitiers'];

    private const WORKSHOPS = ['workshop_bakery' => 'Atelier boulangerie', 'workshop_pastry' => 'Atelier pâtisserie', 'workshop_dairy' => 'Atelier produits laitiers'];

    private const REASON = 'Réorganisation des emplacements du 17/12/2026';

    public function up(): void
    {
        DB::statement('ALTER TABLE warehouses DROP CONSTRAINT chk_warehouses_type');
        Schema::table('stock_transfer_lines', function (Blueprint $table) {
            $table->uuid('to_warehouse_id')->nullable();
            $table->foreign('to_warehouse_id')->references('id')->on('warehouses');
        });
        DB::statement('UPDATE stock_transfer_lines l SET to_warehouse_id = t.to_warehouse_id FROM stock_transfers t WHERE t.id = l.transfer_id');

        $main = $this->mainSite();
        foreach (DB::table('sites')->whereNull('deleted_at')->orderBy('code')->get(['id', 'code', 'type']) as $site) {
            $this->arrange((string) $site->id, (string) $site->code, (string) $site->type, (string) $site->id === $main);
        }
        $this->missingArrivals();

        Schema::table('stock_transfer_lines', fn (Blueprint $table) => $table->uuid('to_warehouse_id')->nullable(false)->change());
        Schema::table('stock_transfers', fn (Blueprint $table) => $table->dropColumn('to_warehouse_id'));
        DB::statement('ALTER TABLE warehouses ADD CONSTRAINT chk_warehouses_type CHECK (type IN ('.self::NEW.'))');
        DB::statement("CREATE UNIQUE INDEX uq_warehouses_site_type ON warehouses (site_id, type) WHERE type <> 'retired' AND deleted_at IS NULL");
        DB::statement("CREATE UNIQUE INDEX uq_warehouses_central_store ON warehouses (type) WHERE type = 'central_store' AND deleted_at IS NULL");
    }

    /** Le schéma revient en arrière ; les mouvements de la réorganisation restent au journal. */
    public function down(): void
    {
        DB::statement('DROP INDEX uq_warehouses_central_store');
        DB::statement('DROP INDEX uq_warehouses_site_type');
        DB::statement('ALTER TABLE warehouses DROP CONSTRAINT chk_warehouses_type');
        DB::statement("UPDATE warehouses SET type = CASE type WHEN 'bakery_pastry' THEN 'sales_stock' WHEN 'grocery' THEN 'raw_materials'
            WHEN 'dairy' THEN 'cold_room' WHEN 'retired' THEN 'raw_materials' ELSE type END");
        DB::statement('ALTER TABLE warehouses ADD CONSTRAINT chk_warehouses_type CHECK (type IN ('.self::OLD.'))');
        Schema::table('stock_transfers', fn (Blueprint $table) => $table->uuid('to_warehouse_id')->nullable());
        DB::statement('UPDATE stock_transfers t SET to_warehouse_id = (
            SELECT l.to_warehouse_id FROM stock_transfer_lines l WHERE l.transfer_id = t.id ORDER BY l.position LIMIT 1)');
        Schema::table('stock_transfer_lines', function (Blueprint $table) {
            $table->dropForeign(['to_warehouse_id']);
            $table->dropColumn('to_warehouse_id');
        });
    }

    /** Un seul site principal : le premier de ce type, sinon celui qui a déjà un magasin central. Les autres deviennent des boutiques. */
    private function mainSite(): ?string
    {
        $main = DB::table('sites')->where('type', 'production')->whereNull('deleted_at')->orderByDesc('is_active')->orderBy('code')->value('id')
            ?? DB::table('warehouses as w')->join('sites as s', 's.id', '=', 'w.site_id')->where('w.type', 'central_store')
                ->where('s.type', 'shop')->whereNull('w.deleted_at')->whereNull('s.deleted_at')->orderBy('w.code')->value('s.id');
        if ($main === null) {
            return null;
        }
        DB::table('sites')->where('type', 'production')->where('id', '<>', $main)->update(['type' => 'shop']);
        DB::table('sites')->where('id', $main)->update(['type' => 'production']);

        return (string) $main;
    }

    private function arrange(string $siteId, string $siteCode, string $siteType, bool $main): void
    {
        /** @var Collection<string, Collection<int, stdClass>> $old */
        $old = DB::table('warehouses')->where('site_id', $siteId)->whereNull('deleted_at')->orderByDesc('is_active')->orderBy('code')->get()->groupBy('type');
        if ($siteType === 'headquarters' && $old->isEmpty()) {
            return;   // bureau : ni stock ni production
        }
        $kept = [];
        $targets = [];

        if ($main) {
            $targets['central_store'] = $this->place($siteId, $siteCode, 'central_store', 'Magasin général', $old->get('central_store')?->first(), $kept);
        }
        foreach (self::LOCATIONS as $type => $name) {
            $targets[$type] = $this->place($siteId, $siteCode, $type, $name, $type === 'bakery_pastry' ? $old->get('sales_stock')?->first() : null, $kept);
        }
        foreach (self::WORKSHOPS as $type => $name) {
            $workshop = $old->get($type)?->first(fn (stdClass $w) => $this->used((string) $w->id));
            if ($workshop !== null) {
                $this->place($siteId, $siteCode, $type, $name, $workshop, $kept);
                DB::table('sites')->where('id', $siteId)->update([str_replace('workshop_', 'produces_', $type) => true]);
            }
        }

        foreach ($old->flatten(1)->reject(fn (stdClass $w) => in_array((string) $w->id, $kept, true)) as $w) {
            $this->retire((string) $w->id, $siteId, $targets);
        }
    }

    /**
     * Reprend l'emplacement existant sous son nouveau nom, ou en crée un.
     *
     * @param  list<string>  $kept
     */
    private function place(string $siteId, string $siteCode, string $type, string $name, ?stdClass $existing, array &$kept): string
    {
        $now = now('UTC');
        if ($existing !== null) {
            DB::table('warehouses')->where('id', $existing->id)->update([
                'name' => $name, 'type' => $type, 'is_active' => true, 'version' => (int) $existing->version + 1, 'updated_at' => $now,
            ]);

            return $kept[] = (string) $existing->id;
        }
        $number = 1 + (int) DB::table('warehouses')->where('site_id', $siteId)->where('code', 'like', "{$siteCode}-E%")
            ->selectRaw("COALESCE(MAX(NULLIF(regexp_replace(substring(code from '[0-9]+$'), '[^0-9]', '', 'g'), '')::int), 0) AS last")->value('last');
        CodeGenerator::reserve("{$siteCode}-E", $number);
        DB::table('warehouses')->insert([
            'id' => $id = Id::generate(), 'site_id' => $siteId, 'code' => sprintf('%s-E%02d', $siteCode, $number), 'name' => $name, 'type' => $type,
            'is_active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return $kept[] = $id;
    }

    private function used(string $workshopId): bool
    {
        return DB::table('workshop_issues')->where('workshop_id', $workshopId)->exists()
            || DB::table('production_runs')->where('workshop_id', $workshopId)->exists()
            || DB::table('stock_levels')->where('warehouse_id', $workshopId)->where('quantity', '<>', 0)->exists();
    }

    /** @param array<string, string> $targets type => lieu de stock du site */
    private function retire(string $id, string $siteId, array $targets): void
    {
        foreach (DB::table('stock_levels')->where('warehouse_id', $id)->where('quantity', '<>', 0)->orderBy('product_id')->get() as $level) {
            $this->move($level, $targets['central_store'] ?? $targets[$this->mainLocation((string) $level->product_id)], $siteId);
        }

        // Ce qui est en cours continue depuis (ou vers) le nouvel emplacement.
        $departure = $targets['central_store'] ?? $targets['bakery_pastry'];
        DB::table('workshop_issues')->where('from_warehouse_id', $id)->where('status', 'issued')->update(['from_warehouse_id' => $departure]);
        $open = DB::table('stock_transfers')->whereIn('status', ['to_prepare', 'change_requested', 'sent']);
        (clone $open)->where('from_warehouse_id', $id)->update(['from_warehouse_id' => $departure]);
        foreach (DB::table('stock_transfer_lines')->where('to_warehouse_id', $id)->whereIn('transfer_id', (clone $open)->select('id'))->get(['id', 'product_id']) as $line) {
            DB::table('stock_transfer_lines')->where('id', $line->id)->update(['to_warehouse_id' => $targets[$this->mainLocation((string) $line->product_id)]]);
        }

        DB::table('warehouses')->where('id', $id)->update(['type' => 'retired', 'is_active' => false, 'version' => DB::raw('version + 1'), 'updated_at' => now('UTC')]);
    }

    /** Une sortie et une entrée au journal ; les lots suivent. */
    private function move(stdClass $level, string $target, string $siteId): void
    {
        $now = now('UTC');
        $common = ['version' => 1, 'created_at' => $now, 'updated_at' => $now];
        $lots = DB::table('stock_lots')->where('warehouse_id', $level->warehouse_id)->where('product_id', $level->product_id)->where('quantity', '>', 0)
            ->orderBy('expires_on')->orderBy('lot_number')->get();
        $json = $lots->isEmpty() ? null : json_encode($lots->map(fn (stdClass $l) => [
            'lot_number' => $l->lot_number, 'expires_on' => $l->expires_on, 'quantity' => $l->quantity,
        ])->all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        DB::table('stock_levels')->insertOrIgnore([
            'id' => Id::generate(), 'site_id' => $siteId, 'warehouse_id' => $target, 'product_id' => $level->product_id,
            'quantity' => '0', 'allow_negative' => $level->allow_negative,
        ] + $common);
        $at = DB::table('stock_levels')->where('warehouse_id', $target)->where('product_id', $level->product_id);
        (clone $at)->update(['quantity' => DB::raw("quantity + ({$level->quantity})"), 'version' => DB::raw('version + 1'), 'updated_at' => $now]);
        DB::table('stock_levels')->where('id', $level->id)->update(['quantity' => '0', 'version' => DB::raw('version + 1'), 'updated_at' => $now]);

        $reference = Id::generate();
        $movement = ['site_id' => $siteId, 'product_id' => $level->product_id, 'reference_type' => 'shelving', 'reference_id' => $reference, 'reason' => self::REASON, 'lots' => $json, 'occurred_at' => $now] + $common;
        DB::table('stock_movements')->insert(['id' => Id::generate(), 'warehouse_id' => $level->warehouse_id, 'type' => 'transfer_out', 'quantity' => DB::raw("-({$level->quantity})"), 'balance_after' => '0'] + $movement);
        DB::table('stock_movements')->insert(['id' => Id::generate(), 'warehouse_id' => $target, 'type' => 'transfer_in', 'quantity' => $level->quantity, 'balance_after' => (clone $at)->value('quantity')] + $movement);

        foreach ($lots as $lot) {
            DB::table('stock_lots')->insertOrIgnore([
                'id' => Id::generate(), 'site_id' => $siteId, 'warehouse_id' => $target, 'product_id' => $lot->product_id,
                'lot_number' => $lot->lot_number, 'expires_on' => $lot->expires_on, 'quantity' => '0',
            ] + $common);
            DB::table('stock_lots')->where('warehouse_id', $target)->where('product_id', $lot->product_id)->where('lot_number', $lot->lot_number)
                ->where('expires_on', $lot->expires_on)->update(['quantity' => DB::raw("quantity + {$lot->quantity}")]);
            DB::table('stock_lots')->where('id', $lot->id)->update(['quantity' => '0', 'updated_at' => $now]);
        }
    }

    /** Vieux bons sans emplacement d'arrivée : l'emplacement principal du produit sur le site destinataire. */
    private function missingArrivals(): void
    {
        $lines = DB::table('stock_transfer_lines as l')->join('stock_transfers as t', 't.id', '=', 'l.transfer_id')->whereNull('l.to_warehouse_id')
            ->get(['l.id', 'l.product_id', 't.to_site_id']);
        foreach ($lines as $line) {
            $warehouse = DB::table('warehouses')->where('site_id', $line->to_site_id)->where('type', $this->mainLocation((string) $line->product_id))->value('id');
            DB::table('stock_transfer_lines')->where('id', $line->id)->update(['to_warehouse_id' => $warehouse]);
        }
    }

    private function mainLocation(string $productId): string
    {
        return (string) DB::table('products')->where('id', $productId)->value('main_location');
    }
};

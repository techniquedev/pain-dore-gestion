<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\RequestStatus;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Demandes de matières : lectures des deux côtés (responsable de production, magasin général) et changements de statut. Aucun montant. */
final class MaterialRequests
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Sites $sites,
        private readonly Accounts $accounts,
        private readonly ProductLookup $products,
        private readonly AuditTrail $audit,
        private readonly Outbox $outbox,
    ) {}

    /** @return list<array<string, mixed>> demandes des ateliers de ses sites, à préparer d'abord */
    public function forRequester(string $userId): array
    {
        return $this->rows(DB::table('material_requests as r')->whereIn('r.site_id', array_keys($this->sitesOf($userId))));
    }

    /** @return list<array<string, mixed>> demandes que cet utilisateur doit préparer */
    public function toPrepare(string $userId): array
    {
        return $this->prepares($userId) ? $this->rows(DB::table('material_requests as r')->where('r.status', RequestStatus::Requested->value)) : [];
    }

    public function pending(string $userId): int
    {
        return $this->prepares($userId) ? DB::table('material_requests')->where('status', RequestStatus::Requested->value)->count() : 0;
    }

    /** Le magasinier général (ou la direction) : sert les ateliers et envoie depuis le magasin général. */
    public function prepares(string $userId): bool
    {
        $site = DB::table('warehouses')->where('type', WarehouseType::CentralStore->value)->whereNull('deleted_at')->value('site_id');

        return $site !== null && $this->authorizer->allows($userId, Permissions::ISSUE_CREATE, (string) $site)
            && $this->authorizer->allows($userId, Permissions::DELIVERY_SEND, (string) $site);
    }

    /** @return array{from: string, workshops: list<array<string, mixed>>, products: list<array<string, mixed>>} ateliers des sites de l'utilisateur, avec leur stock */
    public function form(string $userId): array
    {
        $sites = array_filter($this->sitesOf($userId), fn (array $s) => $s['is_active']);
        $workshops = DB::table('warehouses')->whereIn('site_id', array_keys($sites))->where('type', 'like', 'workshop%')
            ->where('is_active', true)->whereNull('deleted_at')->orderBy('code')->get(['id', 'site_id', 'code', 'name']);
        $levels = [];
        foreach (DB::table('stock_levels')->whereIn('warehouse_id', $workshops->pluck('id')->all())->where('quantity', '>', 0)->get() as $l) {
            $levels[(string) $l->warehouse_id][(string) $l->product_id] = Decimal::trim((string) $l->quantity);
        }

        return [
            'from' => $this->origin(),
            'workshops' => array_values($workshops->map(fn (stdClass $w) => [
                'id' => (string) $w->id, 'code' => (string) $w->code, 'name' => (string) $w->name, 'site_id' => (string) $w->site_id,
                'site' => "{$sites[(string) $w->site_id]['code']} · {$sites[(string) $w->site_id]['name']}",
                'levels' => (object) ($levels[(string) $w->id] ?? []),
            ])->all()),
            'products' => array_map(fn (ProductStockInfo $p) => [
                'id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'type' => $p->type,
                'stock_unit_short' => $p->stockUnitShort, 'stock_unit_plural' => $p->stockUnitPlural,
                'purchase_unit_label' => $p->purchaseUnitLabel, 'purchase_factor' => $p->purchaseFactor,
            ], $this->products->rawMaterials()),
        ];
    }

    /** @return array<string, array{id: string, code: string, name: string, is_active: bool}> sites où l'utilisateur demande des matières, par identifiant */
    private function sitesOf(string $userId): array
    {
        return array_column(array_filter($this->sites->all(), fn (array $s) => $this->authorizer->allows($userId, Permissions::MATERIAL_REQUEST, $s['id'])), null, 'id');
    }

    /** Lieu de départ de toute demande : « Magasin général (SITE-01) ». */
    private function origin(): string
    {
        $store = DB::table('warehouses')->where('type', WarehouseType::CentralStore->value)->whereNull('deleted_at')->first(['name', 'site_id']);
        $site = $store === null ? null : $this->sites->find((string) $store->site_id);

        return $store === null ? WarehouseType::CentralStore->label() : $store->name.($site === null ? '' : " ({$site['code']})");
    }

    /** @return stdClass la demande verrouillée, après contrôle de son étape */
    public function lock(string $requestId, RequestStatus $expected): stdClass
    {
        $request = DB::table('material_requests')->where('id', $requestId)->lockForUpdate()->first() ?? throw new BusinessRuleViolation('Demande de matières inconnue.');
        $status = RequestStatus::from((string) $request->status);
        if ($status !== $expected) {
            throw new BusinessRuleViolation("La demande {$request->number} est au statut « {$status->label()} ».");
        }

        return $request;
    }

    /** @param array<string, mixed> $values */
    public function advance(string $actorId, string $requestId, RequestStatus $to, array $values = []): void
    {
        $request = DB::table('material_requests')->where('id', $requestId)->first(['status', 'version', 'site_id']) ?? throw new BusinessRuleViolation('Demande de matières inconnue.');
        $version = (int) $request->version + 1;
        $values = ['status' => $to->value] + $values;
        DB::table('material_requests')->where('id', $requestId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
        $this->audit->record($actorId, "inventory.request.{$to->value}", 'material_requests', $requestId, (string) $request->site_id, ['status' => $request->status], $values);
        $this->outbox->record("inventory.request.{$to->value}", 'material_requests', $requestId, $version, $values, (string) $request->site_id);
    }

    /** @return list<array<string, mixed>> */
    private function rows(Builder $query): array
    {
        $rows = $query->join('warehouses as w', 'w.id', '=', 'r.workshop_id')
            ->orderByRaw("CASE WHEN r.status = 'requested' THEN 0 ELSE 1 END")->orderByDesc('r.created_at')->orderByDesc('r.number')->limit(200)
            ->get(['r.*', 'w.name as workshop_name']);
        $ids = $rows->pluck('id')->all();
        $lines = DB::table('material_request_lines')->whereIn('request_id', $ids)->orderBy('position')->get();
        // Dernier bon de chaque demande : un bon refusé est remplacé par le suivant.
        $issues = DB::table('workshop_issues')->whereIn('request_id', $ids)->orderBy('created_at')->orderBy('number')->get(['id', 'request_id', 'number', 'status', 'refusal_reason'])->keyBy('request_id');
        $sent = [];
        foreach (DB::table('workshop_issue_lines')->whereIn('issue_id', $issues->pluck('id')->all())->get(['issue_id', 'product_id', 'quantity']) as $l) {
            $sent[(string) $l->issue_id][(string) $l->product_id] = (string) $l->quantity;
        }
        $infos = $this->products->stockInfos(array_values($lines->map(fn (stdClass $l) => (string) $l->product_id)->unique()->all()));
        $names = $this->accounts->names(array_values($rows->pluck('created_by')->filter()->map(fn ($id) => (string) $id)->unique()->all()));
        $sites = array_column($this->sites->all(), null, 'id');
        $origin = $this->origin();

        return array_values($rows->map(function (stdClass $r) use ($lines, $issues, $sent, $infos, $names, $sites, $origin) {
            $issue = $issues->get($r->id);

            return [
                'id' => (string) $r->id, 'number' => (string) $r->number, 'status' => (string) $r->status,
                'status_label' => RequestStatus::from((string) $r->status)->label(),
                'from' => $origin, 'workshop' => (string) $r->workshop_name, 'workshop_id' => (string) $r->workshop_id,
                'site' => isset($sites[(string) $r->site_id]) ? "{$sites[(string) $r->site_id]['code']} · {$sites[(string) $r->site_id]['name']}" : '',
                'needed_on' => (string) $r->needed_on, 'days' => (int) $r->days, 'comment' => $r->comment, 'cancel_reason' => $r->cancel_reason,
                'created_at' => CarbonImmutable::parse((string) $r->created_at, 'UTC')->toIso8601ZuluString(),
                'created_by' => $names[(string) $r->created_by] ?? null,
                'issue_number' => $issue?->number, 'refusal_reason' => $r->status === RequestStatus::Requested->value ? $issue?->refusal_reason : null,
                'lines' => array_values($lines->where('request_id', $r->id)->map(function (stdClass $l) use ($infos, $issue, $sent, $r) {
                    $info = $infos[(string) $l->product_id] ?? null;
                    $out = $issue === null || $r->status === RequestStatus::Requested->value ? null : ($sent[(string) $issue->id][(string) $l->product_id] ?? '0');

                    return [
                        'product_id' => (string) $l->product_id, 'name' => $info->name ?? 'Matière inconnue', 'quantity' => Decimal::trim((string) $l->quantity),
                        'requested_label' => $info?->display((string) $l->quantity) ?? (string) $l->quantity,
                        'sent_label' => $out === null ? null : ($info?->display($out) ?? $out),
                    ];
                })->all()),
            ];
        })->all());
    }
}

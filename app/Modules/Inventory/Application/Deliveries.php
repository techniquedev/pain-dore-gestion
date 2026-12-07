<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lecture des bons de livraison. Aucun montant, et chaque quantité n'est présente
 * dans la réponse que si le lecteur y a droit (décisions du 07/12/2026) :
 * - demandé et envoyé : inventory.delivery.view_sent (magasinier central, direction) ;
 * - reçu, abîmés, lot, photo : la personne qui a réceptionné, et la direction ;
 * - écart : inventory.alert.manage (direction).
 */
final class Deliveries
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Sites $sites,
        private readonly Accounts $accounts,
        private readonly ProductLookup $products,
    ) {}

    /** @return list<array<string, mixed>> bons visibles, du plus récent au plus ancien */
    public function list(string $userId): array
    {
        $rows = $this->visible($userId)->orderByDesc('t.created_at')->orderByDesc('t.number')->limit(200)->get(self::COLUMNS);
        $counts = DB::table('stock_transfer_lines')->whereIn('transfer_id', $rows->pluck('id')->all())
            ->where(fn ($q) => $q->whereNull('sent_quantity')->orWhere('sent_quantity', '>', 0))
            ->selectRaw('transfer_id, count(*) as lines')->groupBy('transfer_id')->pluck('lines', 'transfer_id');
        $sites = $this->siteNames();

        return array_values($rows->map(fn (stdClass $t) => $this->header($t, $sites) + ['lines_count' => (int) ($counts[$t->id] ?? 0)])->all());
    }

    /** Nombre de bons en attente d'une action de l'utilisateur (à envoyer ou à réceptionner). */
    public function pending(string $userId): int
    {
        $todo = [];
        if ($this->authorizer->allows($userId, Permissions::DELIVERY_SEND)) {
            $todo[] = DeliveryStatus::ToPrepare->value;
        }
        if ($this->authorizer->allows($userId, Permissions::DELIVERY_RECEIVE)) {
            $todo[] = DeliveryStatus::Sent->value;
        }

        return $todo === [] ? 0 : $this->visible($userId)->whereIn('t.status', $todo)->count();
    }

    /** @return array<string, mixed>|null null : bon inconnu ou hors de la portée de l'utilisateur */
    public function show(string $userId, string $deliveryId): ?array
    {
        $t = $this->visible($userId)->where('t.id', $deliveryId)->first(self::COLUMNS);
        if ($t === null) {
            return null;
        }
        $viewSent = $this->authorizer->allows($userId, Permissions::DELIVERY_VIEW_SENT);
        $viewReceived = $this->canSeeReception($userId, $t);
        $viewGap = $this->authorizer->allows($userId, Permissions::ALERT_MANAGE);
        $received = $t->status === DeliveryStatus::Received->value;
        $names = $this->accounts->names(array_values(array_filter([$t->created_by, $t->sent_by, $t->received_by])));

        $lines = $this->lines($t);
        $infos = $this->infos($lines);

        return $this->header($t, $this->siteNames()) + [
            'created_by' => $names[(string) $t->created_by] ?? null,
            'sent_by' => $names[(string) $t->sent_by] ?? null,
            'received_by' => $names[(string) $t->received_by] ?? null,
            'driver_name' => $t->driver_name,
            'vehicle_plate' => $t->vehicle_plate,
            'lines' => array_values($lines->map(function (stdClass $l) use ($infos, $viewSent, $viewReceived, $viewGap, $received) {
                $row = $this->article($l, $infos[(string) $l->product_id] ?? null);
                if ($viewSent) {
                    $row += ['requested' => Decimal::trim((string) $l->requested_quantity), 'sent' => self::quantity($l->sent_quantity)];
                }
                if ($received && $viewReceived) {
                    $row += [
                        'received' => self::quantity($l->received_quantity), 'damaged' => self::quantity($l->damaged_quantity),
                        'damage_reason' => $l->damage_reason, 'lot_number' => $l->lot_number, 'expires_on' => $l->expires_on,
                        'has_photo' => $l->photo_path !== null,
                    ];
                }
                if ($received && $viewGap) {
                    $row += ['gap' => $l->received_quantity === null ? null
                        : Decimal::trim(Decimal::sub((string) $l->sent_quantity, (string) $l->received_quantity))];
                }

                return $row;
            })->all()),
            'can' => [
                'send' => $t->status === DeliveryStatus::ToPrepare->value && $this->authorizer->allows($userId, Permissions::DELIVERY_SEND, (string) $t->site_id),
                'receive' => $t->status === DeliveryStatus::Sent->value && $this->authorizer->allows($userId, Permissions::DELIVERY_RECEIVE, (string) $t->to_site_id),
                'print' => $t->sent_at !== null,
            ],
        ] + ($received && $viewReceived ? ['comment' => $t->comment] : []);
    }

    /**
     * Page imprimable remise au livreur : articles sans quantités ni prix, même
     * pour la direction, et seulement une fois le bon envoyé.
     *
     * @return array<string, mixed>|null
     */
    public function printable(string $userId, string $deliveryId): ?array
    {
        $t = $this->visible($userId)->where('t.id', $deliveryId)->whereNotNull('t.sent_at')->first(self::COLUMNS);
        if ($t === null) {
            return null;
        }
        $lines = $this->lines($t);
        $infos = $this->infos($lines);

        return array_intersect_key($this->header($t, $this->siteNames()), array_flip(['number', 'sent_at', 'from', 'to'])) + [
            'articles' => array_values($lines->map(fn (stdClass $l) => [
                'sku' => $infos[(string) $l->product_id]->sku ?? '', 'name' => $infos[(string) $l->product_id]->name ?? 'Produit inconnu',
            ])->all()),
        ];
    }

    /** Chemin de la photo d'une ligne, si l'utilisateur peut voir la réception. */
    public function photoPath(string $userId, string $deliveryId, string $lineId): ?string
    {
        $t = $this->visible($userId)->where('t.id', $deliveryId)->first(self::COLUMNS);
        if ($t === null || ! $this->canSeeReception($userId, $t)) {
            return null;
        }
        $path = DB::table('stock_transfer_lines')->where('transfer_id', $deliveryId)->where('id', $lineId)->value('photo_path');

        return $path === null ? null : (string) $path;
    }

    private const COLUMNS = [
        't.*', 'f.code as from_code', 'f.name as from_name', 'd.code as to_code', 'd.name as to_name',
    ];

    private function canSeeReception(string $userId, stdClass $t): bool
    {
        return $t->received_by === $userId || $this->authorizer->allows($userId, Permissions::DELIVERY_VIEW_RECEIVED);
    }

    /**
     * Direction : tous les bons. Magasinier central : ceux qui partent de ses sites.
     * Agent commercial : ceux qui arrivent à ses sites, une fois envoyés.
     */
    private function visible(string $userId): Builder
    {
        $query = DB::table('stock_transfers as t')
            ->join('warehouses as f', 'f.id', '=', 't.from_warehouse_id')
            ->leftJoin('warehouses as d', 'd.id', '=', 't.to_warehouse_id');
        if ($this->authorizer->allows($userId, Permissions::ALL_SITES) && $this->authorizer->allows($userId, Permissions::DELIVERY_CREATE)) {
            return $query;
        }
        $sites = $this->sites->idsAssignedTo($userId);
        $from = array_values(array_filter($sites, fn (string $id) => $this->authorizer->allows($userId, Permissions::DELIVERY_SEND, $id)));
        $to = array_values(array_filter($sites, fn (string $id) => $this->authorizer->allows($userId, Permissions::DELIVERY_RECEIVE, $id)));

        return $query->where(fn (Builder $q) => $q->whereIn('t.site_id', $from)->orWhere(fn (Builder $r) => $r->whereIn('t.to_site_id', $to)
            ->whereIn('t.status', [DeliveryStatus::Sent->value, DeliveryStatus::Received->value])));
    }

    /**
     * @param  array<string, string>  $sites
     * @return array<string, mixed>
     */
    private function header(stdClass $t, array $sites): array
    {
        return [
            'id' => (string) $t->id,
            'number' => (string) $t->number,
            'status' => (string) $t->status,
            'status_label' => DeliveryStatus::from((string) $t->status)->label(),
            'created_at' => self::iso($t->created_at),
            'sent_at' => self::iso($t->sent_at),
            'received_at' => self::iso($t->received_at),
            'from' => ['site' => $sites[(string) $t->site_id] ?? '', 'warehouse' => "{$t->from_code} · {$t->from_name}"],
            'to' => ['site' => $sites[(string) $t->to_site_id] ?? '', 'warehouse' => "{$t->to_code} · {$t->to_name}"],
        ];
    }

    /** @return Collection<int, stdClass> après l'envoi, un article non envoyé ne figure plus sur le bon */
    private function lines(stdClass $t): Collection
    {
        return DB::table('stock_transfer_lines')->where('transfer_id', $t->id)
            ->when($t->sent_at !== null, fn (Builder $q) => $q->where('sent_quantity', '>', 0))
            ->orderBy('position')->get();
    }

    /**
     * @param  Collection<int, stdClass>  $lines
     * @return array<string, ProductStockInfo>
     */
    private function infos(Collection $lines): array
    {
        return $this->products->stockInfos(array_values($lines->map(fn (stdClass $l) => (string) $l->product_id)->all()));
    }

    /** @return array<string, mixed> article et ses unités, sans aucune quantité ni montant */
    private function article(stdClass $l, ?ProductStockInfo $info): array
    {
        return [
            'id' => (string) $l->id,
            'sku' => $info->sku ?? '',
            'name' => $info->name ?? 'Produit inconnu',
            'stock_unit_short' => $info->stockUnitShort ?? '',
            'stock_unit_plural' => $info->stockUnitPlural ?? '',
            'purchase_unit_label' => $info?->purchaseUnitLabel,
            'purchase_factor' => $info?->purchaseFactor,
            'is_perishable' => $info->isPerishable ?? false,
        ];
    }

    /** @return array<string, string> id => « SITE-02 · Boutique A » */
    private function siteNames(): array
    {
        return array_map(fn (array $s) => "{$s['code']} · {$s['name']}", array_column($this->sites->all(), null, 'id'));
    }

    private static function quantity(mixed $value): ?string
    {
        return $value === null ? null : Decimal::trim((string) $value);
    }

    private static function iso(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value, 'UTC')->toIso8601ZuluString();
    }
}

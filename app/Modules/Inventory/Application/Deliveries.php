<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\DeliveryEventType;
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
 * - lots et DLC envoyés : tous les lecteurs du bon, sans leur quantité (une ligne par lot) ;
 * - demandé, envoyé : inventory.delivery.view_sent (magasinier général, direction) ;
 * - reçu, abîmés, lot saisi à la réception, photo : après réception, le gérant et les agents du site, et la direction ;
 * - écart : inventory.alert.manage (direction) ;
 * - historique : sans view_sent, seulement création, envoi et réception (les demandes
 *   de modification révéleraient les quantités envoyées).
 */
final class Deliveries
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Sites $sites,
        private readonly Accounts $accounts,
        private readonly ProductLookup $products,
        private readonly StockLots $lots,
        private readonly DeliveryRules $rules,
    ) {}

    /** @return array<string, int> statut => nombre de bons, pour les statuts que l'utilisateur peut voir */
    public function counts(string $userId): array
    {
        $statuses = $this->authorizer->allows($userId, Permissions::DELIVERY_CREATE) || $this->authorizer->allows($userId, Permissions::DELIVERY_SEND)
            ? DeliveryStatus::cases() : [DeliveryStatus::Sent, DeliveryStatus::Received];
        $counts = $this->visible($userId)->selectRaw('t.status, count(*) as total')->groupBy('t.status')->pluck('total', 'status');
        $result = [];
        foreach ($statuses as $status) {
            $result[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return $result;
    }

    /** @return list<array<string, mixed>> bons visibles dans ce statut, du plus récent au plus ancien */
    public function list(string $userId, string $status): array
    {
        $rows = $this->visible($userId)->where('t.status', $status)->orderByDesc('t.created_at')->orderByDesc('t.number')->limit(200)->get(self::COLUMNS);
        $counts = DB::table('stock_transfer_lines')->whereIn('transfer_id', $rows->pluck('id')->all())->where('requested_quantity', '>', 0)
            ->where(fn ($q) => $q->whereNull('sent_quantity')->orWhere('sent_quantity', '>', 0))
            ->selectRaw('transfer_id, count(DISTINCT product_id) as lines')->groupBy('transfer_id')->pluck('lines', 'transfer_id');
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

    /** Demandes de modification en attente de la direction. */
    public function changeRequests(string $userId): int
    {
        return $this->visible($userId)->where('t.status', DeliveryStatus::ChangeRequested->value)->count();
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
        $manage = $this->authorizer->allows($userId, Permissions::DELIVERY_CREATE, (string) $t->site_id);
        $prepare = $t->status === DeliveryStatus::ToPrepare->value;
        $send = $prepare && $this->authorizer->allows($userId, Permissions::DELIVERY_SEND, (string) $t->site_id);

        // Lots du magasin de départ, pour qui prépare l'envoi : la date limite la plus proche d'abord.
        $available = $send ? $this->lots->available([(string) $t->from_warehouse_id])[(string) $t->from_warehouse_id] ?? [] : [];
        // Lot saisi à la réception d'un article parti sans lot : réservé à qui voit la réception.
        $sentLots = $received && ! $viewReceived ? $this->lots->sent($deliveryId) : [];

        return $this->header($t, $this->siteNames()) + [
            'version' => (int) $t->version,
            'history' => $this->history($t, $viewSent),
            'created_by' => $names[(string) $t->created_by] ?? null,
            'sent_by' => $names[(string) $t->sent_by] ?? null,
            'received_by' => $names[(string) $t->received_by] ?? null,
            'driver_name' => $t->driver_name,
            'vehicle_plate' => $t->vehicle_plate,
            'lines' => array_values($lines->map(function (stdClass $l) use ($infos, $viewSent, $viewReceived, $viewGap, $received, $send, $t, $available, $sentLots) {
                $row = $this->article($l, $infos[(string) $l->product_id] ?? null);
                if ($viewSent) {
                    $row += ['requested' => Decimal::trim((string) $l->requested_quantity), 'sent' => self::quantity($l->sent_quantity)];
                }
                if ($send) {
                    $row += ['lots' => $available[(string) $l->product_id] ?? []];
                }
                if ($t->sent_at !== null) {
                    $known = ! $received || $viewReceived || array_filter($sentLots[(string) $l->product_id] ?? [],
                        fn (array $lot) => $lot['lot_number'] === $l->lot_number && $lot['expires_on'] === $l->expires_on) !== [];
                    $row += ['lot_number' => $known ? $l->lot_number : null, 'expires_on' => $known ? $l->expires_on : null];
                }
                if ($received && $viewReceived) {
                    $row += [
                        'received' => self::quantity($l->received_quantity), 'damaged' => self::quantity($l->damaged_quantity),
                        'damage_reason' => $l->damage_reason,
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
                'send' => $send,
                // La direction modifie le bon directement : pas de demande à soi-même.
                'request_change' => $send && ! $manage,
                'update' => $manage && $prepare,
                'decide' => $manage && $t->status === DeliveryStatus::ChangeRequested->value,
                'cancel' => $manage && ($prepare || $t->status === DeliveryStatus::Sent->value),
                'receive' => $t->status === DeliveryStatus::Sent->value && $this->rules->canReceive($userId, $t),
                'print' => in_array($t->status, self::PRINTABLE, true),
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
        $t = $this->visible($userId)->where('t.id', $deliveryId)->whereIn('t.status', self::PRINTABLE)->first(self::COLUMNS);
        if ($t === null) {
            return null;
        }
        $lines = $this->lines($t);
        $infos = $this->infos($lines);

        return array_intersect_key($this->header($t, $this->siteNames()), array_flip(['number', 'sent_at', 'from', 'to'])) + [
            'articles' => array_values($lines->unique('product_id')->map(fn (stdClass $l) => [
                'sku' => $infos[(string) $l->product_id]->sku ?? '', 'name' => $infos[(string) $l->product_id]->name ?? 'Produit inconnu',
                'location' => (string) $l->to_name,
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

    /** Un bon annulé ne se remet plus à un livreur. */
    private const PRINTABLE = ['sent', 'received'];

    private const COLUMNS = ['t.*', 'f.code as from_code', 'f.name as from_name'];

    private function canSeeReception(string $userId, stdClass $t): bool
    {
        return $t->status === DeliveryStatus::Received->value && ($this->authorizer->allows($userId, Permissions::DELIVERY_VIEW_RECEIVED)
            || $this->authorizer->allows($userId, Permissions::DELIVERY_RECEIVE, (string) $t->to_site_id));
    }

    /** @return list<array<string, mixed>> du plus ancien au plus récent ; jamais de quantité reçue */
    private function history(stdClass $t, bool $viewSent): array
    {
        $events = DB::table('stock_transfer_events')->where('transfer_id', $t->id)
            ->when(! $viewSent, fn (Builder $q) => $q->whereIn('type', [
                DeliveryEventType::Created->value, DeliveryEventType::Sent->value, DeliveryEventType::Received->value,
            ]))->orderBy('created_at')->orderBy('id')->get();
        $names = $this->accounts->names(array_values($events->pluck('created_by')->filter()->map(fn ($id) => (string) $id)->unique()->all()));
        /** @var array<string, list<array{line_id: string, product_id: string, before: string|null, after: string, to_warehouse_id?: string}>> $changes */
        $changes = [];
        foreach ($events as $e) {
            $changes[(string) $e->id] = $viewSent && $e->lines !== null ? json_decode((string) $e->lines, true, 512, JSON_THROW_ON_ERROR) : [];
        }
        $infos = $this->products->stockInfos(array_values(array_unique(array_column(array_merge(...array_values($changes)), 'product_id'))));
        $locations = DB::table('warehouses')->whereIn('id', array_column(array_merge(...array_values($changes)), 'to_warehouse_id'))->pluck('name', 'id');

        return array_values($events->map(fn (stdClass $e) => [
            'id' => (string) $e->id,
            'type' => (string) $e->type,
            'label' => DeliveryEventType::from((string) $e->type)->label(),
            'at' => self::iso($e->created_at),
            'author' => $names[(string) $e->created_by] ?? null,
        ] + ($viewSent ? [
            'reason' => $e->reason,
            'comment' => $e->comment,
            'changes' => array_map(fn (array $c) => [
                'line_id' => $c['line_id'],
                'article' => isset($infos[$c['product_id']]) ? "{$infos[$c['product_id']]->sku} · {$infos[$c['product_id']]->name}" : 'Produit inconnu',
                'stock_unit_short' => $infos[$c['product_id']]->stockUnitShort ?? '',
                'stock_unit_plural' => $infos[$c['product_id']]->stockUnitPlural ?? '',
                'before' => self::quantity($c['before']),
                'after' => self::quantity($c['after']),
                'location' => $locations[$c['to_warehouse_id'] ?? ''] ?? null,
            ], $changes[(string) $e->id]),
        ] : []))->all());
    }

    /**
     * Direction : tous les bons. Magasinier général : ceux qui partent de ses sites.
     * Gérant et agent commercial : ceux qui arrivent à ses sites, une fois envoyés.
     */
    private function visible(string $userId): Builder
    {
        $query = DB::table('stock_transfers as t')
            ->join('warehouses as f', 'f.id', '=', 't.from_warehouse_id');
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
            'to' => ['site' => $sites[(string) $t->to_site_id] ?? ''],
        ];
    }

    /** @return Collection<int, stdClass> sans les articles retirés du bon ni, après l'envoi, ceux qui n'ont pas été envoyés */
    private function lines(stdClass $t): Collection
    {
        return DB::table('stock_transfer_lines as l')->join('warehouses as w', 'w.id', '=', 'l.to_warehouse_id')
            ->where('l.transfer_id', $t->id)->where('l.requested_quantity', '>', 0)
            ->when($t->sent_at !== null, fn (Builder $q) => $q->where('l.sent_quantity', '>', 0))
            ->orderBy('l.position')->orderBy('l.expires_on')->get(['l.*', 'w.type as to_type', 'w.name as to_name']);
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
            'product_id' => (string) $l->product_id,
            'sku' => $info->sku ?? '',
            'name' => $info->name ?? 'Produit inconnu',
            'stock_unit_short' => $info->stockUnitShort ?? '',
            'stock_unit_plural' => $info->stockUnitPlural ?? '',
            'purchase_unit_label' => $info?->purchaseUnitLabel,
            'purchase_factor' => $info?->purchaseFactor,
            'is_perishable' => $info->isPerishable ?? false,
            'location' => (string) $l->to_type,
            'location_label' => (string) $l->to_name,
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

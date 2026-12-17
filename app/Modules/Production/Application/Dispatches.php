<?php

declare(strict_types=1);

namespace App\Modules\Production\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Domain\BatchStatus;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\StorageLocations;
use App\Modules\Shared\Domain\StockLocation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Répartition des lots entre les sites, et réception à l'aveugle par le site destinataire. Aucun montant. */
final class Dispatches
{
    /** reference_type des entrées en stock. */
    public const REFERENCE = 'production_dispatch';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Accounts $accounts,
        private readonly Sites $sites,
        private readonly StorageLocations $locations,
        private readonly ProductLookup $products,
        private readonly ProductionBook $book,
    ) {}

    /** @return list<array{id: string, label: string}> sites actifs qui ont des emplacements de stock */
    public function destinations(): array
    {
        $sites = array_filter($this->sites->all(), fn (array $s) => $s['is_active']);
        $warehouses = $this->locations->bySite(array_values(array_column($sites, 'id')));
        $stocked = array_filter($sites, fn (array $s) => array_filter(
            $warehouses[$s['id']] ?? [], fn (array $w) => $w['is_active'] && in_array($w['type'], StockLocation::values(), true),
        ) !== []);

        return array_values(array_map(fn (array $s) => ['id' => $s['id'], 'label' => "{$s['code']} · {$s['name']}"], $stocked));
    }

    /** @return array<string, int> ligne du lot => pièces conformes pas encore réparties */
    public function remaining(string $batchId): array
    {
        return DB::table('production_batch_lines as l')->leftJoin('production_dispatch_lines as d', 'd.batch_line_id', '=', 'l.id')->where('l.batch_id', $batchId)
            ->groupBy('l.id', 'l.good_quantity')->selectRaw('l.id, COALESCE(l.good_quantity, 0) - COALESCE(SUM(d.sent_quantity), 0) AS remaining')
            ->pluck('remaining', 'id')->map(fn (mixed $v) => (int) $v)->all();
    }

    /** Le gérant ou l'agent du site ; la direction valide et lit, elle ne réceptionne pas. */
    public function receives(string $userId, string $siteId): bool
    {
        return $this->authorizer->allows($userId, Permissions::DELIVERY_RECEIVE, $siteId) && ! $this->authorizer->allows($userId, Permissions::ALL_SITES);
    }

    /** Clôt un lot entièrement réparti, quand tous les sites ont confirmé. À appeler dans la transaction de l'Action. */
    public function closeIfReceived(string $actorId, string $batchId): void
    {
        $status = DB::table('production_batches')->where('id', $batchId)->value('status');
        if ($status === BatchStatus::Dispatched->value && ! DB::table('production_dispatches')->where('batch_id', $batchId)->where('status', 'sent')->exists()) {
            $this->book->advance($actorId, $batchId, BatchStatus::Closed);
        }
    }

    public function pending(string $userId): int
    {
        return DB::table('production_dispatches')->whereIn('to_site_id', $this->receivingSites($userId))->where('status', 'sent')->count();
    }

    /**
     * Envois vers les sites de l'utilisateur, à confirmer d'abord. La quantité annoncée n'est jamais jointe.
     *
     * @return list<array<string, mixed>>
     */
    public function arrivals(string $userId): array
    {
        return $this->rows(DB::table('production_dispatches as d')->whereIn('d.to_site_id', $this->receivingSites($userId)), false);
    }

    /** @return list<array<string, mixed>> répartitions d'un lot ; l'envoyé n'est joint que sur demande */
    public function ofBatch(string $batchId, bool $withSent): array
    {
        return $this->rows(DB::table('production_dispatches as d')->where('d.batch_id', $batchId), $withSent);
    }

    /** @return list<string> */
    private function receivingSites(string $userId): array
    {
        return array_values(array_filter($this->book->sitesWith($userId, Permissions::DELIVERY_RECEIVE), fn (string $id) => $this->receives($userId, $id)));
    }

    /** @return list<array<string, mixed>> */
    private function rows(Builder $query, bool $withSent): array
    {
        $rows = $query->join('production_batches as b', 'b.id', '=', 'd.batch_id')
            ->orderByRaw("CASE WHEN d.status = 'sent' THEN 0 ELSE 1 END")->orderByDesc('d.created_at')->orderByDesc('d.number')->limit(200)
            ->get(['d.*', 'b.number as batch_number', 'b.category', 'b.expires_on']);
        $lines = DB::table('production_dispatch_lines')->whereIn('dispatch_id', $rows->pluck('id')->all())->orderBy('position')->get();
        $infos = $this->products->stockInfos(array_values($lines->map(fn (stdClass $l) => (string) $l->product_id)->unique()->all()));
        $names = $this->accounts->names(array_values($rows->pluck('created_by')->merge($rows->pluck('received_by'))->filter()->map(fn ($id) => (string) $id)->unique()->all()));
        $sites = array_column($this->sites->all(), null, 'id');
        $site = fn (mixed $id) => isset($sites[(string) $id]) ? "{$sites[(string) $id]['code']} · {$sites[(string) $id]['name']}" : '';
        $iso = fn (mixed $at) => $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC')->toIso8601ZuluString();

        return array_values($rows->map(fn (stdClass $d) => [
            'id' => (string) $d->id, 'number' => (string) $d->number, 'status' => (string) $d->status,
            'status_label' => $d->status === 'sent' ? 'À confirmer' : 'Reçu',
            'batch_number' => (string) $d->batch_number, 'category' => (string) $d->category, 'expires_on' => $d->expires_on,
            'from_site' => $site($d->site_id), 'to_site' => $site($d->to_site_id), 'comment' => $d->comment,
            'sent_at' => $iso($d->created_at), 'sent_by' => $names[(string) $d->created_by] ?? null,
            'received_at' => $iso($d->received_at), 'received_by' => $names[(string) $d->received_by] ?? null,
            'lines' => array_values($lines->where('dispatch_id', $d->id)->map(fn (stdClass $l) => [
                'id' => (string) $l->id,
                'product' => isset($infos[(string) $l->product_id]) ? $infos[(string) $l->product_id]->title() : 'Produit inconnu',
                'received' => $l->received_quantity === null ? null : (int) $l->received_quantity,
            ] + ($withSent ? ['sent' => (int) $l->sent_quantity] : []))->all()),
        ])->all());
    }
}

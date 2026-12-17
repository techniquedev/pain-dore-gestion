<?php

declare(strict_types=1);

namespace App\Modules\Production\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Domain\DairyRequestStatus;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Demandes de produits laitiers : le gérant lit celles de ses sites, la direction toutes, le producteur laitier
 * celles qui sont validées, pour tous les sites. Le gérant ne reçoit jamais la quantité livrée : il la compte
 * à l'aveugle à la réception. Aucun montant.
 */
final class DairyRequests
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Accounts $accounts,
        private readonly Sites $sites,
        private readonly ProductLookup $products,
        private readonly ProductionBook $book,
        private readonly Dispatches $dispatches,
        private readonly AuditTrail $audit,
        private readonly Outbox $outbox,
    ) {}

    /** @return list<array<string, mixed>> à valider d'abord, puis validées, puis le reste, du plus récent au plus ancien */
    public function visible(string $userId): array
    {
        $query = DB::table('dairy_requests as r');
        $all = $this->decides($userId);
        $produces = $this->produces($userId);
        if (! $all) {
            $own = $this->book->sitesWith($userId, Permissions::DAIRY_REQUEST);
            $query->where(fn (Builder $q) => $q->whereIn('r.site_id', $own)
                ->when($produces, fn (Builder $w) => $w->orWhereIn('r.status', [DairyRequestStatus::Approved->value, DairyRequestStatus::Done->value])));
        }

        return $this->rows($query, $all || $produces);
    }

    /**
     * Formulaire du gérant : ses sites qui ont des emplacements de stock, et les produits laitiers.
     *
     * @return array{sites: list<array{id: string, label: string}>, products: list<array{id: string, title: string}>}
     */
    public function form(string $userId): array
    {
        $own = $this->book->sitesWith($userId, Permissions::DAIRY_REQUEST);

        return [
            'sites' => array_values(array_filter($this->dispatches->destinations(), fn (array $s) => in_array($s['id'], $own, true))),
            'products' => $own === [] ? [] : array_values(array_map(fn (ProductStockInfo $p) => ['id' => $p->id, 'title' => $p->title()],
                array_filter($this->products->finishedProducts(), fn (ProductStockInfo $p) => $p->productionLine === ProductionLine::Dairy->value))),
        ];
    }

    /** @return list<array{product_id: string, product: string, quantity: int}> validé et pas encore livré, tous sites, par produit */
    public function toProduce(): array
    {
        $totals = [];
        foreach ($this->outstanding() as $products) {
            foreach ($products as $id => $quantity) {
                $totals[$id] = ($totals[$id] ?? 0) + $quantity;
            }
        }
        $infos = $this->products->stockInfos(array_keys($totals));
        $rows = array_map(fn (string $id, int $quantity) => [
            'product_id' => $id, 'product' => isset($infos[$id]) ? $infos[$id]->title() : 'Produit inconnu', 'quantity' => $quantity,
        ], array_keys($totals), array_values($totals));
        usort($rows, fn (array $a, array $b) => $a['product'] <=> $b['product']);

        return $rows;
    }

    /** @return array<string, array<string, int>> site => produit => validé et pas encore livré */
    public function outstanding(): array
    {
        $result = [];
        foreach (DB::table('dairy_request_lines as l')->join('dairy_requests as r', 'r.id', '=', 'l.request_id')
            ->where('r.status', DairyRequestStatus::Approved->value)->whereColumn('l.delivered_quantity', '<', 'l.quantity')
            ->groupBy('r.site_id', 'l.product_id')->selectRaw('r.site_id, l.product_id, SUM(l.quantity - l.delivered_quantity) AS quantity')->get() as $row) {
            $result[(string) $row->site_id][(string) $row->product_id] = (int) $row->quantity;
        }

        return $result;
    }

    public function count(DairyRequestStatus $status): int
    {
        return DB::table('dairy_requests')->where('status', $status->value)->count();
    }

    public function decides(string $userId): bool
    {
        return $this->authorizer->holdsAnywhere($userId, Permissions::DAIRY_REQUEST_DECIDE);
    }

    /** Le producteur laitier sert tous les sites, quel que soit celui de son atelier. */
    public function produces(string $userId): bool
    {
        return $this->authorizer->holdsAnywhere($userId, Permissions::DAIRY_OPERATE);
    }

    /** @return stdClass la demande verrouillée, après contrôle de son étape */
    public function lock(string $requestId, DairyRequestStatus $expected): stdClass
    {
        $request = DB::table('dairy_requests')->where('id', $requestId)->lockForUpdate()->first() ?? throw new BusinessRuleViolation('Demande de produits laitiers inconnue.');
        $status = DairyRequestStatus::from((string) $request->status);
        if ($status !== $expected) {
            throw new BusinessRuleViolation("La demande {$request->number} est au statut « {$status->label()} ».");
        }

        return $request;
    }

    /** @param array<string, mixed> $values */
    public function advance(string $actorId, stdClass $request, DairyRequestStatus $to, array $values = []): void
    {
        $id = (string) $request->id;
        $siteId = (string) $request->site_id;
        $version = (int) $request->version + 1;
        $values = ['status' => $to->value] + $values;
        DB::table('dairy_requests')->where('id', $id)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
        $this->audit->record($actorId, "production.dairy_request.{$to->value}", 'dairy_requests', $id, $siteId, ['status' => $request->status], $values);
        $this->outbox->record("production.dairy_request.{$to->value}", 'dairy_requests', $id, $version, $values, $siteId);
    }

    /**
     * Impute un envoi aux demandes validées du site, la plus ancienne d'abord ; une demande entièrement servie est
     * terminée. Ce qui dépasse les demandes part quand même : le rendement n'est pas fixe.
     * À appeler dans la transaction de l'Action.
     *
     * @param  array<string, int>  $sent  produit => pièces envoyées
     */
    public function serve(string $actorId, string $siteId, array $sent): void
    {
        $requests = DB::table('dairy_requests')->where('site_id', $siteId)->where('status', DairyRequestStatus::Approved->value)
            ->orderBy('decided_at')->orderBy('number')->lockForUpdate()->get();
        foreach ($requests as $request) {
            $open = false;
            foreach (DB::table('dairy_request_lines')->where('request_id', $request->id)->orderBy('position')->get() as $line) {
                $missing = (int) $line->quantity - (int) $line->delivered_quantity;
                $taken = min($missing, $sent[(string) $line->product_id] ?? 0);
                if ($taken > 0) {
                    $sent[(string) $line->product_id] -= $taken;
                    DB::table('dairy_request_lines')->where('id', $line->id)->update([
                        'delivered_quantity' => (int) $line->delivered_quantity + $taken, 'version' => (int) $line->version + 1, 'updated_at' => now('UTC'),
                    ]);
                }
                $open = $open || $taken < $missing;
            }
            if (! $open) {
                $this->advance($actorId, $request, DairyRequestStatus::Done);
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function rows(Builder $query, bool $withDelivered): array
    {
        $rows = $query->orderByRaw("CASE r.status WHEN 'requested' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")->orderByDesc('r.created_at')->orderByDesc('r.number')
            ->limit(200)->get(['r.*']);
        $lines = DB::table('dairy_request_lines')->whereIn('request_id', $rows->pluck('id')->all())->orderBy('position')->get();
        $infos = $this->products->stockInfos(array_values($lines->map(fn (stdClass $l) => (string) $l->product_id)->unique()->all()));
        $names = $this->accounts->names(array_values($rows->pluck('created_by')->merge($rows->pluck('decided_by'))->filter()->map(fn ($id) => (string) $id)->unique()->all()));
        $sites = array_column($this->sites->all(), null, 'id');
        $iso = fn (mixed $at) => $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC')->toIso8601ZuluString();

        return array_values($rows->map(fn (stdClass $r) => [
            'id' => (string) $r->id, 'number' => (string) $r->number, 'status' => (string) $r->status,
            'status_label' => DairyRequestStatus::from((string) $r->status)->label(),
            'site' => isset($sites[(string) $r->site_id]) ? "{$sites[(string) $r->site_id]['code']} · {$sites[(string) $r->site_id]['name']}" : '',
            'comment' => $r->comment,
            // Le motif d'un reste non livré dirait au gérant ce qui a été envoyé.
            'reason' => $withDelivered || $r->status !== DairyRequestStatus::Done->value ? $r->reason : null,
            'created_at' => $iso($r->created_at), 'created_by' => $names[(string) $r->created_by] ?? null,
            'decided_at' => $iso($r->decided_at), 'decided_by' => $names[(string) $r->decided_by] ?? null,
            'lines' => array_values($lines->where('request_id', $r->id)->map(fn (stdClass $l) => [
                'product_id' => (string) $l->product_id,
                'product' => isset($infos[(string) $l->product_id]) ? $infos[(string) $l->product_id]->title() : 'Produit inconnu',
                'quantity' => (int) $l->quantity,
            ] + ($withDelivered ? ['delivered' => (int) $l->delivered_quantity] : []))->all()),
        ])->all());
    }
}

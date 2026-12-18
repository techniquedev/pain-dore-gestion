<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Domain\MobileOperator;
use App\Modules\Sales\Domain\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Tickets. Avec sales.sale.view : ceux de ses sites (direction : tous). Sinon, un vendeur
 * ne voit que les siens. Aucun cumul : le chiffre d'affaires est dans SalesFigures.
 */
final class SalesHistory
{
    public const PER_PAGE = 50;

    public function __construct(
        private readonly SalesAccess $access,
        private readonly Authorizer $authorizer,
        private readonly Accounts $accounts,
        private readonly Sites $sites,
    ) {}

    /**
     * Tickets d'un jour de Porto-Novo, du plus récent au plus ancien ; un numéro cherche dans tous les jours.
     *
     * @return array{rows: list<array<string, mixed>>, page: int, last_page: int, total: int}
     */
    public function search(string $userId, string $date, ?string $siteId, ?string $number, int $page): array
    {
        $query = $this->access->visibleSales($userId)->when($siteId !== null, fn (Builder $q) => $q->where('s.site_id', $siteId));
        if ($number !== null && $number !== '') {
            $query->where('s.number', 'ilike', '%'.addcslashes($number, '%_\\').'%');
        } else {
            [$from, $to] = SalesFigures::bounds($date, $date);
            $query->where('s.sold_at', '>=', $from)->where('s.sold_at', '<', $to);
        }
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $lastPage);
        $rows = $query->orderByDesc('s.number')->forPage($page, self::PER_PAGE)->get(self::columns());

        return ['rows' => $this->present($userId, array_values($rows->all())), 'page' => $page, 'last_page' => $lastPage, 'total' => $total];
    }

    /** @return array<string, mixed>|null ticket et ses lignes ; null s'il n'existe pas ou n'est pas visible */
    public function find(string $userId, string $saleId): ?array
    {
        $sale = $this->access->visibleSales($userId)->where('s.id', $saleId)->first(self::columns());
        if ($sale === null) {
            return null;
        }

        return $this->present($userId, [$sale])[0] + [
            'lines' => array_values(DB::table('sale_lines')->where('sale_id', $saleId)->orderBy('position')->get(['name', 'quantity', 'unit_price', 'line_total'])
                ->map(fn (object $l) => ['name' => (string) $l->name, 'quantity' => (int) $l->quantity, 'unit_price' => (int) $l->unit_price, 'line_total' => (int) $l->line_total])->all()),
        ];
    }

    /** @return list<string> */
    private static function columns(): array
    {
        return ['s.*', 'c.cashier_id', 'c.status as session_status'];
    }

    /**
     * @param  list<stdClass>  $sales
     * @return list<array<string, mixed>>
     */
    private function present(string $userId, array $sales): array
    {
        $names = $this->accounts->names(array_values(array_unique(array_filter([...array_column($sales, 'cashier_id'), ...array_column($sales, 'cancelled_by')]))));
        $sites = array_column($this->sites->all(), null, 'id');
        $iso = fn (?string $date) => $date === null ? null : CarbonImmutable::parse($date, 'UTC')->toIso8601ZuluString();

        return array_map(function (stdClass $s) use ($userId, $names, $sites, $iso) {
            $block = $this->cancelBlock($userId, $s);

            return [
                'id' => (string) $s->id,
                'number' => (string) $s->number,
                'status' => (string) $s->status,
                'sold_at' => $iso((string) $s->sold_at),
                'site' => isset($sites[$s->site_id]) ? "{$sites[$s->site_id]['code']} · {$sites[$s->site_id]['name']}" : '',
                'site_address' => $sites[$s->site_id]['address'] ?? null,
                'cashier' => $names[(string) $s->cashier_id] ?? null,
                'total_amount' => (int) $s->total_amount,
                'payment' => PaymentMethod::from((string) $s->payment_method)->label(),
                'cash_received' => $s->cash_received === null ? null : (int) $s->cash_received,
                'cash_change' => $s->cash_change === null ? null : (int) $s->cash_change,
                'mobile_operator' => $s->mobile_operator === null ? null : MobileOperator::from((string) $s->mobile_operator)->label(),
                'mobile_reference' => $s->mobile_reference,
                'cancelled_at' => $iso($s->cancelled_at),
                'cancelled_by' => $names[(string) $s->cancelled_by] ?? null,
                'cancel_reason' => $s->cancel_reason,
                'can_cancel' => $block === null,
                'cancel_block' => $block,
            ];
        }, $sales);
    }

    /** Pourquoi l'utilisateur ne peut pas annuler ce ticket ; null s'il le peut. Mêmes règles que CancelSale. */
    private function cancelBlock(string $userId, stdClass $sale): ?string
    {
        return match (true) {
            $sale->status !== 'completed' => 'Ticket déjà annulé.',
            ! $this->authorizer->allows($userId, Permissions::SALE_CANCEL, (string) $sale->site_id) => 'Annulation réservée au gérant du site et à la direction.',
            $sale->session_status === 'blocked' => 'Caisse bloquée : annulation impossible.',
            $sale->session_status !== 'open' => 'Caisse clôturée : annulation impossible.',
            default => null,
        };
    }
}

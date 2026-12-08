<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\CashBook;
use App\Modules\Shared\Application\Contracts\SalesStock;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Annulation d'un ticket par la direction ou le gérant du site, avec un motif (RG-08).
 * Le ticket reste, marqué annulé ; ses articles reviennent dans leurs lots. Possible tant
 * que la caisse est ouverte : une clôture ne change plus.
 */
final class CancelSale
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly SalesStock $stock,
        private readonly CashBook $book,
    ) {}

    /** @return string numéro du ticket */
    public function handle(string $actorId, string $saleId, string $reason): string
    {
        $found = DB::table('sales')->where('id', $saleId)->first(['site_id', 'session_id']) ?? throw new BusinessRuleViolation('Ticket introuvable.');
        $siteId = (string) $found->site_id;
        $this->authorizer->ensure($actorId, Permissions::SALE_CANCEL, $siteId);
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleViolation('Le motif d’annulation est obligatoire.');
        }

        return Transaction::run(function () use ($actorId, $saleId, $siteId, $found, $reason) {
            $this->book->lockOpen((string) $found->session_id, 'La caisse de ce ticket est clôturée : il ne peut plus être annulé.');
            $sale = DB::table('sales')->where('id', $saleId)->lockForUpdate()->first();
            if ($sale === null || $sale->status !== 'completed') {
                throw new BusinessRuleViolation('Ce ticket est déjà annulé.');
            }
            $version = (int) $sale->version + 1;
            $values = [
                'status' => 'cancelled', 'cancelled_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'cancelled_by' => $actorId, 'cancel_reason' => $reason,
            ];
            DB::table('sales')->where('id', $saleId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
            $this->stock->restore($actorId, Permissions::SALE_CANCEL, "Annulation {$sale->number}", ['type' => CashBook::SALE, 'id' => $saleId]);
            $this->book->trace($actorId, 'sales.sale.cancelled', 'sales', $saleId, $version, $siteId, ['status' => 'completed'], $values);

            return (string) $sale->number;
        });
    }
}

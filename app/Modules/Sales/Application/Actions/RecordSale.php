<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\CashBook;
use App\Modules\Sales\Application\Payment;
use App\Modules\Sales\Domain\PaymentMethod;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductPrices;
use App\Modules\Shared\Application\Contracts\SalesStock;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Money;
use Illuminate\Support\Facades\DB;

/**
 * Vente au comptoir (US-10, US-29), dans la session ouverte du vendeur.
 * Le prix détail vient du Catalogue et se fige sur le ticket. Le stock du site baisse
 * dans la même transaction, dans l'emplacement de chaque produit : sans stock suffisant, aucune vente.
 */
final class RecordSale
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly ProductLookup $products,
        private readonly ProductPrices $prices,
        private readonly SalesStock $stock,
        private readonly CodeGenerator $codes,
        private readonly CashBook $book,
    ) {}

    /**
     * @param  string  $requestId  identifiant du panier : le renvoyer rend la même vente
     * @param  array<string, int>  $quantities  produit => pièces
     * @param  int  $expectedTotal  total annoncé au client ; refus si un prix a changé depuis
     * @return array{id: string, number: string}
     */
    public function handle(string $actorId, string $requestId, array $quantities, Payment $payment, int $expectedTotal): array
    {
        $this->codes->ensureAvailable();
        if ($quantities === []) {
            throw new BusinessRuleViolation('Le panier est vide.');
        }

        return Transaction::run(function () use ($actorId, $requestId, $quantities, $payment, $expectedTotal) {
            $session = $this->book->lockMine($actorId);
            $siteId = (string) $session->site_id;
            $this->authorizer->ensure($actorId, Permissions::SALE_CREATE, $siteId);
            if (($existing = $this->alreadyRecorded($actorId, $requestId, $quantities)) !== null) {
                return $existing;
            }

            $lines = $this->lines($quantities);
            $total = array_sum(array_column($lines, 'line_total'));
            if ($total !== $expectedTotal) {
                throw new BusinessRuleViolation('Un prix a changé : nouveau total '.Money::fcfa($total)->format().'. Vérifier le panier, puis encaisser.');
            }
            if ($payment->method === PaymentMethod::Cash && (int) $payment->received < $total) {
                throw new BusinessRuleViolation('Montant reçu insuffisant : il manque '.Money::fcfa($total - (int) $payment->received)->format().'.');
            }

            // Le verrou de la séquence, pris avant ceux du stock, sérialise aussi le contrôle de la référence.
            $number = $this->codes->ticket();
            $this->ensureReferenceUnused($payment);

            $id = Id::generate();
            $values = [
                'number' => $number, 'session_id' => (string) $session->id, 'status' => 'completed',
                'sold_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'total_amount' => $total, 'payment_method' => $payment->method->value,
                'cash_received' => $payment->received, 'cash_change' => $payment->received === null ? null : $payment->received - $total,
                'mobile_operator' => $payment->operator?->value, 'mobile_reference' => $payment->reference,
            ];
            $common = $this->book->common($actorId);
            DB::table('sales')->insert($values + ['id' => $id, 'request_id' => $requestId, 'site_id' => $siteId] + $common);
            DB::table('sale_lines')->insert(array_map(fn (array $l) => $l + ['id' => Id::generate(), 'sale_id' => $id] + $common, $lines));

            $this->stock->sell($actorId, Permissions::SALE_CREATE, $siteId, $quantities, "Vente {$number}", ['type' => CashBook::SALE, 'id' => $id]);
            $this->book->trace($actorId, 'sales.sale.recorded', 'sales', $id, 1, $siteId, null, $values + ['lines' => $lines]);

            return ['id' => $id, 'number' => $number];
        });
    }

    /**
     * Même panier renvoyé (double clic, réponse perdue) : la vente déjà enregistrée.
     *
     * @param  array<string, int>  $quantities
     * @return array{id: string, number: string}|null
     */
    private function alreadyRecorded(string $actorId, string $requestId, array $quantities): ?array
    {
        $sale = DB::table('sales')->where('request_id', $requestId)->where('created_by', $actorId)->first(['id', 'number']);
        if ($sale === null) {
            return null;
        }
        $sold = DB::table('sale_lines')->where('sale_id', $sale->id)->pluck('quantity', 'product_id')->map(fn ($q) => (int) $q)->all();
        if ($sold != $quantities) {
            throw new BusinessRuleViolation("Le panier précédent est déjà enregistré (ticket {$sale->number}) : recharger la page avant une nouvelle vente.");
        }

        return ['id' => (string) $sale->id, 'number' => (string) $sale->number];
    }

    /**
     * @param  array<string, int>  $quantities
     * @return list<array{product_id: string, position: int, name: string, quantity: int, unit_price: int, line_total: int}>
     */
    private function lines(array $quantities): array
    {
        $infos = $this->products->stockInfos(array_map(strval(...), array_keys($quantities)));
        $prices = $this->prices->retail();
        $lines = [];
        foreach ($quantities as $productId => $quantity) {
            $info = $infos[$productId] ?? null;
            if ($info === null || ! $info->isActive || $info->type !== 'finished') {
                throw new BusinessRuleViolation('Un article du panier n’est plus en vente : recharger la page.');
            }
            $price = $prices[$productId] ?? 0;
            if ($price <= 0) {
                throw new BusinessRuleViolation("{$info->title()} n’a pas de prix détail : la Direction doit le fixer avant la vente.");
            }
            if ($quantity <= 0) {
                throw new BusinessRuleViolation("{$info->title()} : quantité invalide.");
            }
            $lines[] = [
                'product_id' => $info->id, 'position' => count($lines) + 1, 'name' => $info->title(),
                'quantity' => $quantity, 'unit_price' => $price, 'line_total' => Money::fcfa($price)->multiply($quantity)->amount,
            ];
        }

        return $lines;
    }

    private function ensureReferenceUnused(Payment $payment): void
    {
        if ($payment->method !== PaymentMethod::MobileMoney) {
            return;
        }
        if ($payment->operator === null || (string) $payment->reference === '') {
            throw new BusinessRuleViolation('L’opérateur et la référence de la transaction Mobile Money sont obligatoires.');
        }
        $used = DB::table('sales')->where('mobile_operator', $payment->operator->value)->where('mobile_reference', $payment->reference)
            ->where('status', 'completed')->value('number');
        if ($used !== null) {
            throw new BusinessRuleViolation("La référence {$payment->reference} a déjà payé un autre ticket : vérifier le message de l’opérateur.");
        }
    }
}

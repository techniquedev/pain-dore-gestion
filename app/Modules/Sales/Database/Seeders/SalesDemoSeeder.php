<?php

declare(strict_types=1);

namespace App\Modules\Sales\Database\Seeders;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Application\Actions\StockShelf;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Sales\Application\Actions\CancelSale;
use App\Modules\Sales\Application\Actions\OpenCashSession;
use App\Modules\Sales\Application\Actions\RecordSale;
use App\Modules\Sales\Application\Payment;
use App\Modules\Sales\Domain\MobileOperator;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductPrices;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Caisse de SITE-01, jouée par les Actions : mise en rayon depuis le stock de produits
 * finis, une session ouverte, quatre ventes dont une en Mobile Money et une annulée par
 * le gérant. Idempotent : rien n'est créé s'il existe une session.
 */
final class SalesDemoSeeder extends Seeder
{
    /** Mise en rayon, en pièces. */
    private const SHELF = ['PF-0001' => 120, 'PF-0002' => 80, 'PF-0004' => 40, 'PF-0011' => 48];

    /** @var array<string, string> */
    private array $skus = [];

    public function __construct(
        private readonly Accounts $accounts,
        private readonly Sites $sites,
        private readonly ProductLookup $products,
        private readonly ProductPrices $prices,
        private readonly StockShelf $shelf,
        private readonly OpenCashSession $open,
        private readonly RecordSale $sell,
        private readonly CancelSale $cancel,
    ) {}

    public function run(): void
    {
        $director = $this->accounts->idByEmail('directeur@paindore.demo');
        $manager = $this->accounts->idByEmail('gerant.site1@paindore.demo');
        $cashier = $this->accounts->idByEmail('caissiere.site1@paindore.demo');
        $site = $this->sites->findByCode('SITE-01');
        if ($director === null || $manager === null || $cashier === null || $site === null || DB::table('cash_sessions')->exists()) {
            return;
        }
        $this->skus = array_column($this->products->finishedProducts(), 'id', 'sku');
        $warehouses = DB::table('warehouses')->where('site_id', $site['id'])->pluck('id', 'code');

        DB::transaction(function () use ($director, $manager, $cashier, $warehouses) {
            $this->shelve($director, (string) $warehouses['SITE-01-E07'], (string) $warehouses['SITE-01-E08']);
            $this->open->handle($cashier, (string) $warehouses['SITE-01-E08'], 20000);

            $this->sale($cashier, ['PF-0001' => 4, 'PF-0011' => 2], fn () => Payment::cash(2000));
            $this->sale($cashier, ['PF-0002' => 10, 'PF-0004' => 2], fn (int $total) => Payment::cash($total));
            $this->sale($cashier, ['PF-0011' => 12, 'PF-0001' => 10], fn () => Payment::mobile(MobileOperator::Mtn, 'DEMO-0001'));
            $mistake = $this->sale($cashier, ['PF-0001' => 20], fn () => Payment::cash(5000));
            $this->cancel->handle($manager, $mistake, 'Erreur de quantité : 2 pains demandés, 20 saisis (démonstration)');
        });
    }

    private function shelve(string $actor, string $from, string $to): void
    {
        $this->shelf->handle($actor, $from, $to, array_map(
            fn (string $sku, int $quantity) => new DeliveryLine($this->skus[$sku], (string) $quantity), array_keys(self::SHELF), array_values(self::SHELF),
        ));
    }

    /**
     * @param  array<string, int>  $cart  sku => pièces
     * @param  callable(int): Payment  $payment  reçoit le total
     */
    private function sale(string $cashier, array $cart, callable $payment): string
    {
        $prices = $this->prices->retail();
        $quantities = [];
        $total = 0;
        foreach ($cart as $sku => $quantity) {
            $quantities[$this->skus[$sku]] = $quantity;
            $total += $prices[$this->skus[$sku]] * $quantity;
        }

        return $this->sell->handle($cashier, Id::generate(), $quantities, $payment($total), $total)['id'];
    }
}

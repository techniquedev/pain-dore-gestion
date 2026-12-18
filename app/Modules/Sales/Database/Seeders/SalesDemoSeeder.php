<?php

declare(strict_types=1);

namespace App\Modules\Sales\Database\Seeders;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Application\Actions\StockShelf;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Sales\Application\Actions\CancelSale;
use App\Modules\Sales\Application\Actions\CloseCashSession;
use App\Modules\Sales\Application\Actions\ConfirmHandover;
use App\Modules\Sales\Application\Actions\ConfirmRemittance;
use App\Modules\Sales\Application\Actions\DeclareHandover;
use App\Modules\Sales\Application\Actions\ExplainCashBlock;
use App\Modules\Sales\Application\Actions\OpenCashSession;
use App\Modules\Sales\Application\Actions\RecordSale;
use App\Modules\Sales\Application\Actions\RemitToDirection;
use App\Modules\Sales\Application\Payment;
use App\Modules\Sales\Domain\BlockReason;
use App\Modules\Sales\Domain\CashCount;
use App\Modules\Sales\Domain\MobileOperator;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductPrices;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Caisse de SITE-01, jouée par les Actions : mise en rayon depuis le magasin général (pains en
 * Boulangerie-Pâtisserie, pain découpé en Alimentation générale ; les yaourts sont déjà en Produits laitiers, où
 * la production les range), ventes des trois emplacements sur les mêmes tickets, puis la remise des recettes (décisions du 10/12/2026) :
 * - CS 1 : remise, reçue juste par le gérant, versée à la direction, reçue juste ;
 * - CS 2 : remise, reçue avec 500 F de manquant par le gérant (alerte), versée, à confirmer par la direction ;
 * - CS 3 : remise, à confirmer par le gérant et par la direction ;
 * - CS 4 : remise reçue juste par la direction elle-même, que le gérant peut encore confirmer ; pas à verser ;
 * - CS 5 : session ouverte, quatre ventes dont une en Mobile Money et une annulée par le gérant.
 * SITE-03, sans gérant : la recette de sa caissière est à confirmer par la direction seule.
 * SITE-02 : le boutiquier a vendu des croissants de l'atelier du site ; caisse clôturée, remise à confirmer par le gérant.
 * Puis la caissière de SITE-02 a mal saisi son comptage : caisse bloquée, expliquée, à débloquer par le contrôleur du site.
 * Idempotent : rien n'est créé s'il existe une session.
 */
final class SalesDemoSeeder extends Seeder
{
    /** Mise en rayon depuis le magasin général, en pièces : emplacement d'arrivée => produits. */
    private const SHELF = ['bakery_pastry' => ['PF-0001' => 120, 'PF-0002' => 80], 'grocery' => ['PF-0004' => 40]];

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
        private readonly CloseCashSession $close,
        private readonly ExplainCashBlock $explain,
        private readonly DeclareHandover $declare,
        private readonly ConfirmHandover $confirm,
        private readonly RemitToDirection $remit,
        private readonly ConfirmRemittance $confirmRemittance,
    ) {}

    public function run(): void
    {
        $director = $this->accounts->idByEmail('directeur@paindore.demo');
        $manager = $this->accounts->idByEmail('gerant.site1@paindore.demo');
        $cashier = $this->accounts->idByEmail('caissiere.site1@paindore.demo');
        $cashier3 = $this->accounts->idByEmail('caissiere.site3@paindore.demo');
        $shopkeeper = $this->accounts->idByEmail('boutiquier@paindore.demo');
        $cashier2 = $this->accounts->idByEmail('caissiere@paindore.demo');
        $site = $this->sites->findByCode('SITE-01');
        if ($director === null || $manager === null || $cashier === null || $cashier3 === null || $shopkeeper === null || $cashier2 === null || $site === null || DB::table('cash_sessions')->exists()) {
            return;
        }
        $this->skus = array_column($this->products->finishedProducts(), 'id', 'sku');

        DB::transaction(function () use ($director, $manager, $cashier, $cashier2, $cashier3, $shopkeeper, $site) {
            $this->shelve($director);

            $first = $this->closedSession($cashier, $site['id'], ['PF-0001' => 6, 'PF-0002' => 4]);
            $this->confirm->handle($manager, $this->declared($cashier, $first), $this->handed($first));
            $this->remit->handle($manager, $site['id']);
            $this->confirmRemittance->handle($director, (string) DB::table('cash_remittances')->value('id'), $this->handed($first));

            $second = $this->closedSession($cashier, $site['id'], ['PF-0002' => 6, 'PF-0011' => 3]);
            $this->confirm->handle($manager, $this->declared($cashier, $second), $this->handed($second) - 500);
            $this->remit->handle($manager, $site['id']);

            $this->declared($cashier, $this->closedSession($cashier, $site['id'], ['PF-0001' => 5]));

            $fourth = $this->closedSession($cashier, $site['id'], ['PF-0002' => 3]);
            $this->confirm->handle($director, $this->declared($cashier, $fourth), $this->handed($fourth));

            // SITE-03 n'a pas de gérant : la direction reçoit elle-même. Fond seul, aucune vente.
            $this->open->handle($cashier3, (string) ($this->sites->findByCode('SITE-03')['id'] ?? ''), 10000);
            $this->close->handle($cashier3, CashCount::of([10000 => 1]));
            $this->declare->handle($cashier3, (string) DB::table('cash_sessions')->where('cashier_id', $cashier3)->value('id'), 0);

            $this->declared($shopkeeper, $this->closedSession($shopkeeper, (string) ($this->sites->findByCode('SITE-02')['id'] ?? ''), ['PF-0005' => 12]));

            $this->blockedSession($cashier2, (string) ($this->sites->findByCode('SITE-02')['id'] ?? ''));

            $this->open->handle($cashier, $site['id'], 20000);

            // Un même ticket pour les trois emplacements.
            $this->sale($cashier, ['PF-0001' => 4, 'PF-0004' => 1, 'PF-0011' => 2], fn () => Payment::cash(2000));
            $this->sale($cashier, ['PF-0002' => 10, 'PF-0004' => 2], fn (int $total) => Payment::cash($total));
            $this->sale($cashier, ['PF-0011' => 12, 'PF-0001' => 10], fn () => Payment::mobile(MobileOperator::Mtn, 'DEMO-0001'));
            $mistake = $this->sale($cashier, ['PF-0001' => 20], fn () => Payment::cash(5000));
            $this->cancel->handle($manager, $mistake, 'Erreur de quantité : 2 pains demandés, 20 saisis (démonstration)');
        });
    }

    /**
     * Session ouverte, vendue en espèces et clôturée juste par la personne qui tient la caisse. Rend son identifiant.
     *
     * @param  array<string, int>  $cart
     */
    private function closedSession(string $cashier, string $siteId, array $cart): string
    {
        $this->open->handle($cashier, $siteId, 20000);
        $this->sale($cashier, $cart, fn (int $total) => Payment::cash($total));
        $session = DB::table('cash_sessions')->where('cashier_id', $cashier)->where('status', 'open')->sole(['id', 'opening_amount']);
        $cash = (int) DB::table('sales')->where('session_id', $session->id)->where('status', 'completed')->sum('total_amount');
        $this->close->handle($cashier, $this->count((int) $session->opening_amount + $cash));

        return (string) $session->id;
    }

    /** Deux croissants vendus (attendu : 20 700), mais un seul billet de 10 000 saisi au lieu de deux : 10 700 comptés. */
    private function blockedSession(string $cashier, string $siteId): void
    {
        $this->open->handle($cashier, $siteId, 20000);
        $this->sale($cashier, ['PF-0005' => 2], fn (int $total) => Payment::cash($total));
        $session = DB::table('cash_sessions')->where('cashier_id', $cashier)->where('status', 'open')->sole(['id', 'opening_amount']);
        $cash = (int) DB::table('sales')->where('session_id', $session->id)->sum('total_amount');
        $this->close->handle($cashier, $this->count((int) $session->opening_amount + $cash - 10000));
        $this->explain->handle($cashier, (string) $session->id, BlockReason::Typing, 'J’ai saisi un billet de 10 000 au lieu de deux (démonstration).');
    }

    /** Le vendeur laisse le fond de 20 000 dans le tiroir et remet le reste. Rend l'identifiant de la remise. */
    private function declared(string $cashier, string $session): string
    {
        $this->declare->handle($cashier, $session, 20000);

        return (string) DB::table('cash_handovers')->where('session_id', $session)->value('id');
    }

    private function handed(string $session): int
    {
        return (int) DB::table('cash_handovers')->where('session_id', $session)->value('declared_amount');
    }

    /** Coupures d'un montant, des plus grandes aux plus petites. */
    private function count(int $amount): CashCount
    {
        $pieces = [];
        foreach (CashCount::DENOMINATIONS as $denomination) {
            $pieces[$denomination] = intdiv($amount, $denomination);
            $amount %= $denomination;
        }

        return CashCount::of($pieces);
    }

    private function shelve(string $actor): void
    {
        $lines = [];
        foreach (self::SHELF as $location => $pieces) {
            foreach ($pieces as $sku => $quantity) {
                $lines[] = new DeliveryLine($this->skus[$sku], (string) $quantity, location: $location);
            }
        }
        $this->shelf->handle($actor, $lines);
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

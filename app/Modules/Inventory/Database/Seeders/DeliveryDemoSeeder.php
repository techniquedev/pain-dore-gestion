<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Database\Seeders;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Application\Actions\CreateDelivery;
use App\Modules\Inventory\Application\Actions\ReceiveDelivery;
use App\Modules\Inventory\Application\Actions\SendDelivery;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\Data\ReceptionData;
use App\Modules\Inventory\Application\Data\ReceptionLine;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Bons de livraison de démonstration, créés par les Actions avec les comptes de
 * démonstration (audit, mouvements et alerte réels) :
 * - un bon réceptionné à SITE-03 avec un écart et des abîmés : alerte ouverte ;
 * - un bon « En cours de livraison » vers SITE-02, à réceptionner par agent.site2.
 * Idempotent : le bon de SITE-03 n'est créé que sur une base sans bon ; celui de
 * SITE-02 est recréé s'il n'y en a plus aucun en attente de réception.
 */
final class DeliveryDemoSeeder extends Seeder
{
    public const FROM = 'SITE-01-E07';

    public function __construct(
        private readonly Accounts $accounts,
        private readonly Sites $sites,
        private readonly ProductLookup $products,
        private readonly DeliveryRules $rules,
        private readonly CreateDelivery $create,
        private readonly SendDelivery $send,
        private readonly ReceiveDelivery $receive,
    ) {}

    public function run(): void
    {
        $director = $this->accounts->idByEmail('directeur@paindore.demo');
        $storekeeper = $this->accounts->idByEmail('magasinier.central@paindore.demo');
        $agent = $this->accounts->idByEmail('agent.site3@paindore.demo');
        if ($director === null || $storekeeper === null || $agent === null) {
            return;
        }

        DB::transaction(function () use ($director, $storekeeper, $agent) {
            if (! DB::table('stock_transfers')->exists()) {
                $this->receivedAtSite3($director, $storekeeper, $agent);
            }
            $site2 = $this->sites->findByCode('SITE-02')['id'] ?? null;
            if ($site2 !== null && ! DB::table('stock_transfers')->where('to_site_id', $site2)->where('status', DeliveryStatus::Sent->value)->exists()) {
                $this->sent($director, $storekeeper, 'SITE-02', 'SITE-02-E07', ['PF-0001' => '80', 'PF-0002' => '50', 'PF-0004' => '20']);
            }
        });
    }

    private function receivedAtSite3(string $director, string $storekeeper, string $agent): void
    {
        $received = $this->sent($director, $storekeeper, 'SITE-03', 'SITE-03-E07', ['PF-0001' => '60', 'PF-0002' => '40', 'PF-0003' => '30']);
        // Reçu / dont abîmés : 60 - 55 = 5 d'écart sur PF-0001, 2 abîmés sur PF-0002.
        $entries = [['55', '0'], ['40', '2'], ['30', '0']];
        $lines = [];
        foreach ($this->rules->lines($received) as $i => $line) {
            [$quantity, $damaged] = $entries[$i];
            $lines[(string) $line->id] = new ReceptionLine($quantity, $damaged, $damaged === '0' ? null : 'Écrasés pendant le transport',
                'LOT-'.now('UTC')->format('dm'), now('UTC')->addDays(3)->format('Y-m-d'));
        }
        $this->receive->handle($agent, $received, new ReceptionData('Livreur (démo)', now('UTC'), $lines, 'BZ 1234 RB', 'Un bac ouvert à l’arrivée.'));
    }

    /** @param array<string, string> $quantities sku => quantité demandée et envoyée */
    private function sent(string $director, string $storekeeper, string $site, string $to, array $quantities): string
    {
        $skus = array_column($this->products->finishedProducts(), 'id', 'sku');
        $warehouses = DB::table('warehouses')->whereIn('code', [self::FROM, $to])->pluck('id', 'code');
        $lines = [];
        foreach ($quantities as $sku => $quantity) {
            $lines[] = new DeliveryLine($skus[$sku], $quantity);
        }
        $id = $this->create->handle($director, $this->sites->findByCode($site)['id'] ?? '', (string) $warehouses[self::FROM], (string) $warehouses[$to], $lines)['id'];
        $this->send->handle($storekeeper, $id);

        return $id;
    }
}

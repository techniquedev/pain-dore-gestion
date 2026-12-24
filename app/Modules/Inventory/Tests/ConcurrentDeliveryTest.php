<?php

declare(strict_types=1);

use App\Modules\Inventory\Application\Actions\CancelDelivery;
use App\Modules\Inventory\Application\Actions\ReceiveDelivery;
use App\Modules\Inventory\Application\Data\ReceptionData;
use App\Modules\Inventory\Application\Data\ReceptionLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Race;

/*
 * Isolation des bons de livraison : réceptions et annulation jouées au même instant par plusieurs processus.
 * Le bon BL-…-0002 de la démo est parti vers SITE-02 et attend sa réception.
 */

uses(DatabaseTruncation::class)->group('concurrency');

beforeEach(function () {
    $this->seed(DemoSeeder::class);
});

afterEach(fn () => Race::cleanUp());

function concurrentDeliveryUser(string $name): string
{
    return (string) DB::table('users')->where('email', "{$name}@paindore.demo")->value('id');
}

/** Réception conforme du bon en cours : tout est reçu, lots repris de l'envoi. */
function concurrentDeliveryReceive(string $delivery): void
{
    $lines = DB::table('stock_transfer_lines')->where('transfer_id', $delivery)->get()
        ->mapWithKeys(fn ($l) => [(string) $l->id => new ReceptionLine((string) $l->sent_quantity, '0', null, $l->lot_number, $l->expires_on)])->all();
    app(ReceiveDelivery::class)->handle(concurrentDeliveryUser('agent.site2'), $delivery, new ReceptionData('Koffi', now('UTC'), $lines));
}

it('ne réceptionne un bon qu’une fois quand le site valide plusieurs fois', function () {
    $delivery = (string) DB::table('stock_transfers')->where('status', 'sent')->value('id');

    $counts = Race::run(4, fn () => concurrentDeliveryReceive($delivery));

    expect($counts)->toBe(['ok' => 1, 'refused' => 3])
        ->and(DB::table('stock_movements')->where('reference_id', $delivery)->where('type', 'transfer_in')->count())
        ->toBe(DB::table('stock_transfer_lines')->where('transfer_id', $delivery)->count())
        ->and(Artisan::call('inventory:verify'))->toBe(0);
});

it('laisse gagner la réception ou l’annulation, jamais les deux', function () {
    $delivery = (string) DB::table('stock_transfers')->where('status', 'sent')->value('id');
    $before = (float) DB::table('stock_levels')->sum('quantity');
    $inTransit = (float) DB::table('stock_transfer_lines')->where('transfer_id', $delivery)->sum('sent_quantity');

    $counts = Race::run(4, fn (int $n) => $n % 2 === 0
        ? concurrentDeliveryReceive($delivery)
        : app(CancelDelivery::class)->handle(concurrentDeliveryUser('directeur'), $delivery, 'Camion en panne'));

    $status = DB::table('stock_transfers')->where('id', $delivery)->value('status');
    expect($counts)->toBe(['ok' => 1, 'refused' => 3])
        ->and($status)->toBeIn(['received', 'cancelled'])
        // Parti en transit à l'envoi, le stock revient une seule fois : au site ou au départ.
        ->and((float) DB::table('stock_levels')->sum('quantity'))->toEqualWithDelta($before + $inTransit, 0.0005)
        ->and(Artisan::call('inventory:verify'))->toBe(0);
});

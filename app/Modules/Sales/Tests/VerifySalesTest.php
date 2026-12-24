<?php

declare(strict_types=1);

use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/*
 * sales:verify : la démo complète est cohérente, et chaque contrôle attrape la donnée qu'il vise.
 * Les données sont corrompues à la main, comme le ferait une écriture hors Action.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DemoSeeder::class);
});

it('trouve la caisse de la démo cohérente', function () {
    $this->artisan('sales:verify')->assertSuccessful()
        ->expectsOutputToContain('Caisse cohérente');
});

it('signale chaque incohérence entre tables, avec le numéro de la pièce', function (Closure $corrupt, string $label) {
    Log::spy();
    $number = $corrupt();

    expect(Artisan::call('sales:verify'))->toBe(1)
        ->and(Artisan::output())->toContain($label)->toContain($number);
    Log::shouldHaveReceived('critical')->once();
})->with([
    'total du ticket' => [function () {
        $sale = DB::table('sales')->where('status', 'completed')->where('payment_method', 'cash')->orderBy('number')->first();
        DB::table('sales')->where('id', $sale->id)->update(['total_amount' => $sale->total_amount + 50, 'cash_received' => $sale->cash_received + 50]);

        return $sale->number;
    }, 'Ticket dont le total diffère de ses lignes'],
    'sortie de stock manquante' => [function () {
        $sale = DB::table('sales')->where('status', 'completed')->orderBy('number')->first();
        DB::table('stock_movements')->where('reference_type', 'sale')->where('reference_id', $sale->id)->delete();

        return $sale->number;
    }, 'Ticket dont les sorties de stock diffèrent'],
    'ticket annulé sans retour en stock' => [function () {
        $sale = DB::table('sales')->where('status', 'cancelled')->orderBy('number')->first();
        DB::table('stock_movements')->where('reference_type', 'sale')->where('reference_id', $sale->id)->where('type', 'in')->delete();

        return $sale->number;
    }, 'Ticket dont les sorties de stock diffèrent'],
    'totaux de la session' => [function () {
        $session = DB::table('cash_sessions')->where('status', 'closed')->orderBy('number')->first();
        DB::table('cash_sessions')->where('id', $session->id)->update([
            'cash_total' => $session->cash_total + 100, 'expected_amount' => $session->expected_amount + 100, 'gap_amount' => $session->gap_amount - 100,
        ]);

        return $session->number;
    }, 'Session clôturée dont les totaux diffèrent'],
    'session ouverte comptée' => [function () {
        $session = DB::table('cash_sessions')->where('status', 'open')->orderBy('number')->first();
        DB::table('cash_sessions')->where('id', $session->id)->update(['counted_amount' => 1000]);

        return $session->number;
    }, 'Session ouverte qui porte déjà des montants'],
    'montant annoncé d’une remise' => [function () {
        $h = DB::table('cash_handovers')->whereNull('remittance_id')->orderBy('number')->first();
        DB::table('cash_handovers')->where('id', $h->id)->update(['declared_amount' => $h->declared_amount - 500]
            + ($h->received_amount === null ? [] : ['gap_amount' => $h->gap_amount + 500])
            + ($h->direction_amount === null ? [] : ['direction_gap' => $h->direction_gap + 500]));

        return $h->number;
    }, 'Remise dont le montant annoncé diffère'],
    'montant d’un versement' => [function () {
        $r = DB::table('cash_remittances')->orderBy('number')->first();
        DB::table('cash_remittances')->where('id', $r->id)->update(['declared_amount' => $r->declared_amount + 1000]
            + ($r->received_amount === null ? [] : ['gap_amount' => $r->gap_amount - 1000]));

        return $r->number;
    }, 'Versement dont le montant diffère'],
]);

it('laisse à PostgreSQL les contrôles d’une même ligne', function (string $table, array $values) {
    $id = DB::table($table)->where('status', 'confirmed')->orWhere('status', 'closed')->orderBy('id')->value('id');

    expect(fn () => DB::table($table)->where('id', $id)->update($values))->toThrow(QueryException::class, 'chk_');
})->with([
    'écart de session' => ['cash_sessions', ['gap_amount' => 1]],
    'écart de remise' => ['cash_handovers', ['gap_amount' => 123456]],
    'écart de versement' => ['cash_remittances', ['gap_amount' => 123456]],
]);

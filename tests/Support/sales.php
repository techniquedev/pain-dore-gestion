<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Sales\Application\Actions\OpenCashSession;
use App\Modules\Sales\Application\Actions\RecordSale;
use App\Modules\Sales\Application\Payment;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/* Fonctions communes aux tests de la caisse, de la remise des recettes et de la mise en rayon. */

function saleUser(string $name): string
{
    return (string) DB::table('users')->where('email', "{$name}@paindore.demo")->value('id');
}

function saleAs(string $name): void
{
    test()->actingAs(User::query()->findOrFail(saleUser($name)));
}

function saleSku(string $sku): string
{
    return (string) DB::table('products')->where('sku', $sku)->value('id');
}

/** Site d'une caisse ; SITE-02 par défaut. */
function saleSite(string $code = 'SITE-02'): string
{
    return (string) DB::table('sites')->where('code', $code)->value('id');
}

/** Emplacement d'un site ; par défaut Boulangerie-Pâtisserie de SITE-02. */
function shelf(string $code = 'SITE-02-E01'): string
{
    return (string) DB::table('warehouses')->where('code', $code)->value('id');
}

/** @param list<array{0: string, 1: string, 2: string}> $lots numéro, date limite, quantité */
function shelve(string $sku, string $quantity, array $lots = [], string $location = 'SITE-02-E01'): void
{
    app(RecordStockMovement::class)->handle(saleUser('directeur'), [new MovementLine(shelf($location), saleSku($sku), MovementType::In, $quantity,
        lots: array_map(fn (array $l) => ['lot_number' => $l[0], 'expires_on' => $l[1], 'quantity' => $l[2]], $lots))]);
}

function openRegister(string $name = 'caissiere', int $amount = 10000): void
{
    app(OpenCashSession::class)->handle(saleUser($name), saleSite(), $amount);
}

/** Vente en espèces, compte juste, par l'Action. */
function sellCash(string $sku, int $quantity, int $total, string $name = 'caissiere'): string
{
    return app(RecordSale::class)->handle(saleUser($name), Id::generate(), [saleSku($sku) => $quantity], Payment::cash($total), $total)['id'];
}

/** @param array<string, mixed> $override */
function postSale(string $sku, int $quantity, int $total, array $override = []): TestResponse
{
    return test()->post('/shop/sales', $override + [
        'request_id' => Id::generate(), 'lines' => [['product_id' => saleSku($sku), 'quantity' => $quantity]],
        'total' => $total, 'method' => 'cash', 'received' => $total,
    ]);
}

function inDays(int $days): string
{
    return now('Africa/Porto-Novo')->addDays($days)->format('Y-m-d');
}

/** @return array<string, string> lot => reste */
function shelfLots(): array
{
    return DB::table('stock_lots')->where('warehouse_id', shelf())->orderBy('lot_number')->pluck('quantity', 'lot_number')->all();
}

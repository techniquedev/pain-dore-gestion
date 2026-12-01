<?php

declare(strict_types=1);

use App\Modules\Catalog\Domain\RecipeCost;
use App\Modules\Shared\Domain\Decimal;

it('convertit chaque ligne en unités d’achat et somme les coûts', function () {
    $batch = RecipeCost::batchCost([
        ['quantity' => '1', 'unit_factor' => '50000', 'purchase_factor' => '50000', 'reference_cost' => 28500],   // 1 sac de 50 kg
        ['quantity' => '0.5', 'unit_factor' => '1000', 'purchase_factor' => '5000', 'reference_cost' => 9000],    // 0,5 kg, carton de 5 kg
        ['quantity' => '30', 'unit_factor' => '1', 'purchase_factor' => '30', 'reference_cost' => 3600],          // 30 œufs, plateau de 30
    ]);

    expect(Decimal::toInt((string) $batch))->toBe(28500 + 900 + 3600)
        ->and(RecipeCost::perPiece((string) $batch, '150'))->toBe(220);
});

it('rend null si une matière n’a pas de coût de référence', function () {
    expect(RecipeCost::batchCost([['quantity' => '1', 'unit_factor' => '1000', 'purchase_factor' => '1000', 'reference_cost' => null]]))->toBeNull();
});

it('déduit pièces et coût du grammage pour une recette EPS (RG-01)', function () {
    expect(RecipeCost::epsCount('80000'))->toBe('547.95')
        ->and(RecipeCost::epsCount('58400'))->toBe('400.00')
        ->and(RecipeCost::piecesFor('80000', '150'))->toBe(533)
        ->and(RecipeCost::piecesFor('80000', '115'))->toBe(695)
        ->and(RecipeCost::perPieceByWeight('30540', '80000', '150'))->toBe(57)
        ->and(RecipeCost::perPieceByWeight('30540', '80000', '50'))->toBe(19);
});

it('arrondit au plus proche sans flottant', function () {
    expect(Decimal::round('2.345', 2))->toBe('2.35')
        ->and(Decimal::round('-2.345', 2))->toBe('-2.35')
        ->and(Decimal::round('19.5199', 2))->toBe('19.52')
        ->and(Decimal::trim('20.000'))->toBe('20')
        ->and(Decimal::toInt('57.2625'))->toBe(57)
        ->and(Decimal::toInt('0.4'))->toBe(0);
});

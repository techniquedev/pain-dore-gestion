<?php

declare(strict_types=1);

use App\Modules\Production\Domain\BakeryYield;
use App\Modules\Production\Domain\Gap;

it('calcule les EPS et le rendement d’une pétrissée multi-formats (RG-01)', function () {
    // 400 × 150 g + 200 × 100 g = 80 kg ; 80 000 ÷ 146 = 547,95 EPS.
    $one = BakeryYield::of([['pieces' => 400, 'grams' => '150.000'], ['pieces' => 200, 'grams' => '100']], '50');
    $two = BakeryYield::of([['pieces' => 400, 'grams' => '150.000'], ['pieces' => 200, 'grams' => '100']], '100');

    expect($one)->eps()->toBe('547.95')->perBag()->toBe('547.95')->isBelow(400)->toBeFalse()
        ->and($two)->eps()->toBe('547.95')->perBag()->toBe('273.97')->isBelow(400)->toBeTrue();
});

it('compare au seuil sans arrondi : 400 EPS par sac pile n’est pas sous le seuil', function () {
    $exact = BakeryYield::of([['pieces' => 400, 'grams' => '146']], '50');
    $under = BakeryYield::of([['pieces' => 399, 'grams' => '146'], ['pieces' => 1, 'grams' => '145.999']], '50');

    expect($exact)->perBag()->toBe('400.00')->isBelow(400)->toBeFalse()
        ->and($under)->perBag()->toBe('400.00')->isBelow(400)->toBeTrue();
});

it('mesure un écart en pourcentage de l’attendu', function () {
    expect(Gap::exceeds('10', '11', '10'))->toBeFalse()
        ->and(Gap::exceeds('10', '8.9', '10'))->toBeTrue()
        ->and(Gap::exceeds('0', '0.001', '10'))->toBeTrue()
        ->and(Gap::exceeds('0', '0', '0'))->toBeFalse()
        ->and(Gap::percent(3, 150))->toBe('2.00');
});

<?php

declare(strict_types=1);

use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Money;
use App\Modules\Shared\Domain\Quantity;

it('additionne des quantités décimales sans erreur d’arrondi', function () {
    $q = Quantity::of('0.1', 'kg')->add(Quantity::of('0.2', 'kg'));

    expect($q->toDecimal())->toBe('0.300')
        ->and(Quantity::of('12,5', 'kg')->toDecimal())->toBe('12.500')
        ->and(Quantity::of('-0.05', 'kg')->toDecimal())->toBe('-0.050');
});

it('refuse de mélanger des unités', function () {
    Quantity::of('1', 'kg')->add(Quantity::of('1', 'L'));
})->throws(InvalidArgumentException::class);

it('calcule un montant en francs CFA entiers', function () {
    expect(Money::fcfa(750)->multiplyByQuantity(Quantity::of('2.5', 'kg'))->amount)->toBe(1875)
        ->and(Money::fcfa(1500)->format())->toBe('1 500 F CFA');
});

it('génère des UUIDv7 ordonnés et convertibles en binaire', function () {
    $a = Id::generate();
    usleep(2000);
    $b = Id::generate();

    expect(strcmp(Id::toBytes($a), Id::toBytes($b)))->toBeLessThan(0)
        ->and(Id::fromBytes(Id::toBytes($a)))->toBe($a)
        ->and(strlen(Id::toBytes($a)))->toBe(16);
});

<?php

declare(strict_types=1);

namespace App\Modules\Shared\Domain;

use InvalidArgumentException;
use JsonSerializable;

/**
 * Quantité décimale à 3 décimales + unité. Jamais de float :
 * la valeur est tenue en millièmes (entier), comme DECIMAL(14,3) en base.
 */
final class Quantity implements JsonSerializable
{
    private function __construct(
        public readonly int $milli,
        public readonly string $unit,
    ) {
    }

    /** Accepte "12", "12.5", "-0.250", "12,5". */
    public static function of(string|int $value, string $unit): self
    {
        $value = str_replace(',', '.', trim((string) $value));
        if (! preg_match('/^(-?)(\d+)(?:\.(\d{1,3}))?$/', $value, $m)) {
            throw new InvalidArgumentException("Quantité invalide : {$value} (3 décimales au plus).");
        }
        $milli = ((int) $m[2]) * 1000 + (int) str_pad($m[3] ?? '', 3, '0');

        return new self($m[1] === '-' ? -$milli : $milli, $unit);
    }

    public static function zero(string $unit): self
    {
        return new self(0, $unit);
    }

    public function add(self $other): self
    {
        $this->assertSameUnit($other);

        return new self($this->milli + $other->milli, $this->unit);
    }

    public function subtract(self $other): self
    {
        $this->assertSameUnit($other);

        return new self($this->milli - $other->milli, $this->unit);
    }

    public function negate(): self
    {
        return new self(-$this->milli, $this->unit);
    }

    public function isZero(): bool
    {
        return $this->milli === 0;
    }

    public function isNegative(): bool
    {
        return $this->milli < 0;
    }

    public function isPositive(): bool
    {
        return $this->milli > 0;
    }

    /** Représentation pour MariaDB DECIMAL(14,3) : "12.500". */
    public function toDecimal(): string
    {
        $abs = abs($this->milli);

        return ($this->milli < 0 ? '-' : '').intdiv($abs, 1000).'.'.str_pad((string) ($abs % 1000), 3, '0', STR_PAD_LEFT);
    }

    public function equals(self $other): bool
    {
        return $this->unit === $other->unit && $this->milli === $other->milli;
    }

    /** @return array{value: string, unit: string} */
    public function jsonSerialize(): array
    {
        return ['value' => $this->toDecimal(), 'unit' => $this->unit];
    }

    private function assertSameUnit(self $other): void
    {
        if ($this->unit !== $other->unit) {
            throw new InvalidArgumentException("Unités différentes : {$this->unit} et {$other->unit}.");
        }
    }
}

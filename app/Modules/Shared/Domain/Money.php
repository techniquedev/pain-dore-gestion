<?php

declare(strict_types=1);

namespace App\Modules\Shared\Domain;

use InvalidArgumentException;
use JsonSerializable;

/**
 * Montant en francs CFA entiers (XOF n'a pas de subdivision). Stocké en BIGINT.
 */
final class Money implements JsonSerializable
{
    private function __construct(public readonly int $amount)
    {
    }

    public static function fcfa(int $amount): self
    {
        return new self($amount);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function add(self $other): self
    {
        return new self($this->amount + $other->amount);
    }

    public function subtract(self $other): self
    {
        return new self($this->amount - $other->amount);
    }

    public function multiply(int $factor): self
    {
        return new self($this->amount * $factor);
    }

    /** Multiplie par une quantité décimale (ex. 2,5 kg) avec arrondi au franc le plus proche. */
    public function multiplyByQuantity(Quantity $quantity): self
    {
        $milli = $this->amount * $quantity->milli;

        return new self(intdiv($milli + ($milli >= 0 ? 500 : -500), 1000));
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    public function equals(self $other): bool
    {
        return $this->amount === $other->amount;
    }

    public function assertNotNegative(): self
    {
        if ($this->isNegative()) {
            throw new InvalidArgumentException('Le montant ne peut pas être négatif.');
        }

        return $this;
    }

    public function format(): string
    {
        return number_format($this->amount, 0, ',', ' ').' F CFA';
    }

    public function jsonSerialize(): int
    {
        return $this->amount;
    }
}

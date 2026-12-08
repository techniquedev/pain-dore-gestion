<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Sales\Domain\MobileOperator;
use App\Modules\Sales\Domain\PaymentMethod;

/** Paiement d'une vente : espèces reçues, ou transaction Mobile Money. */
final class Payment
{
    private function __construct(
        public readonly PaymentMethod $method,
        public readonly ?int $received = null,
        public readonly ?MobileOperator $operator = null,
        public readonly ?string $reference = null,
    ) {}

    public static function cash(int $received): self
    {
        return new self(PaymentMethod::Cash, received: $received);
    }

    public static function mobile(MobileOperator $operator, string $reference): self
    {
        // Même transaction, quelle que soit la façon de la recopier.
        return new self(PaymentMethod::MobileMoney, operator: $operator, reference: mb_strtoupper((string) preg_replace('/\s+/u', '', $reference)));
    }
}

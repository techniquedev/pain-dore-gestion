<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/** Tolérance d'écart de caisse, réglée par la direction avec les seuils de contrôle. Implémentée par Production. */
interface CashTolerance
{
    /** Écart toléré à la clôture d'une caisse du site, en FCFA. */
    public function maxCashGap(string $siteId): int;
}

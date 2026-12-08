<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

use Carbon\CarbonImmutable;

/** Alertes de péremption du contrôle du soir. Implémentée par Inventory. */
interface ExpiryAlerts
{
    /**
     * Ouvre une alerte par lot encore en stock dont la date limite est à J-2 ou J-1 de $day. Rejouable sans doublon.
     *
     * @return int nombre d'alertes ouvertes
     */
    public function open(CarbonImmutable $day): int;
}

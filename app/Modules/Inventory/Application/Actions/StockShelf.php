<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\ShelfTransfer;
use App\Modules\Inventory\Application\Shelving;
use App\Modules\Shared\Domain\BusinessRuleViolation;

/**
 * Mise en rayon : toujours du magasin général vers les emplacements du site principal, choisis article par
 * article, tout ou rien. Corriger un mauvais rangement : MoveBetweenLocations, réservé à la direction.
 */
final class StockShelf
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Shelving $shelving,
        private readonly ShelfTransfer $transfer,
    ) {}

    /** @param list<DeliveryLine> $lines */
    public function handle(string $actorId, array $lines): void
    {
        $store = $this->shelving->centralStore() ?? throw new BusinessRuleViolation('Magasin général introuvable ou inactif.');
        $this->authorizer->ensure($actorId, Permissions::SHELF_STOCK, $store['site_id']);

        $this->transfer->handle($actorId, $store['id'], $store['site_id'], $lines, Permissions::SHELF_STOCK, Shelving::LABEL, 'inventory.shelf.stocked');
    }
}

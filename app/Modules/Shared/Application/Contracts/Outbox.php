<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/**
 * Contrat de l'outbox transactionnelle. Les Actions de tous les modules
 * en dépendent ; l'implémentation vit dans le module Sync. Ainsi Catalog et
 * Inventory ne dépendent pas de Sync (règle 5 de l'architecture).
 */
interface Outbox
{
    /**
     * Enregistre un événement dans la transaction courante.
     * Doit être appelé à l'intérieur d'une transaction ouverte par une Action.
     *
     * @param  array<string, mixed>  $payload
     * @return string id UUIDv7 de l'événement
     */
    public function record(string $type, string $entity, string $entityId, int $version, array $payload, ?string $siteId): string;
}

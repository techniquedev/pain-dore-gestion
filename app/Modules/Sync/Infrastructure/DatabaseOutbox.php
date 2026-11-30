<?php

declare(strict_types=1);

namespace App\Modules\Sync\Infrastructure;

use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Outbox transactionnelle : l'événement est inséré dans la transaction de
 * l'Action. Si la transaction échoue, l'événement n'existe pas.
 */
final class DatabaseOutbox implements Outbox
{
    public function record(string $type, string $entity, string $entityId, int $version, array $payload, ?string $siteId): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException("L'outbox doit être écrite dans la transaction d'une Action.");
        }

        $id = Id::generate();
        DB::table('sync_outbox')->insert([
            'id' => Id::toBytes($id),
            'site_id' => Id::toBytes($siteId),
            'type' => $type,
            'entity' => $entity,
            'entity_id' => Id::toBytes($entityId),
            'entity_version' => $version,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'schema_version' => (int) config('pain_dore.sync.schema_version', 1),
            'created_at' => now('UTC'),
        ]);

        return $id;
    }
}

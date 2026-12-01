<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Écriture dans audit_logs, à appeler dans la transaction d'une Action.
 * Ne jamais y mettre de mot de passe, de PIN ni de hachage.
 */
final class AuditTrail
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        ?string $actorId,
        string $action,
        string $entity,
        string $entityId,
        ?string $siteId = null,
        ?array $before = null,
        ?array $after = null,
    ): void {
        DB::table('audit_logs')->insert([
            'id' => Id::toBytes(Id::generate()),
            'site_id' => Id::toBytes($siteId),
            'user_id' => Id::toBytes($actorId),
            'action' => $action,
            'entity' => $entity,
            'entity_id' => Id::toBytes($entityId),
            'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'after' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => now('UTC'),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Inventory\Domain\AlertStatus;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

final class DatabaseAlertBook implements AlertBook
{
    public function __construct(
        private readonly CodeGenerator $codes,
        private readonly AuditTrail $audit,
        private readonly Outbox $outbox,
    ) {}

    public function open(?string $actorId, string $type, string $severity, string $siteId, string $detail, array $subject): void
    {
        $id = Id::generate();
        $now = now('UTC');
        $values = [
            'number' => $this->codes->alert(), 'type' => $type, 'severity' => $severity, 'status' => AlertStatus::New->value,
            'subject_type' => $subject['type'], 'subject_id' => $subject['id'], 'subject_number' => $subject['number'], 'detail' => $detail,
        ];
        DB::table('alerts')->insert($values + [
            'id' => $id, 'site_id' => $siteId, 'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
        ]);
        $this->audit->record($actorId, 'inventory.alert.opened', 'alerts', $id, $siteId, null, $values);
        $this->outbox->record('inventory.alert.opened', 'alerts', $id, 1, $values, $siteId);
    }

    public function exists(string $type, string $subjectNumber): bool
    {
        return DB::table('alerts')->where('type', $type)->where('subject_number', $subjectNumber)->exists();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Thresholds;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/** Seuils globaux (site null) ou propres à un site ; une valeur vide reprend celle du niveau au-dessus. Changement audité. */
final class SaveThresholds
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly Sites $sites,
        private readonly Thresholds $thresholds,
    ) {}

    /** @param array<string, string|null> $values */
    public function handle(string $actorId, ?string $siteId, array $values): void
    {
        $this->authorizer->ensure($actorId, Permissions::THRESHOLD_MANAGE, $siteId);
        if ($siteId !== null && $this->sites->find($siteId) === null) {
            throw new BusinessRuleViolation('Site inconnu.');
        }
        $clean = [];
        foreach (Thresholds::KEYS as $key) {
            $value = trim((string) ($values[$key] ?? ''));
            $clean[$key] = $value === '' ? null : Decimal::normalize($value);
            if ($clean[$key] !== null && (Decimal::compare($clean[$key], '0') < 0 || (str_ends_with($key, '_percent') && Decimal::compare($clean[$key], '100') > 0))) {
                throw new BusinessRuleViolation('Un seuil n’est pas négatif, et un pourcentage ne dépasse pas 100.');
            }
        }

        Transaction::run(function () use ($actorId, $siteId, $clean) {
            $before = $this->thresholds->row($siteId);
            $current = DB::table('production_thresholds')->when($siteId === null, fn ($q) => $q->whereNull('site_id'), fn ($q) => $q->where('site_id', $siteId))
                ->lockForUpdate()->first(['id', 'version']);
            $id = $current === null ? Id::generate() : (string) $current->id;
            $version = $current === null ? 1 : (int) $current->version + 1;
            if ($current === null) {
                DB::table('production_thresholds')->insert(['id' => $id, 'site_id' => $siteId, 'version' => 1,
                    'created_at' => now('UTC'), 'updated_at' => now('UTC'), 'created_by' => $actorId] + $clean);
            } else {
                DB::table('production_thresholds')->where('id', $id)->update($clean + ['version' => $version, 'updated_at' => now('UTC')]);
            }
            $this->audit->record($actorId, 'production.thresholds.changed', 'production_thresholds', $id, $siteId, $before, $clean);
            $this->outbox->record('production.thresholds.changed', 'production_thresholds', $id, $version, $clean, $siteId);
        });
    }
}

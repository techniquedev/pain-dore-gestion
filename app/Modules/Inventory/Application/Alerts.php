<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Domain\AlertStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Lecture des alertes. Réservée à la direction : l'appelant vérifie inventory.alert.manage. */
final class Alerts
{
    private const TYPES = [
        'gap' => 'Écart de livraison', 'damage' => 'Articles abîmés',
        'low_yield' => 'Rendement trop bas', 'scrap_rate' => 'Taux de rebut élevé',
        'recipe_gap' => 'Écart avec la recette', 'consumption_gap' => 'Écart de consommation',
    ];

    private const SEVERITIES = ['high' => 'Élevée', 'medium' => 'Moyenne'];

    public function __construct(private readonly Sites $sites, private readonly Accounts $accounts) {}

    public function openCount(?string $siteId = null): int
    {
        return DB::table('alerts')->where('status', '<>', AlertStatus::Closed->value)
            ->when($siteId !== null, fn ($q) => $q->where('site_id', $siteId))->count();
    }

    /** @return list<array<string, mixed>> de la plus récente à la plus ancienne */
    public function list(bool $openOnly = false, ?string $siteId = null, int $limit = 200): array
    {
        $rows = DB::table('alerts as a')
            ->when($openOnly, fn ($q) => $q->where('a.status', '<>', AlertStatus::Closed->value))
            ->when($siteId !== null, fn ($q) => $q->where('a.site_id', $siteId))
            ->orderByDesc('a.created_at')->orderByDesc('a.number')->limit($limit)->get();
        $names = $this->accounts->names(array_values(array_unique($rows->pluck('handled_by')->filter()->map(fn ($id) => (string) $id)->all())));
        $sites = array_column($this->sites->all(), null, 'id');

        return array_values($rows->map(fn (stdClass $a) => [
            'id' => (string) $a->id,
            'number' => (string) $a->number,
            'type_label' => self::TYPES[$a->type] ?? (string) $a->type,
            'severity' => (string) $a->severity,
            'severity_label' => self::SEVERITIES[$a->severity] ?? (string) $a->severity,
            'status' => (string) $a->status,
            'status_label' => AlertStatus::from((string) $a->status)->label(),
            'subject_type' => (string) $a->subject_type,   // transfer, production_batch ou workshop_day
            'subject_id' => (string) $a->subject_id,
            'subject_number' => (string) $a->subject_number,
            'site' => isset($sites[$a->site_id]) ? "{$sites[$a->site_id]['code']} · {$sites[$a->site_id]['name']}" : '',
            'detail' => (string) $a->detail,
            'closing_comment' => $a->closing_comment,
            'handled_by' => $names[(string) $a->handled_by] ?? null,
            'created_at' => CarbonImmutable::parse((string) $a->created_at, 'UTC')->toIso8601ZuluString(),
            'closed_at' => $a->closed_at === null ? null : CarbonImmutable::parse((string) $a->closed_at, 'UTC')->toIso8601ZuluString(),
        ])->all());
    }
}

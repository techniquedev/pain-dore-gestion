<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\AlertStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lecture des alertes. list() et openCount() sont réservées à la direction : l'appelant
 * vérifie inventory.alert.manage. Le gérant ne lit que les péremptions de ses sites.
 */
final class Alerts
{
    private const TYPES = [
        'gap' => 'Écart de livraison', 'damage' => 'Articles abîmés',
        'low_yield' => 'Rendement trop bas', 'scrap_rate' => 'Taux de rebut élevé',
        'recipe_gap' => 'Écart avec la recette', 'consumption_gap' => 'Écart de consommation',
        'expiry_j2' => 'Péremption dans 2 jours', 'expiry_j1' => 'Péremption demain',
        'cash_gap' => 'Écart de caisse', 'handover_gap' => 'Écart de remise des recettes',
        'unissued_consumption' => 'Consommé sans sortie de stock', 'remittance_gap' => 'Écart de versement à la direction',
    ];

    private const EXPIRY = ['expiry_j2', 'expiry_j1'];

    private const SEVERITIES = ['high' => 'Élevée', 'medium' => 'Moyenne'];

    public function __construct(private readonly Sites $sites, private readonly Accounts $accounts, private readonly Authorizer $authorizer) {}

    public function openCount(?string $siteId = null): int
    {
        return DB::table('alerts')->where('status', '<>', AlertStatus::Closed->value)
            ->when($siteId !== null, fn ($q) => $q->where('site_id', $siteId))->count();
    }

    /** @return list<array<string, mixed>> de la plus récente à la plus ancienne */
    public function list(bool $openOnly = false, ?string $siteId = null, int $limit = 200): array
    {
        return $this->rows(DB::table('alerts as a')
            ->when($openOnly, fn ($q) => $q->where('a.status', '<>', AlertStatus::Closed->value))
            ->when($siteId !== null, fn ($q) => $q->where('a.site_id', $siteId)), $limit);
    }

    /** @return list<array<string, mixed>> péremptions des sites où l'utilisateur a inventory.expiry.view */
    public function expiries(string $userId): array
    {
        return $this->rows($this->expiryQuery($userId), 200);
    }

    public function openExpiries(string $userId): int
    {
        return $this->expiryQuery($userId)->where('a.status', '<>', AlertStatus::Closed->value)->count();
    }

    private function expiryQuery(string $userId): Builder
    {
        $sites = array_filter($this->sites->all(), fn (array $s) => $this->authorizer->allows($userId, Permissions::EXPIRY_VIEW, $s['id']));

        return DB::table('alerts as a')->whereIn('a.type', self::EXPIRY)->whereIn('a.site_id', array_column($sites, 'id'));
    }

    /** @return list<array<string, mixed>> */
    private function rows(Builder $query, int $limit): array
    {
        $rows = $query->orderByDesc('a.created_at')->orderByDesc('a.number')->limit($limit)->get();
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
            'subject_type' => (string) $a->subject_type,   // transfer, production_batch, workshop_day, stock_lot, cash_session ou cash_remittance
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

<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\AlertStatus;
use App\Modules\Shared\Application\Contracts\BatchAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lecture des alertes. list() et openCount() sont réservées à la direction : l'appelant
 * vérifie inventory.alert.manage. Le gérant ne lit que les péremptions et les écarts de fond à
 * l'ouverture des caisses de ses sites ; le contrôleur lit les alertes de caisse des siens ; le responsable de production lit et traite
 * les alertes de production de ses sites (inventory.alert.manage_production).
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
        'opening_gap' => 'Écart de fond à l’ouverture',
        'dough_gap' => 'Pâtons non retrouvés', 'dispatch_gap' => 'Écart sur la production reçue',
    ];

    /** Lues et traitées par le responsable de production du site de l'alerte ; pour un écart de réception, le site qui reçoit. */
    private const PRODUCTION = ['low_yield', 'scrap_rate', 'recipe_gap', 'consumption_gap', 'unissued_consumption', 'dough_gap', 'dispatch_gap'];

    private const EXPIRY = ['expiry_j2', 'expiry_j1'];

    private const OPENING = 'opening_gap';

    /** Lues par le contrôleur du site. */
    private const CASH = ['cash_gap', 'opening_gap', 'handover_gap'];

    private const SEVERITIES = ['high' => 'Élevée', 'medium' => 'Moyenne'];

    public function __construct(private readonly Sites $sites, private readonly Accounts $accounts, private readonly Authorizer $authorizer, private readonly BatchAccess $batches) {}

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

    /**
     * Alertes hors direction, de ses sites : péremptions (inventory.expiry.view), écarts de fond
     * (sales.session.close_other), caisse (inventory.alert.view_cash) et production (inventory.alert.view_production). Seules ces dernières se traitent, avec inventory.alert.manage_production.
     *
     * @return list<array<string, mixed>>
     */
    public function forReader(string $userId): array
    {
        return $this->rows(DB::table('alerts as a')->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->whereIn('a.type', self::EXPIRY)->whereIn('a.site_id', $this->siteIds($userId, Permissions::EXPIRY_VIEW)))
            ->orWhere(fn (Builder $q) => $q->where('a.type', self::OPENING)->whereIn('a.site_id', $this->siteIds($userId, Permissions::SESSION_CLOSE)))
            ->orWhere(fn (Builder $q) => $q->whereIn('a.type', self::CASH)->whereIn('a.site_id', $this->siteIds($userId, Permissions::CASH_ALERT_VIEW)))
            ->orWhere(fn (Builder $q) => $q->whereIn('a.type', self::PRODUCTION)->whereIn('a.site_id', $this->siteIds($userId, Permissions::PRODUCTION_ALERT_VIEW)))), 200, $userId);
    }

    /** La direction traite toutes les alertes ; le responsable de production, celles de production de ses sites. */
    public function canHandle(string $userId, string $type, string $siteId): bool
    {
        return $this->authorizer->allows($userId, Permissions::ALERT_MANAGE)
            || (in_array($type, self::PRODUCTION, true) && $this->authorizer->allows($userId, Permissions::PRODUCTION_ALERT_MANAGE, $siteId));
    }

    public function openExpiries(string $userId): int
    {
        return $this->expiryQuery($userId)->where('a.status', '<>', AlertStatus::Closed->value)->count();
    }

    public function openOpeningGaps(string $userId): int
    {
        return DB::table('alerts')->where('type', self::OPENING)->where('status', '<>', AlertStatus::Closed->value)
            ->whereIn('site_id', $this->siteIds($userId, Permissions::SESSION_CLOSE))->count();
    }

    public function openProduction(string $userId): int
    {
        return DB::table('alerts')->whereIn('type', self::PRODUCTION)->where('status', '<>', AlertStatus::Closed->value)
            ->whereIn('site_id', $this->siteIds($userId, Permissions::PRODUCTION_ALERT_VIEW))->count();
    }

    public function openCash(string $userId): int
    {
        return DB::table('alerts')->whereIn('type', self::CASH)->where('status', '<>', AlertStatus::Closed->value)
            ->whereIn('site_id', $this->siteIds($userId, Permissions::CASH_ALERT_VIEW))->count();
    }

    private function expiryQuery(string $userId): Builder
    {
        return DB::table('alerts as a')->whereIn('a.type', self::EXPIRY)->whereIn('a.site_id', $this->siteIds($userId, Permissions::EXPIRY_VIEW));
    }

    /** @return list<string> */
    private function siteIds(string $userId, string $permission): array
    {
        return array_values(array_column(array_filter($this->sites->all(), fn (array $s) => $this->authorizer->allows($userId, $permission, $s['id'])), 'id'));
    }

    /**
     * @param  string|null  $readerId  lecteur hors direction ; null : direction, qui traite tout
     * @return list<array<string, mixed>>
     */
    private function rows(Builder $query, int $limit, ?string $readerId = null): array
    {
        $rows = $query->orderByDesc('a.created_at')->orderByDesc('a.number')->limit($limit)->get();
        $names = $this->accounts->names(array_values(array_unique($rows->pluck('handled_by')->filter()->map(fn ($id) => (string) $id)->all())));
        $sites = array_column($this->sites->all(), null, 'id');
        // Un envoi reçu d'un autre site : l'alerte se lit, la fiche du lot reste à ce site.
        $batches = $readerId === null ? [] : $this->batches->readable($readerId, array_values(array_unique($rows->where('subject_type', 'production_batch')->map(fn (stdClass $a) => (string) $a->subject_id)->all())));

        return array_values($rows->map(fn (stdClass $a) => [
            'id' => (string) $a->id,
            'number' => (string) $a->number,
            'type' => (string) $a->type,
            'type_label' => self::TYPES[$a->type] ?? (string) $a->type,
            'severity' => (string) $a->severity,
            'severity_label' => self::SEVERITIES[$a->severity] ?? (string) $a->severity,
            'status' => (string) $a->status,
            'status_label' => AlertStatus::from((string) $a->status)->label(),
            'subject_type' => (string) $a->subject_type,   // transfer, production_batch, workshop_day, stock_lot, cash_session ou cash_remittance
            'subject_id' => (string) $a->subject_id,
            'subject_number' => (string) $a->subject_number,
            'can_open' => $readerId === null || $a->subject_type !== 'production_batch' || in_array((string) $a->subject_id, $batches, true),
            'site' => isset($sites[$a->site_id]) ? "{$sites[$a->site_id]['code']} · {$sites[$a->site_id]['name']}" : '',
            'detail' => (string) $a->detail,
            'can_handle' => $a->status !== AlertStatus::Closed->value && ($readerId === null || $this->canHandle($readerId, (string) $a->type, (string) $a->site_id)),
            'closing_comment' => $a->closing_comment,
            'handled_by' => $names[(string) $a->handled_by] ?? null,
            'created_at' => CarbonImmutable::parse((string) $a->created_at, 'UTC')->toIso8601ZuluString(),
            'closed_at' => $a->closed_at === null ? null : CarbonImmutable::parse((string) $a->closed_at, 'UTC')->toIso8601ZuluString(),
        ])->all());
    }
}

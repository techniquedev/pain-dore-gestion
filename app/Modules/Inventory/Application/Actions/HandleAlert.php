<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Inventory\Application\Alerts;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Domain\AlertStatus;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Traitement d'une alerte : prise en charge, puis clôture avec un commentaire. La direction les traite toutes, le responsable de production celles de production de ses sites. */
final class HandleAlert
{
    public function __construct(
        private readonly Alerts $alerts,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly DeliveryRules $rules,
    ) {}

    public function take(string $actorId, string $alertId): void
    {
        $this->change($actorId, $alertId, AlertStatus::InProgress, [AlertStatus::New], []);
    }

    public function close(string $actorId, string $alertId, string $comment): void
    {
        $comment = trim($comment);
        if ($comment === '') {
            throw new BusinessRuleViolation('Le commentaire de clôture est obligatoire.');
        }
        $this->change($actorId, $alertId, AlertStatus::Closed, [AlertStatus::New, AlertStatus::InProgress],
            ['closing_comment' => $comment, 'closed_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
    }

    /**
     * @param  list<AlertStatus>  $from
     * @param  array<string, string>  $extra
     */
    private function change(string $actorId, string $alertId, AlertStatus $to, array $from, array $extra): void
    {
        $this->rules->ensureCentral();

        Transaction::run(function () use ($actorId, $alertId, $to, $from, $extra) {
            $alert = DB::table('alerts')->where('id', $alertId)->lockForUpdate()->first()
                ?? throw new BusinessRuleViolation('Alerte inconnue.');
            if (! $this->alerts->canHandle($actorId, (string) $alert->type, (string) $alert->site_id)) {
                throw new AuthorizationException('Permission refusée : cette alerte ne relève pas de vos sites ou est réservée à la direction.');
            }
            $status = AlertStatus::from((string) $alert->status);
            if (! in_array($status, $from, true)) {
                throw new BusinessRuleViolation("L’alerte {$alert->number} est déjà au statut « {$status->label()} ».");
            }
            $version = (int) $alert->version + 1;
            $values = ['status' => $to->value, 'handled_by' => $actorId] + $extra;
            DB::table('alerts')->where('id', $alertId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);

            $action = $to === AlertStatus::Closed ? 'inventory.alert.closed' : 'inventory.alert.taken';
            $this->audit->record($actorId, $action, 'alerts', $alertId, (string) $alert->site_id, ['status' => $status->value], $values);
            $this->outbox->record($action, 'alerts', $alertId, $version, $values, (string) $alert->site_id);
        });
    }
}

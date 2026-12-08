<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\WorkshopIssues;
use App\Modules\Inventory\Domain\IssueStatus;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * US-20, seconde validation : la personne responsable de l'atelier confirme le bon
 * (magasin du site -> atelier) ou le refuse avec un motif, sans mouvement.
 * La même personne ne peut pas émettre et confirmer.
 */
final class DecideIssue
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly RecordStockMovement $movements,
        private readonly WorkshopIssues $issues,
    ) {}

    public function confirm(string $actorId, string $issueId): void
    {
        $this->decide($actorId, $issueId, IssueStatus::Confirmed, null);
    }

    public function refuse(string $actorId, string $issueId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new BusinessRuleViolation('Le motif du refus est obligatoire (500 caractères au plus).');
        }
        $this->decide($actorId, $issueId, IssueStatus::Refused, $reason);
    }

    private function decide(string $actorId, string $issueId, IssueStatus $to, ?string $reason): void
    {
        $workshopId = DB::table('workshop_issues')->where('id', $issueId)->value('workshop_id') ?? throw new BusinessRuleViolation('Bon de sortie inconnu.');
        $workshop = $this->issues->warehouse((string) $workshopId);
        $permission = WarehouseType::from((string) $workshop->type)->operator() ?? throw new AuthorizationException('Emplacement sans atelier.');
        $this->authorizer->ensure($actorId, $permission, (string) $workshop->site_id);

        Transaction::run(function () use ($actorId, $issueId, $to, $reason, $permission) {
            $issue = DB::table('workshop_issues')->where('id', $issueId)->lockForUpdate()->first() ?? throw new BusinessRuleViolation('Bon de sortie inconnu.');
            $status = IssueStatus::from((string) $issue->status);
            if ($status !== IssueStatus::Issued) {
                throw new BusinessRuleViolation("Le bon {$issue->number} est déjà au statut « {$status->label()} ».");
            }
            if ((string) $issue->created_by === $actorId) {
                throw new BusinessRuleViolation('Un bon de sortie est confirmé par une autre personne que celle qui l’a émis.');
            }

            if ($to === IssueStatus::Confirmed) {
                $label = "Sortie atelier {$issue->number}";
                $lines = [];
                foreach (DB::table('workshop_issue_lines')->where('issue_id', $issueId)->orderBy('position')->get() as $l) {
                    $lines[] = new MovementLine((string) $issue->from_warehouse_id, (string) $l->product_id, MovementType::TransferOut, (string) $l->quantity, $label);
                    $lines[] = new MovementLine((string) $issue->workshop_id, (string) $l->product_id, MovementType::TransferIn, (string) $l->quantity, $label);
                }
                $this->movements->handle($actorId, $lines, ['type' => WorkshopIssues::REFERENCE, 'id' => $issueId], null, $permission);
            }

            $version = (int) $issue->version + 1;
            $values = ['status' => $to->value, 'decided_by' => $actorId, 'refusal_reason' => $reason];
            DB::table('workshop_issues')->where('id', $issueId)->update($values + ['decided_at' => now('UTC'), 'version' => $version, 'updated_at' => now('UTC')]);
            $this->audit->record($actorId, "inventory.issue.{$to->value}", 'workshop_issues', $issueId, (string) $issue->site_id, ['status' => $status->value], $values);
            $this->outbox->record("inventory.issue.{$to->value}", 'workshop_issues', $issueId, $version, $values, (string) $issue->site_id);
        });
    }
}

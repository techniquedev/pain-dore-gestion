<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Inventory\Domain\DeliveryEventType;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Historique des bons de livraison, à appeler dans la transaction d'une Action. Rien n'y est modifié ni supprimé. */
final class DeliveryJournal
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly Outbox $outbox,
    ) {}

    /** @param list<array{line_id: string, product_id: string, before: string|null, after: string, to_warehouse_id?: string}> $lines */
    public function event(string $actorId, string $deliveryId, DeliveryEventType $type, array $lines = [], ?string $reason = null, ?string $comment = null): void
    {
        $now = now('UTC');
        DB::table('stock_transfer_events')->insert([
            'id' => Id::generate(), 'transfer_id' => $deliveryId, 'type' => $type->value, 'reason' => $reason, 'comment' => $comment,
            'lines' => $lines === [] ? null : json_encode($lines, JSON_THROW_ON_ERROR),
            'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
        ]);
    }

    /**
     * Change le statut du bon verrouillé, avec son événement, son audit et son outbox.
     *
     * @param  list<array{line_id: string, product_id: string, before: string|null, after: string, to_warehouse_id?: string}>  $lines
     */
    public function transition(string $actorId, stdClass $delivery, DeliveryEventType $type, DeliveryStatus $status, array $lines = [], ?string $reason = null, ?string $comment = null): void
    {
        $id = (string) $delivery->id;
        $siteId = (string) $delivery->site_id;
        $version = (int) $delivery->version + 1;
        DB::table('stock_transfers')->where('id', $id)->update(['status' => $status->value, 'version' => $version, 'updated_at' => now('UTC')]);
        $this->event($actorId, $id, $type, $lines, $reason, $comment);

        $after = ['status' => $status->value, 'reason' => $reason, 'comment' => $comment, 'lines' => $lines];
        $this->audit->record($actorId, "inventory.delivery.{$type->value}", 'stock_transfers', $id, $siteId, ['status' => $delivery->status], $after);
        $this->outbox->record("inventory.delivery.{$type->value}", 'stock_transfers', $id, $version, $after, $siteId);
    }

    /** @return list<array{line_id: string, product_id: string, before: string|null, after: string, to_warehouse_id?: string}> dernière demande du magasinier */
    public function requestedChange(string $deliveryId): array
    {
        $lines = DB::table('stock_transfer_events')->where('transfer_id', $deliveryId)->where('type', DeliveryEventType::ChangeRequested->value)
            ->orderByDesc('created_at')->orderByDesc('id')->value('lines') ?? throw new BusinessRuleViolation('Aucune demande de modification sur ce bon.');

        return json_decode((string) $lines, true, 512, JSON_THROW_ON_ERROR);
    }
}

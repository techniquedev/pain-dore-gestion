<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\DeliveryJournal;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Domain\DeliveryEventType;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;

/**
 * Décision de la direction sur une demande de modification. Accepter remplace les
 * quantités du bon, qui revient « À préparer » ; refuser (commentaire) l'annule.
 */
final class DecideDeliveryChange
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly DeliveryRules $rules,
        private readonly DeliveryJournal $journal,
    ) {}

    public function accept(string $actorId, string $deliveryId, ?int $version = null): void
    {
        $this->authorize($actorId, $deliveryId);

        Transaction::run(function () use ($actorId, $deliveryId, $version) {
            $delivery = $this->rules->lock($deliveryId, DeliveryStatus::ChangeRequested, $version);
            $changes = $this->journal->requestedChange($deliveryId);
            $this->rules->applyQuantities($changes);
            if ($this->rules->activeLines($deliveryId) === []) {
                throw new BusinessRuleViolation('La demande met toutes les quantités à 0 : la refuser pour annuler le bon.');
            }
            $this->journal->transition($actorId, $delivery, DeliveryEventType::ChangeAccepted, DeliveryStatus::ToPrepare, $changes);
        });
    }

    public function refuse(string $actorId, string $deliveryId, string $comment, ?int $version = null): void
    {
        $this->authorize($actorId, $deliveryId);
        $comment = $this->rules->text($comment, 'Le commentaire est obligatoire pour refuser une modification.', 2000);

        Transaction::run(function () use ($actorId, $deliveryId, $comment, $version) {
            $delivery = $this->rules->lock($deliveryId, DeliveryStatus::ChangeRequested, $version);
            $this->journal->transition($actorId, $delivery, DeliveryEventType::ChangeRefused, DeliveryStatus::Cancelled, comment: $comment);
        });
    }

    private function authorize(string $actorId, string $deliveryId): void
    {
        $this->rules->ensureCentral();
        $this->authorizer->ensure($actorId, Permissions::DELIVERY_CREATE, (string) $this->rules->find($deliveryId)->site_id);
    }
}

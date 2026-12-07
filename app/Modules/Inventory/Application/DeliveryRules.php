<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Contrôles communs aux étapes d'un bon de livraison. */
final class DeliveryRules
{
    public function __construct(private readonly CurrentSite $currentSite) {}

    /** Un bon touche les stocks de deux sites : ses étapes et ses alertes se traitent sur le central. */
    public function ensureCentral(): void
    {
        if ($this->currentSite->isSite() && $this->currentSite->id() !== null) {
            throw new BusinessRuleViolation('Les bons de livraison se traitent uniquement en ligne, sur le central.');
        }
    }

    public function find(string $deliveryId): stdClass
    {
        return DB::table('stock_transfers')->where('id', $deliveryId)->first()
            ?? throw new BusinessRuleViolation('Bon de livraison inconnu.');
    }

    /** Verrouille le bon et vérifie son étape : un bon s'envoie et se réceptionne une seule fois. */
    public function lock(string $deliveryId, DeliveryStatus $expected): stdClass
    {
        $delivery = DB::table('stock_transfers')->where('id', $deliveryId)->lockForUpdate()->first()
            ?? throw new BusinessRuleViolation('Bon de livraison inconnu.');
        if ($delivery->status !== $expected->value) {
            $label = DeliveryStatus::from((string) $delivery->status)->label();
            throw new BusinessRuleViolation("Le bon {$delivery->number} est au statut « {$label} » : cette étape n’est pas possible.");
        }

        return $delivery;
    }

    /** @return list<stdClass> lignes du bon, dans l'ordre de saisie */
    public function lines(string $deliveryId): array
    {
        return array_values(DB::table('stock_transfer_lines')->where('transfer_id', $deliveryId)->orderBy('position')->get()->all());
    }
}

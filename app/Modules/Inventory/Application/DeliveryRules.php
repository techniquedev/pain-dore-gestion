<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Contrôles communs aux étapes d'un bon de livraison. */
final class DeliveryRules
{
    public function __construct(
        private readonly CurrentSite $currentSite,
        private readonly ProductLookup $products,
        private readonly Authorizer $authorizer,
        private readonly Locations $locations,
    ) {}

    /**
     * Seul un utilisateur du site destinataire, avec le droit de réception, réceptionne un bon
     * (décision du 10/12/2026). Jamais la direction (portée tous sites) ni ceux qui créent ou
     * envoient les bons (magasinier général), même s'ils ont aussi un rôle sur ce site.
     */
    public function canReceive(string $userId, stdClass $delivery): bool
    {
        if (in_array($userId, [(string) $delivery->created_by, (string) $delivery->sent_by], true)) {
            return false;
        }
        foreach ([Permissions::ALL_SITES, Permissions::DELIVERY_CREATE, Permissions::DELIVERY_SEND] as $excluded) {
            if ($this->authorizer->holdsAnywhere($userId, $excluded)) {
                return false;
            }
        }

        return $this->authorizer->allows($userId, Permissions::DELIVERY_RECEIVE, (string) $delivery->to_site_id);
    }

    /** @throws AuthorizationException */
    public function ensureReceiver(string $userId, stdClass $delivery): void
    {
        if (! $this->canReceive($userId, $delivery)) {
            throw new AuthorizationException('Seul le gérant ou un agent du site destinataire peut réceptionner ce bon.');
        }
    }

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

    /**
     * Verrouille le bon et vérifie son étape : un bon s'envoie et se réceptionne une seule fois.
     *
     * @param  DeliveryStatus|list<DeliveryStatus>  $expected
     * @param  int|null  $version  version affichée à l'utilisateur : refuse d'agir sur un bon modifié depuis
     */
    public function lock(string $deliveryId, DeliveryStatus|array $expected, ?int $version = null): stdClass
    {
        $delivery = DB::table('stock_transfers')->where('id', $deliveryId)->lockForUpdate()->first()
            ?? throw new BusinessRuleViolation('Bon de livraison inconnu.');
        if (! in_array(DeliveryStatus::from((string) $delivery->status), is_array($expected) ? $expected : [$expected], true)) {
            $label = DeliveryStatus::from((string) $delivery->status)->label();
            throw new BusinessRuleViolation("Le bon {$delivery->number} est au statut « {$label} » : cette étape n’est pas possible.");
        }

        if ($version !== null && $version !== (int) $delivery->version) {
            throw new BusinessRuleViolation("Le bon {$delivery->number} a été modifié entre-temps : recharger la page et vérifier les quantités.");
        }

        return $delivery;
    }

    /** @return list<stdClass> lignes du bon, dans l'ordre de saisie ; une fois envoyé, une par lot, par date limite */
    public function lines(string $deliveryId): array
    {
        return array_values(DB::table('stock_transfer_lines')->where('transfer_id', $deliveryId)->orderBy('position')->orderBy('expires_on')->get()->all());
    }

    /** @return list<stdClass> lignes sans les articles retirés (quantité demandée à 0) */
    public function activeLines(string $deliveryId): array
    {
        return array_values(array_filter($this->lines($deliveryId), fn (stdClass $l) => Decimal::compare((string) $l->requested_quantity, '0') > 0));
    }

    /** @param list<array{line_id: string, product_id: string, before: string|null, after: string, to_warehouse_id?: string}> $changes */
    public function applyQuantities(array $changes): void
    {
        foreach ($changes as $change) {
            DB::table('stock_transfer_lines')->where('id', $change['line_id'])->update((isset($change['to_warehouse_id']) ? ['to_warehouse_id' => $change['to_warehouse_id']] : []) + [
                'requested_quantity' => $change['after'], 'version' => DB::raw('version + 1'), 'updated_at' => now('UTC'),
            ]);
        }
    }

    /** Texte obligatoire (motif, commentaire), sans espaces autour. */
    public function text(string $value, string $missing, int $max = 500): string
    {
        $value = trim($value);

        return $value === '' ? throw new BusinessRuleViolation($missing) : mb_substr($value, 0, $max);
    }

    /**
     * @param  list<DeliveryLine>  $lines
     * @param  string  $toSiteId  site destinataire : chaque article va dans un de ses emplacements autorisés
     * @return array<string, array{quantity: string, warehouse: string}> produit => quantité demandée, en unité de stock, et lieu d'arrivée
     */
    public function requested(array $lines, string $toSiteId): array
    {
        if ($lines === []) {
            throw new BusinessRuleViolation('Ajouter au moins un article.');
        }
        $infos = $this->products->stockInfos(array_map(fn (DeliveryLine $l) => $l->productId, $lines));
        $result = [];
        foreach ($lines as $line) {
            $info = $infos[$line->productId] ?? null;
            if ($info === null || ! $info->isActive) {
                throw new BusinessRuleViolation('Produit introuvable ou inactif.');
            }
            if (isset($result[$line->productId])) {
                throw new BusinessRuleViolation("{$info->name} figure deux fois sur le bon.");
            }
            $quantity = StockUnits::toStock($line->quantity, $line->unit, $info);
            if (! $quantity->isPositive()) {
                throw new BusinessRuleViolation("La quantité demandée de {$info->name} doit être positive.");
            }
            $result[$line->productId] = ['quantity' => $quantity->toDecimal(), 'warehouse' => $this->locations->arrival($toSiteId, $info, $line->location)];
        }

        return $result;
    }
}

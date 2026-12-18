<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\Data\ReceptionData;
use App\Modules\Inventory\Application\Data\ReceptionLine;
use App\Modules\Inventory\Application\DeliveryJournal;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Application\StockUnits;
use App\Modules\Inventory\Domain\DeliveryEventType;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Étape 3 : réception à l'aveugle par le gérant ou l'agent commercial du site, une seule
 * fois par bon, chaque article dans l'emplacement prévu par sa ligne. Le bon état entre en stock (transfer_in) ; les abîmés entrent puis
 * sortent aussitôt en « Perte à réception », pour que la perte soit au journal
 * sans fausser le stock.
 *
 * Une ligne par lot envoyé : son lot et sa DLC viennent de l'envoi et ne se modifient pas. Ils restent
 * facultatifs pour un article parti sans lot (décision du 18/12/2026).
 *
 * Écart = envoyé - reçu (abîmés inclus dans le reçu) : positif, il manque ; négatif, il y a un surplus.
 * Tout écart ou article abîmé ouvre une alerte pour la direction. L'Action ne rend rien et ses messages ne
 * citent jamais les quantités envoyées : l'agent n'apprend pas s'il y a un écart.
 */
final class ReceiveDelivery
{
    public function __construct(
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly ProductLookup $products,
        private readonly RecordStockMovement $movements,
        private readonly DeliveryRules $rules,
        private readonly DeliveryJournal $journal,
        private readonly AlertBook $alerts,
    ) {}

    public function handle(string $actorId, string $deliveryId, ReceptionData $data): void
    {
        $this->rules->ensureCentral();
        $this->rules->ensureReceiver($actorId, $this->rules->find($deliveryId));

        $driver = trim($data->driverName);
        if ($driver === '' || mb_strlen($driver) > 100) {
            throw new BusinessRuleViolation('Le nom du livreur est obligatoire (100 caractères au plus).');
        }
        $receivedAt = CarbonImmutable::instance($data->receivedAt)->utc();

        Transaction::run(function () use ($actorId, $deliveryId, $data, $driver, $receivedAt) {
            $delivery = $this->rules->lock($deliveryId, DeliveryStatus::Sent);
            $this->rules->ensureReceiver($actorId, $delivery);
            $now = CarbonImmutable::now('UTC');
            // L'écran saisit l'heure à la minute près.
            $sentAt = CarbonImmutable::parse((string) $delivery->sent_at, 'UTC');
            if ($receivedAt->greaterThan($now->addMinute()) || $receivedAt->lessThan($sentAt->startOfMinute())) {
                throw new BusinessRuleViolation('La date de réception doit être comprise entre l’envoi et maintenant.');
            }

            $sentLines = [];
            foreach ($this->rules->lines($deliveryId) as $line) {
                $sent = Quantity::of((string) $line->sent_quantity, 'stock');
                if ($sent->isPositive()) {
                    $sentLines[] = [$line, $sent];
                }
            }
            $infos = $this->products->stockInfos(array_map(fn (array $l) => (string) $l[0]->product_id, $sentLines));
            $movements = [];
            $recorded = [];
            $gaps = [];
            $damages = [];

            foreach ($sentLines as [$line, $sent]) {
                $warehouse = (string) $line->to_warehouse_id;
                $info = $infos[(string) $line->product_id] ?? throw new BusinessRuleViolation('Produit introuvable.');
                $label = $line->lot_number === null ? '' : ", lot {$line->lot_number}";
                $entry = $data->lines[(string) $line->id] ?? throw new BusinessRuleViolation("Quantité reçue manquante pour {$info->name}{$label} (0 si rien reçu).");
                [$received, $damaged, $reason] = $this->quantities($entry, $info);
                $values = [
                    'received_quantity' => $received->toDecimal(), 'damaged_quantity' => $damaged->toDecimal(),
                    'damage_reason' => $reason, 'photo_path' => $entry->photoPath,
                ] + ($trace = $this->traceability($line, $entry, $info, $received));
                // Pain : lot et DLC restent sur le bon, mais sa péremption n'est pas suivie en stock (décision du 08/12/2026).
                $lot = $info->productionLine === 'bakery' || $trace['lot_number'] === null || $trace['expires_on'] === null ? null : ['lot_number' => $trace['lot_number'], 'expires_on' => $trace['expires_on']];
                $lots = fn (Quantity $quantity) => $lot === null ? [] : [$lot + ['quantity' => $quantity->toDecimal()]];
                DB::table('stock_transfer_lines')->where('id', $line->id)->update($values + ['version' => (int) $line->version + 1, 'updated_at' => $now]);
                $recorded[] = ['line_id' => (string) $line->id, 'product_id' => $info->id] + $values;

                $good = $received->subtract($damaged);
                if ($good->isPositive()) {
                    $movements[] = new MovementLine($warehouse, $info->id, MovementType::TransferIn, $good->toDecimal(), "Réception {$delivery->number}", lots: $lots($good));
                }
                if ($damaged->isPositive()) {
                    $movements[] = new MovementLine($warehouse, $info->id, MovementType::TransferIn, $damaged->toDecimal(), "Réception {$delivery->number}, abîmés", lots: $lots($damaged));
                    $movements[] = new MovementLine($warehouse, $info->id, MovementType::Out, $damaged->toDecimal(), "Perte à réception : {$reason}", firstLot: $lot, scrap: true, withoutLot: $lot === null);
                    $damages[] = sprintf('%s : envoyé %s, reçu %s, dont abîmés %s (%s)', $info->title().$label, StockUnits::display($sent, $info),
                        StockUnits::display($received, $info), StockUnits::display($damaged, $info), $reason);
                }
                $gap = $sent->subtract($received);
                if (! $gap->isZero()) {
                    $gaps[] = sprintf('%s : envoyé %s, reçu %s, écart %s (%s)', $info->title().$label, StockUnits::display($sent, $info),
                        StockUnits::display($received, $info), StockUnits::display($gap->isNegative() ? $gap->negate() : $gap, $info),
                        $gap->isNegative() ? 'surplus' : 'manquant');
                }
            }

            if ($movements !== []) {
                $this->movements->handle($actorId, $movements, ['type' => 'transfer', 'id' => $deliveryId], $receivedAt, Permissions::DELIVERY_RECEIVE);
            }

            $version = (int) $delivery->version + 1;
            $siteId = (string) $delivery->to_site_id;
            $values = [
                'status' => DeliveryStatus::Received->value, 'received_by' => $actorId, 'driver_name' => $driver,
                'vehicle_plate' => self::optional($data->vehiclePlate, 20), 'comment' => self::optional($data->comment, 2000),
            ];
            DB::table('stock_transfers')->where('id', $deliveryId)->update($values + ['received_at' => $receivedAt, 'version' => $version, 'updated_at' => $now]);

            $after = $values + ['received_at' => $receivedAt->toIso8601ZuluString(), 'lines' => $recorded];
            $this->journal->event($actorId, $deliveryId, DeliveryEventType::Received);
            $this->audit->record($actorId, 'inventory.delivery.received', 'stock_transfers', $deliveryId, $siteId, ['status' => $delivery->status], $after);
            $this->outbox->record('inventory.delivery.received', 'stock_transfers', $deliveryId, $version, $after, $siteId);

            if ($gaps !== [] || $damages !== []) {
                $this->openAlert($actorId, $delivery, $gaps, $damages);
            }
        });
    }

    /** @return array{0: Quantity, 1: Quantity, 2: string|null} reçu, dont abîmés, motif */
    private function quantities(ReceptionLine $entry, ProductStockInfo $info): array
    {
        $received = StockUnits::toStock($entry->received, $entry->unit, $info);
        $damaged = StockUnits::toStock($entry->damaged, $entry->unit, $info);
        if ($received->isNegative() || $damaged->isNegative()) {
            throw new BusinessRuleViolation("Les quantités de {$info->name} ne peuvent pas être négatives.");
        }
        if ($received->subtract($damaged)->isNegative()) {
            throw new BusinessRuleViolation("{$info->name} : les abîmés sont inclus dans la quantité reçue et ne peuvent pas la dépasser.");
        }
        if (! $damaged->isPositive()) {
            return [$received, $damaged, null];
        }
        $reason = self::optional($entry->damageReason, 200)
            ?? throw new BusinessRuleViolation("Indiquer le motif des articles abîmés pour {$info->name}.");

        return [$received, $damaged, $reason];
    }

    /** @return array{lot_number: string|null, expires_on: string|null} ceux de l'envoi ; sinon, saisie facultative pour un périssable reçu */
    private function traceability(stdClass $line, ReceptionLine $entry, ProductStockInfo $info, Quantity $received): array
    {
        if ($line->lot_number !== null) {
            return ['lot_number' => (string) $line->lot_number, 'expires_on' => (string) $line->expires_on];
        }
        if (! $info->isPerishable || ! $received->isPositive()) {
            return ['lot_number' => null, 'expires_on' => null];
        }

        return ['lot_number' => self::optional($entry->lotNumber, 50), 'expires_on' => $entry->expiresOn];
    }

    /**
     * @param  list<string>  $gaps
     * @param  list<string>  $damages
     */
    private function openAlert(string $actorId, stdClass $delivery, array $gaps, array $damages): void
    {
        $this->alerts->open(
            $actorId, $gaps !== [] ? 'gap' : 'damage', $gaps !== [] ? 'high' : 'medium', (string) $delivery->to_site_id,
            implode("\n", [...$gaps, ...$damages]),
            ['type' => 'transfer', 'id' => (string) $delivery->id, 'number' => (string) $delivery->number],
        );
    }

    private static function optional(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\Data\ReceptionData;
use App\Modules\Inventory\Application\Data\ReceptionLine;
use App\Modules\Inventory\Application\DeliveryJournal;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Application\StockUnits;
use App\Modules\Inventory\Domain\AlertStatus;
use App\Modules\Inventory\Domain\DeliveryEventType;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Étape 3 : réception à l'aveugle par l'agent commercial du site, une seule fois
 * par bon. Le bon état entre en stock (transfer_in) ; les abîmés entrent puis
 * sortent aussitôt en « Perte à réception », pour que la perte soit au journal
 * sans fausser le stock.
 *
 * Écart = envoyé - reçu (abîmés inclus dans le reçu). Un écart ou des abîmés
 * ouvrent une alerte pour la direction. L'Action ne rend rien et ses messages ne
 * citent jamais les quantités envoyées : l'agent n'apprend pas s'il y a un écart.
 */
final class ReceiveDelivery
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly ProductLookup $products,
        private readonly RecordStockMovement $movements,
        private readonly DeliveryRules $rules,
        private readonly DeliveryJournal $journal,
        private readonly CodeGenerator $codes,
    ) {}

    public function handle(string $actorId, string $deliveryId, ReceptionData $data): void
    {
        $this->rules->ensureCentral();
        $this->authorizer->ensure($actorId, Permissions::DELIVERY_RECEIVE, (string) $this->rules->find($deliveryId)->to_site_id);

        $driver = trim($data->driverName);
        if ($driver === '' || mb_strlen($driver) > 100) {
            throw new BusinessRuleViolation('Le nom du livreur est obligatoire (100 caractères au plus).');
        }
        $receivedAt = CarbonImmutable::instance($data->receivedAt)->utc();

        Transaction::run(function () use ($actorId, $deliveryId, $data, $driver, $receivedAt) {
            $delivery = $this->rules->lock($deliveryId, DeliveryStatus::Sent);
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
            $warehouse = (string) $delivery->to_warehouse_id;
            $movements = [];
            $recorded = [];
            $gaps = [];
            $damages = [];

            foreach ($sentLines as [$line, $sent]) {
                $info = $infos[(string) $line->product_id] ?? throw new BusinessRuleViolation('Produit introuvable.');
                $entry = $data->lines[(string) $line->id] ?? throw new BusinessRuleViolation("Quantité reçue manquante pour {$info->name} (0 si rien reçu).");
                [$received, $damaged, $reason] = $this->quantities($entry, $info);
                $values = [
                    'received_quantity' => $received->toDecimal(), 'damaged_quantity' => $damaged->toDecimal(),
                    'damage_reason' => $reason, 'photo_path' => $entry->photoPath,
                ] + $this->traceability($entry, $info, $received);
                DB::table('stock_transfer_lines')->where('id', $line->id)->update($values + ['version' => (int) $line->version + 1, 'updated_at' => $now]);
                $recorded[] = ['line_id' => (string) $line->id, 'product_id' => $info->id] + $values;

                $good = $received->subtract($damaged);
                if ($good->isPositive()) {
                    $movements[] = new MovementLine($warehouse, $info->id, MovementType::TransferIn, $good->toDecimal(), "Réception {$delivery->number}");
                }
                if ($damaged->isPositive()) {
                    $movements[] = new MovementLine($warehouse, $info->id, MovementType::TransferIn, $damaged->toDecimal(), "Réception {$delivery->number}, abîmés");
                    $movements[] = new MovementLine($warehouse, $info->id, MovementType::Out, $damaged->toDecimal(), "Perte à réception : {$reason}");
                    $damages[] = sprintf('%s : abîmés %s (%s)', $info->name, StockUnits::display($damaged, $info), $reason);
                }
                $gap = $sent->subtract($received);
                if (! $gap->isZero()) {
                    $gaps[] = sprintf('%s : envoyé %s, reçu %s, écart %s', $info->name, StockUnits::display($sent, $info),
                        StockUnits::display($received, $info), StockUnits::display($gap, $info));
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

    /** @return array{lot_number: string|null, expires_on: string|null} obligatoires pour un périssable reçu */
    private function traceability(ReceptionLine $entry, ProductStockInfo $info, Quantity $received): array
    {
        if (! $info->isPerishable || ! $received->isPositive()) {
            return ['lot_number' => null, 'expires_on' => null];
        }
        $lot = self::optional($entry->lotNumber, 50);
        if ($lot === null || $entry->expiresOn === null) {
            throw new BusinessRuleViolation("{$info->name} est périssable : indiquer le lot et la DLC.");
        }

        return ['lot_number' => $lot, 'expires_on' => $entry->expiresOn];
    }

    /**
     * @param  list<string>  $gaps
     * @param  list<string>  $damages
     */
    private function openAlert(string $actorId, stdClass $delivery, array $gaps, array $damages): void
    {
        $id = Id::generate();
        $now = now('UTC');
        $siteId = (string) $delivery->to_site_id;
        $values = [
            'number' => $this->codes->alert(),
            'type' => $gaps !== [] ? 'gap' : 'damage',
            'severity' => $gaps !== [] ? 'high' : 'medium',
            'status' => AlertStatus::New->value,
            'transfer_id' => (string) $delivery->id,
            'detail' => implode("\n", [...$gaps, ...$damages]),
        ];
        DB::table('alerts')->insert($values + [
            'id' => $id, 'site_id' => $siteId, 'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
        ]);
        $this->audit->record($actorId, 'inventory.alert.opened', 'alerts', $id, $siteId, null, $values);
        $this->outbox->record('inventory.alert.opened', 'alerts', $id, 1, $values, $siteId);
    }

    private static function optional(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}

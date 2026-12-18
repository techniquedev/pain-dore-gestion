<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\ProductionBook;
use App\Modules\Production\Domain\OrderStatus;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Commande d'un client, transmise à l'atelier du site choisi. Le responsable de production de ce site la saisit,
 * la modifie et l'annule ; en son absence, une caissière la saisit, en le confirmant. Aucun montant : c'est une demande de
 * production, la vente passe par la caisse.
 */
final class SaveOrder
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly ProductionBook $book,
        private readonly CodeGenerator $codes,
        private readonly AuditTrail $audit,
        private readonly Outbox $outbox,
    ) {}

    /**
     * @param  array<string, int>  $quantities  produit => pièces
     * @return array{id: string, number: string}
     */
    public function create(string $actorId, string $siteId, string $customer, string $deliverOn, array $quantities, ?string $comment = null, bool $managerAbsent = false): array
    {
        $this->codes->ensureAvailable();
        $manages = $this->authorizer->allows($actorId, Permissions::ORDER_MANAGE, $siteId);
        if (! $manages) {
            // La caissière commande à tout site de production, quel que soit le sien.
            if (! $this->authorizer->holdsAnywhere($actorId, Permissions::ORDER_CREATE)) {
                throw new AuthorizationException('Permission refusée : '.Permissions::ORDER_CREATE);
            }
            if (! $managerAbsent) {
                throw new BusinessRuleViolation('Le responsable de production saisit les commandes. En son absence, cocher « Responsable de production absent ».');
            }
        }
        $values = $this->values($siteId, $customer, $deliverOn, $quantities, $comment) + ['status' => OrderStatus::Open->value, 'manager_absent' => ! $manages];
        $lines = $this->lines($siteId, $quantities);

        return Transaction::run(function () use ($actorId, $values, $lines) {
            $id = Id::generate();
            $number = $this->codes->order();
            DB::table('production_orders')->insert(['id' => $id, 'number' => $number] + $values + $this->book->common($actorId));
            foreach ($lines as $line) {
                DB::table('production_order_lines')->insert(['id' => Id::generate(), 'order_id' => $id] + $line + $this->book->common($actorId));
            }
            $after = ['number' => $number] + $values + ['lines' => array_column($lines, 'quantity', 'product_id')];
            $this->audit->record($actorId, 'production.order.created', 'production_orders', $id, $values['site_id'], null, $after);
            $this->outbox->record('production.order.created', 'production_orders', $id, 1, $after, $values['site_id']);

            return ['id' => $id, 'number' => $number];
        });
    }

    /**
     * Une ligne inchangée garde son état « prête ».
     *
     * @param  array<string, int>  $quantities  produit => pièces
     */
    public function update(string $actorId, string $orderId, string $siteId, string $customer, string $deliverOn, array $quantities, ?string $comment = null): void
    {
        $this->ensureManages($actorId, $orderId);
        $this->authorizer->ensure($actorId, Permissions::ORDER_MANAGE, $siteId);
        $lines = $this->lines($siteId, $quantities);

        Transaction::run(function () use ($actorId, $orderId, $siteId, $customer, $deliverOn, $quantities, $comment, $lines) {
            $order = $this->lock($orderId);
            $this->authorizer->ensure($actorId, Permissions::ORDER_MANAGE, (string) $order->site_id);
            $values = $this->values($siteId, $customer, $deliverOn, $quantities, $comment, (string) $order->deliver_on);
            $before = DB::table('production_order_lines')->where('order_id', $orderId)->get()->keyBy('product_id');
            DB::table('production_order_lines')->where('order_id', $orderId)->delete();
            $ready = 0;
            foreach ($lines as $line) {
                $old = $before->get($line['product_id']);
                $kept = $old !== null && $old->ready_at !== null && (int) $old->quantity === $line['quantity'] && (string) $order->site_id === $siteId;
                $ready += $kept ? 1 : 0;
                DB::table('production_order_lines')->insert(['id' => Id::generate(), 'order_id' => $orderId] + $line
                    + ($kept ? ['ready_at' => $old->ready_at, 'ready_by' => $old->ready_by] : []) + $this->book->common($actorId));
            }
            $this->change($actorId, $order, 'updated', $values + [
                'status' => ($ready === count($lines) ? OrderStatus::Ready : OrderStatus::Open)->value,
            ], ['lines' => array_column($lines, 'quantity', 'product_id')]);
        });
    }

    public function cancel(string $actorId, string $orderId, string $reason): void
    {
        $this->ensureManages($actorId, $orderId);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new BusinessRuleViolation('Le motif de l’annulation est obligatoire (500 caractères au plus).');
        }
        Transaction::run(function () use ($actorId, $orderId, $reason) {
            $order = $this->lock($orderId);
            $this->authorizer->ensure($actorId, Permissions::ORDER_MANAGE, (string) $order->site_id);
            $this->change($actorId, $order, 'cancelled', ['status' => OrderStatus::Cancelled->value, 'cancel_reason' => $reason]);
        });
    }

    /** Le boulanger ou le pâtissier du site marque sa ligne prête ; la commande l'est quand toutes le sont. */
    public function ready(string $actorId, string $lineId): void
    {
        Transaction::run(function () use ($actorId, $lineId) {
            $orderId = DB::table('production_order_lines')->where('id', $lineId)->value('order_id') ?? throw new BusinessRuleViolation('Ligne de commande inconnue.');
            $order = $this->lock((string) $orderId);
            $line = DB::table('production_order_lines')->where('id', $lineId)->first() ?? throw new BusinessRuleViolation('Ligne de commande inconnue.');
            $this->authorizer->ensure($actorId, ProductionLine::from((string) $line->line)->permission(), (string) $order->site_id);
            if ($line->ready_at !== null) {
                return;
            }
            DB::table('production_order_lines')->where('id', $lineId)->update([
                'ready_at' => now('UTC'), 'ready_by' => $actorId, 'version' => (int) $line->version + 1, 'updated_at' => now('UTC'),
            ]);
            $open = DB::table('production_order_lines')->where('order_id', $orderId)->whereNull('ready_at')->exists();
            $this->change($actorId, $order, 'line_ready', ['status' => ($open ? OrderStatus::Open : OrderStatus::Ready)->value], ['product_id' => (string) $line->product_id]);
        });
    }

    /** Une commande se gère depuis son site de production. */
    private function ensureManages(string $actorId, string $orderId): void
    {
        $siteId = DB::table('production_orders')->where('id', $orderId)->value('site_id') ?? throw new BusinessRuleViolation('Commande inconnue.');
        $this->authorizer->ensure($actorId, Permissions::ORDER_MANAGE, (string) $siteId);
    }

    private function lock(string $orderId): stdClass
    {
        $order = DB::table('production_orders')->where('id', $orderId)->lockForUpdate()->first() ?? throw new BusinessRuleViolation('Commande inconnue.');
        if ($order->status === OrderStatus::Cancelled->value) {
            throw new BusinessRuleViolation("La commande {$order->number} est annulée.");
        }

        return $order;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $extra  détail joint à l'audit et à l'outbox
     */
    private function change(string $actorId, stdClass $order, string $action, array $values, array $extra = []): void
    {
        $version = (int) $order->version + 1;
        DB::table('production_orders')->where('id', $order->id)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
        $siteId = (string) ($values['site_id'] ?? $order->site_id);
        $before = array_intersect_key((array) $order, $values);
        $this->audit->record($actorId, "production.order.{$action}", 'production_orders', (string) $order->id, $siteId, $before, $values + $extra);
        $this->outbox->record("production.order.{$action}", 'production_orders', (string) $order->id, $version, $values + $extra, $siteId);
    }

    /**
     * @param  array<string, int>  $quantities
     * @param  string|null  $kept  date déjà enregistrée : elle peut rester, même passée
     * @return array{site_id: string, customer: string, deliver_on: string, comment: string|null}
     */
    private function values(string $siteId, string $customer, string $deliverOn, array $quantities, ?string $comment, ?string $kept = null): array
    {
        $customer = trim($customer);
        if ($customer === '' || mb_strlen($customer) > 150) {
            throw new BusinessRuleViolation('Le nom du client est obligatoire (150 caractères au plus).');
        }
        if ($deliverOn < $this->book->today() && $deliverOn !== $kept) {
            throw new BusinessRuleViolation('La date de livraison est déjà passée.');
        }
        if ($quantities === []) {
            throw new BusinessRuleViolation('Ajouter au moins un produit.');
        }
        $comment = trim((string) $comment);

        return ['site_id' => $siteId, 'customer' => $customer, 'deliver_on' => $deliverOn, 'comment' => $comment === '' ? null : mb_substr($comment, 0, 500)];
    }

    /**
     * @param  array<string, int>  $quantities
     * @return list<array{product_id: string, line: string, position: int, quantity: int}>
     */
    private function lines(string $siteId, array $quantities): array
    {
        $infos = $this->book->producible($siteId, $quantities);
        $lines = [];
        foreach ($quantities as $productId => $quantity) {
            if ($quantity <= 0) {
                throw new BusinessRuleViolation("{$infos[$productId]->title()} : quantité invalide.");
            }
            $lines[] = ['product_id' => (string) $productId, 'line' => (string) $infos[$productId]->productionLine, 'position' => count($lines), 'quantity' => $quantity];
        }

        return $lines;
    }
}

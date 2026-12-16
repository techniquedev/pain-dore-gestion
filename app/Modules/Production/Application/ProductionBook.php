<?php

declare(strict_types=1);

namespace App\Modules\Production\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Production\Application\Data\MaterialInput;
use App\Modules\Production\Domain\BatchStatus;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Application\Contracts\StockMove;
use App\Modules\Shared\Application\Contracts\WorkshopStock;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Contrôles et écritures communs aux Actions de production (fabrication, lots, changements de statut). */
final class ProductionBook
{
    /** reference_type des mouvements de stock. */
    public const RUN = 'production_run';

    public const BATCH = 'production_batch';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly CodeGenerator $codes,
        private readonly ProductLookup $products,
        private readonly WorkshopStock $stock,
        private readonly Sites $sites,
        private readonly AlertBook $alerts,
        private readonly Accounts $accounts,
    ) {}

    /** @return list<string> sites actifs où l'utilisateur a ce droit */
    public function sitesWith(string $userId, string $permission): array
    {
        return array_values(array_column(array_filter(
            $this->sites->all(), fn (array $s) => $s['is_active'] && $this->authorizer->allows($userId, $permission, $s['id']),
        ), 'id'));
    }

    /**
     * Ateliers où l'utilisateur peut produire.
     *
     * @param  list<ProductionLine>  $lines
     * @return list<array{id: string, code: string, name: string, site_id: string, line: string}>
     */
    public function workshops(string $userId, array $lines): array
    {
        $result = [];
        foreach ($lines as $line) {
            $result = [...$result, ...$this->stock->workshops($this->sitesWith($userId, $line->permission()), [$line->value])];
        }

        return $result;
    }

    /**
     * @param  list<ProductionLine>  $lines
     * @return array{id: string, code: string, name: string, site_id: string, line: string}
     */
    public function workshop(string $userId, string $workshopId, array $lines): array
    {
        $this->codes->ensureAvailable();
        $workshops = $this->workshops($userId, $lines);
        if ($workshops === []) {
            throw new AuthorizationException('Aucun atelier pour cet utilisateur.');
        }
        foreach ($workshops as $workshop) {
            if ($workshop['id'] === $workshopId) {
                return $workshop;
            }
        }
        throw new BusinessRuleViolation('Choisir un de vos ateliers.');
    }

    /**
     * Matières consommées, converties en unité de stock.
     *
     * @param  list<MaterialInput>  $inputs
     * @return array<string, array{info: ProductStockInfo, quantity: string}> par matière
     */
    public function inputs(array $inputs): array
    {
        if ($inputs === []) {
            throw new BusinessRuleViolation('Indiquer les matières consommées.');
        }
        $infos = $this->products->stockInfos(array_map(fn (MaterialInput $i) => $i->productId, $inputs));
        $result = [];
        foreach ($inputs as $input) {
            $info = $infos[$input->productId] ?? null;
            if ($info === null || ! $info->isActive || $info->type !== 'raw') {
                throw new BusinessRuleViolation('Matière première introuvable ou inactive.');
            }
            if (isset($result[$info->id])) {
                throw new BusinessRuleViolation("{$info->name} est en double.");
            }
            $quantity = $info->toStock($input->quantity, $input->unit);
            if (! $quantity->isPositive()) {
                throw new BusinessRuleViolation("Quantité invalide pour {$info->name}.");
            }
            $result[$info->id] = ['info' => $info, 'quantity' => $quantity->toDecimal()];
        }

        return $result;
    }

    /**
     * Produits fabriqués : finis, actifs, de la ligne de l'atelier, en pièces entières.
     *
     * @param  array<string, int>  $pieces  produit => pièces
     * @return array<string, ProductStockInfo>
     */
    public function outputs(array $pieces, string $line): array
    {
        if ($pieces === []) {
            throw new BusinessRuleViolation('Indiquer au moins une quantité produite.');
        }
        $infos = $this->products->stockInfos(array_keys($pieces));
        foreach ($pieces as $id => $count) {
            $info = $infos[$id] ?? null;
            if ($info === null || ! $info->isActive || $info->productionLine !== $line) {
                throw new BusinessRuleViolation('Ce produit ne se fabrique pas dans cet atelier.');
            }
            if ($count <= 0) {
                throw new BusinessRuleViolation("Quantité invalide pour {$info->title()}.");
            }
        }

        return $infos;
    }

    public function finishedGoods(string $siteId): string
    {
        return $this->stock->finishedGoods($siteId) ?? throw new BusinessRuleViolation('Ce site n’a pas d’emplacement « Stock produits finis ».');
    }

    /**
     * Enregistre la fabrication et sort les matières du stock de l'atelier.
     * Le boulanger déclare ce qu'il a utilisé, pas ce qu'il a reçu : au-delà du stock de l'atelier,
     * le stock descend à 0 et l'excédent est noté « consommé sans sortie » (voir unissuedAlert()).
     *
     * @param  array{id: string, site_id: string, line: string}  $workshop
     * @param  array<string, array{info: ProductStockInfo, quantity: string}>  $inputs
     * @param  array<string, string>|null  $expected  consommation théorique par matière
     * @param  array<string, mixed>  $values
     */
    public function run(string $actorId, string $permission, array $workshop, array $inputs, ?array $expected, string $label, array $values): string
    {
        $id = Id::generate();
        $common = $this->common($actorId);
        $values = ['line' => $workshop['line'], 'workshop_id' => $workshop['id']] + $values;
        DB::table('production_runs')->insert(['id' => $id, 'site_id' => $workshop['site_id'], 'produced_at' => now('UTC')] + $values + $common);
        $consumed = [];
        $unissued = [];
        $moves = [];
        // Matière de la recette non déclarée : consommée 0, pour que l'écart reste lisible sur le lot.
        foreach (array_diff_key($expected ?? [], $inputs) as $productId => $quantity) {
            DB::table('production_run_inputs')->insert([
                'id' => Id::generate(), 'run_id' => $id, 'product_id' => $productId, 'quantity' => '0', 'expected_quantity' => $quantity,
            ] + $common);
        }
        $levels = $this->stock->levels($workshop['id']);
        foreach ($inputs as $productId => $input) {
            $available = $levels[$productId] ?? '0';
            $taken = ! isset($values['workshop_issue_id']) && Decimal::compare($input['quantity'], $available) > 0
                ? $available : $input['quantity'];
            $excess = Decimal::sub($input['quantity'], $taken);
            DB::table('production_run_inputs')->insert([
                'id' => Id::generate(), 'run_id' => $id, 'product_id' => $productId, 'quantity' => $input['quantity'], 'unissued_quantity' => $excess,
                'expected_quantity' => $expected === null ? null : ($expected[$productId] ?? '0'),
            ] + $common);
            $consumed[$productId] = $input['quantity'];
            if (Decimal::compare($excess, '0') > 0) {
                $unissued[$productId] = $excess;
            }
            if (Decimal::compare($taken, '0') > 0) {
                $moves[] = new StockMove($workshop['id'], $productId, false, $taken, $label);
            }
        }
        if ($moves !== []) {
            $this->stock->move($actorId, $permission, $moves, ['type' => self::RUN, 'id' => $id]);
        }

        $after = $values + ['inputs' => $consumed] + ($unissued === [] ? [] : ['unissued' => $unissued]);
        $this->audit->record($actorId, 'production.run.recorded', 'production_runs', $id, $workshop['site_id'], null, $after);
        $this->outbox->record('production.run.recorded', 'production_runs', $id, 1, $after, $workshop['site_id']);

        return $id;
    }

    /**
     * Alerte direction pour les matières consommées sans sortie de stock : matière, quantité, lot, boulanger.
     *
     * @param  array{id: string, site_id: string, name?: string}  $workshop
     * @param  array{type: string, id: string, number: string}  $batch  premier lot de la fabrication
     * @param  list<string>  $numbers  tous les lots de la fabrication
     */
    public function unissuedAlert(string $actorId, string $runId, array $workshop, array $batch, array $numbers): void
    {
        $rows = DB::table('production_run_inputs')->where('run_id', $runId)->where('unissued_quantity', '>', 0)->orderBy('id')->get(['product_id', 'unissued_quantity']);
        if ($rows->isEmpty()) {
            return;
        }
        $infos = $this->products->stockInfos(array_values($rows->map(fn (stdClass $r) => (string) $r->product_id)->all()));
        $lines = array_values($rows->map(function (stdClass $r) use ($infos) {
            $info = $infos[(string) $r->product_id] ?? null;

            return sprintf('%s : %s consommé sans sortie', $info->name ?? 'Matière inconnue', $info?->display((string) $r->unissued_quantity) ?? (string) $r->unissued_quantity);
        })->all());
        $baker = $this->accounts->names([$actorId])[$actorId] ?? 'Utilisateur inconnu';
        $this->alerts->open($actorId, 'unissued_consumption', 'high', $workshop['site_id'], sprintf(
            "Lot %s, %s, déclaré par %s : stock de l’atelier insuffisant.\n%s",
            implode(', ', $numbers), $workshop['name'] ?? 'atelier', $baker, implode("\n", $lines),
        ), $batch);
    }

    /**
     * Crée un lot au statut « Créé ». $finished : pas de cuisson suivie, tout est conforme.
     *
     * @param  array{id: string, site_id: string, line: string}  $workshop
     * @param  array<string, int>  $pieces  produit => pièces
     * @param  array<string, ProductStockInfo>  $infos
     */
    public function batch(string $actorId, string $runId, string $number, array $workshop, array $pieces, array $infos, ?string $expiresOn, bool $finished = false): string
    {
        $id = Id::generate();
        $common = $this->common($actorId);
        $values = [
            'number' => $number, 'run_id' => $runId, 'line' => $workshop['line'],
            'category' => $infos[(string) array_key_first($pieces)]->category ?? ProductionLine::from($workshop['line'])->label(),
            'status' => BatchStatus::Created->value, 'manufactured_on' => $this->today(), 'expires_on' => $expiresOn,
            'shaped_total' => array_sum($pieces), 'kneaded_by' => $actorId,
        ] + ($finished ? ['good_total' => array_sum($pieces), 'scrap_total' => 0] : []);
        DB::table('production_batches')->insert(['id' => $id, 'site_id' => $workshop['site_id']] + $values + $common);
        $position = 0;
        foreach ($pieces as $productId => $count) {
            DB::table('production_batch_lines')->insert([
                'id' => Id::generate(), 'batch_id' => $id, 'product_id' => $productId, 'position' => $position++,
                'unit_weight_grams' => $infos[$productId]->unitWeightGrams, 'shaped_quantity' => $count, 'good_quantity' => $finished ? $count : null,
            ] + $common);
        }
        $after = $values + ['lines' => $pieces];
        $this->audit->record($actorId, 'production.batch.created', 'production_batches', $id, $workshop['site_id'], null, $after);
        $this->outbox->record('production.batch.created', 'production_batches', $id, 1, $after, $workshop['site_id']);

        return $id;
    }

    /** Verrouille un lot de boulangerie, après contrôle du droit et du statut. */
    public function lockBakery(string $actorId, string $batchId, BatchStatus $expected): stdClass
    {
        $batch = DB::table('production_batches')->where('id', $batchId)->lockForUpdate()->first() ?? throw new BusinessRuleViolation('Lot inconnu.');
        $this->authorizer->ensure($actorId, ProductionLine::Bakery->permission(), (string) $batch->site_id);
        $status = BatchStatus::from((string) $batch->status);
        if ($batch->line !== ProductionLine::Bakery->value || $status !== $expected) {
            throw new BusinessRuleViolation("Le lot {$batch->number} est au statut « {$status->label()} ».");
        }

        return $batch;
    }

    /** @param array{dough_grams: string, eps: string, yield_per_bag: string} $values */
    public function recordYield(string $actorId, string $runId, string $siteId, array $values): void
    {
        $version = (int) DB::table('production_runs')->where('id', $runId)->value('version') + 1;
        DB::table('production_runs')->where('id', $runId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
        $this->audit->record($actorId, 'production.run.yield_recorded', 'production_runs', $runId, $siteId, null, $values);
        $this->outbox->record('production.run.yield_recorded', 'production_runs', $runId, $version, $values, $siteId);
    }

    /**
     * Passe un lot au statut suivant, avec audit et outbox.
     *
     * @param  array<string, mixed>  $values
     */
    public function advance(string $actorId, string $batchId, BatchStatus $to, array $values = []): void
    {
        $batch = DB::table('production_batches')->where('id', $batchId)->first(['status', 'version', 'site_id']) ?? throw new BusinessRuleViolation('Lot inconnu.');
        $version = (int) $batch->version + 1;
        $values = ['status' => $to->value] + $values;
        DB::table('production_batches')->where('id', $batchId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
        $this->audit->record($actorId, "production.batch.{$to->value}", 'production_batches', $batchId, (string) $batch->site_id, ['status' => $batch->status], $values);
        $this->outbox->record("production.batch.{$to->value}", 'production_batches', $batchId, $version, $values, (string) $batch->site_id);
    }

    /**
     * « Mis en stock » puis « Clôturé » : les pièces conformes entrent au stock produits finis.
     *
     * @param  array<string, int>  $good  produit => pièces conformes
     */
    public function stockAndClose(string $actorId, string $permission, string $batchId, string $siteId, array $good, string $label): void
    {
        $warehouse = $this->finishedGoods($siteId);
        $batch = DB::table('production_batches')->where('id', $batchId)->first(['number', 'expires_on']) ?? throw new BusinessRuleViolation('Lot inconnu.');
        $expiresOn = $batch->expires_on === null ? null : (string) $batch->expires_on;
        $moves = [];
        foreach ($good as $productId => $count) {
            if ($count > 0) {
                $moves[] = new StockMove($warehouse, $productId, true, (string) $count, $label, (string) $batch->number, $expiresOn);
            }
        }
        if ($moves !== []) {
            $this->stock->move($actorId, $permission, $moves, ['type' => self::BATCH, 'id' => $batchId]);
        }
        $this->advance($actorId, $batchId, BatchStatus::Stocked);
        $this->advance($actorId, $batchId, BatchStatus::Closed);
    }

    /** Jour de Porto-Novo, AAAA-MM-JJ. */
    public function today(): string
    {
        return now((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'))->format('Y-m-d');
    }

    public static function comment(?string $comment): ?string
    {
        $comment = trim((string) $comment);

        return $comment === '' ? null : mb_substr($comment, 0, 2000);
    }

    /** @return array<string, mixed> */
    public function common(string $actorId): array
    {
        return ['version' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'), 'created_by' => $actorId];
    }
}

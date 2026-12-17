<?php

declare(strict_types=1);

namespace App\Modules\Production\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Data\BakingEntry;
use App\Modules\Production\Application\Data\MaterialInput;
use App\Modules\Production\Domain\BatchStatus;
use App\Modules\Production\Domain\Gap;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Production\Domain\ScrapReason;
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
        return array_values(array_column(array_filter($this->sites->all(), fn (array $s) => $s['is_active'] && $this->allows($userId, $permission, $s['id'])), 'id'));
    }

    /** Le responsable de production consulte tous les sites, quel que soit celui de son compte. */
    public function allows(string $userId, string $permission, string $siteId): bool
    {
        return $this->authorizer->allows($userId, $permission, $siteId)
            || ($permission === Permissions::PRODUCTION_VIEW && $this->authorizer->holdsAnywhere($userId, Permissions::PRODUCTION_VIEW_ALL_SITES));
    }

    /** Droit tenu une fois pour tous les sites (objectifs, commandes). */
    public function ensureAnywhere(string $userId, string $permission): void
    {
        if (! $this->authorizer->holdsAnywhere($userId, $permission)) {
            throw new AuthorizationException("Permission refusée : {$permission}");
        }
    }

    /**
     * Sites de production : ceux qui ont un atelier de boulangerie ou de pâtisserie (fiche du site).
     *
     * @return array<string, array{id: string, label: string, lines: list<string>}>
     */
    public function productionSites(): array
    {
        $sites = array_column(array_filter($this->sites->all(), fn (array $s) => $s['is_active']), null, 'id');
        $result = [];
        foreach ($this->stock->workshops(array_keys($sites), array_column(ProductionLine::planned(), 'value')) as $w) {
            $result[$w['site_id']] ??= ['id' => $w['site_id'], 'label' => "{$sites[$w['site_id']]['code']} · {$sites[$w['site_id']]['name']}", 'lines' => []];
            $result[$w['site_id']]['lines'][] = $w['line'];
        }
        uasort($result, fn (array $a, array $b) => $a['label'] <=> $b['label']);

        return $result;
    }

    /**
     * Produits qu'un site peut fabriquer, pour un objectif ou une commande.
     *
     * @param  array<string, int>  $pieces  produit => pièces
     * @return array<string, ProductStockInfo>
     */
    public function producible(string $siteId, array $pieces): array
    {
        $site = $this->productionSites()[$siteId] ?? throw new BusinessRuleViolation('Choisir un site de production.');
        $infos = $this->products->stockInfos(array_keys($pieces));
        foreach (array_keys($pieces) as $id) {
            $info = $infos[$id] ?? null;
            if ($info === null || ! $info->isActive || ! in_array($info->productionLine, $site['lines'], true)) {
                throw new BusinessRuleViolation(($info === null ? 'Ce produit' : $info->title())." ne se fabrique pas sur le site {$site['label']}.");
            }
        }

        return $infos;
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

    /**
     * Enregistre la fabrication et sort les matières du stock de l'atelier.
     * L'atelier déclare ce qu'il a utilisé, pas ce qu'il a reçu : au-delà du stock de l'atelier,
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
            $taken = Decimal::compare($input['quantity'], $available) > 0 ? $available : $input['quantity'];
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
     * Alerte pour les matières consommées sans sortie de stock : matière, quantité, lot, boulanger.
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
     * Crée un lot : pâtons du boulanger, ou production déjà cuite et triée de la pâtisserie ($results).
     *
     * @param  array{id: string, site_id: string, line: string}  $workshop
     * @param  array<string, int>  $pieces  produit => pièces
     * @param  array<string, ProductStockInfo>  $infos
     * @param  array<string, BakingEntry>|null  $results  par produit ; null : reste à cuire
     */
    public function batch(string $actorId, string $runId, string $number, array $workshop, array $pieces, array $infos, ?string $expiresOn, ?array $results = null, ?string $maxScrap = null): string
    {
        $good = $results === null ? null : array_sum(array_map(fn (BakingEntry $r) => $r->good, $results));
        $id = Id::generate();
        $common = $this->common($actorId);
        $values = [
            'number' => $number, 'run_id' => $runId, 'line' => $workshop['line'],
            'category' => $infos[(string) array_key_first($pieces)]->category ?? ProductionLine::from($workshop['line'])->label(),
            'status' => ($good === null ? BatchStatus::Created : ($good === 0 ? BatchStatus::Closed : BatchStatus::Baked))->value, 'manufactured_on' => $this->today(), 'expires_on' => $expiresOn,
            'shaped_total' => array_sum($pieces), 'kneaded_by' => $actorId,
        ] + ($good === null ? [] : [
            'good_total' => $good, 'scrap_total' => array_sum($pieces) - $good, 'max_scrap_percent' => $maxScrap,
            'baked_by' => $actorId, 'baked_at' => now('UTC'),
        ]);
        DB::table('production_batches')->insert(['id' => $id, 'site_id' => $workshop['site_id']] + $values + $common);
        $position = 0;
        foreach ($pieces as $productId => $count) {
            DB::table('production_batch_lines')->insert([
                'id' => Id::generate(), 'batch_id' => $id, 'product_id' => $productId, 'position' => $position++,
                'unit_weight_grams' => $infos[$productId]->unitWeightGrams, 'shaped_quantity' => $count, 'good_quantity' => $results === null ? null : $results[$productId]->good,
            ] + $common);
        }
        $after = $values + ['lines' => $pieces];
        $this->audit->record($actorId, 'production.batch.created', 'production_batches', $id, $workshop['site_id'], null, $after);
        $this->outbox->record('production.batch.created', 'production_batches', $id, 1, $after, $workshop['site_id']);

        return $id;
    }

    /** Verrouille un lot, après contrôle du droit (null : celui de la répartition de sa ligne) et du statut. */
    public function lock(string $actorId, string $batchId, BatchStatus $expected, ?string $permission = null): stdClass
    {
        $batch = DB::table('production_batches')->where('id', $batchId)->lockForUpdate()->first() ?? throw new BusinessRuleViolation('Lot inconnu.');
        $this->authorizer->ensure($actorId, $permission ?? ProductionLine::from((string) $batch->line)->dispatchPermission(), (string) $batch->site_id);
        $status = BatchStatus::from((string) $batch->status);
        if ($status !== $expected) {
            throw new BusinessRuleViolation("Le lot {$batch->number} est au statut « {$status->label()} ».");
        }

        return $batch;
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
     * Enregistre les rebuts d'un format : motif et photo obligatoires.
     *
     * @param  array<string, int>  $reasons  cumul par motif
     * @return int rebuts du format
     */
    public function scraps(string $actorId, string $lineId, BakingEntry $entry, string $title, array &$reasons): int
    {
        foreach ($entry->scraps as $scrap) {
            $note = trim((string) $scrap->note);
            DB::table('production_scraps')->insert([
                'id' => Id::generate(), 'batch_line_id' => $lineId, 'quantity' => $scrap->quantity, 'reason' => $scrap->reason->value,
                'note' => $note === '' ? null : mb_substr($note, 0, 200), 'photo_path' => (string) $scrap->photoPath,
            ] + $this->common($actorId));
            $reasons[$scrap->reason->value] = ($reasons[$scrap->reason->value] ?? 0) + $scrap->quantity;
        }

        return self::scrapped($entry, $title);
    }

    /** Contrôle les rebuts d'un format et en donne le total. */
    public static function scrapped(BakingEntry $entry, string $title): int
    {
        $total = 0;
        if ($entry->good < 0) {
            throw new BusinessRuleViolation("{$title} : quantité conforme invalide.");
        }
        foreach ($entry->scraps as $scrap) {
            if ($scrap->quantity <= 0) {
                throw new BusinessRuleViolation("{$title} : quantité de rebut invalide.");
            }
            if ($scrap->photoPath === null || $scrap->photoPath === '') {
                throw new BusinessRuleViolation("{$title} : une photo est obligatoire pour chaque rebut.");
            }
            if ($scrap->reason === ScrapReason::Other && trim((string) $scrap->note) === '') {
                throw new BusinessRuleViolation("{$title} : préciser le motif « Autre ».");
            }
            $total += $scrap->quantity;
        }

        return $total;
    }

    /**
     * Taux de rebut au-dessus du seuil : alerte, sans rien en dire à l'opérateur.
     *
     * @param  array<string, int>  $reasons
     * @param  array{type: string, id: string, number: string}  $batch
     */
    public function scrapAlert(string $actorId, string $siteId, int $scrapped, int $total, string $maximum, array $reasons, array $batch): void
    {
        if (Decimal::compare($scrapped * 100, Decimal::mul($total, $maximum)) <= 0) {
            return;
        }
        $detail = [];
        foreach ($reasons as $reason => $count) {
            $detail[] = mb_strtolower(ScrapReason::from($reason)->label())." : {$count}";
        }
        $this->alerts->open($actorId, 'scrap_rate', 'high', $siteId, sprintf(
            "Taux de rebut de %s %%, seuil %s %% (%d rebuts sur %d pièces).\n%s",
            str_replace('.', ',', Decimal::trim(Gap::percent($scrapped, $total))), str_replace('.', ',', $maximum), $scrapped, $total, ucfirst(implode(', ', $detail)),
        ), $batch);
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

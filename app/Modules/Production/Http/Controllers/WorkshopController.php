<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Actions\HandDough;
use App\Modules\Production\Application\Actions\RecordBaking;
use App\Modules\Production\Application\Actions\RecordKneading;
use App\Modules\Production\Application\Actions\RecordWorkshopProduction;
use App\Modules\Production\Application\Batches;
use App\Modules\Production\Application\Data\BakingEntry;
use App\Modules\Production\Application\Data\MaterialInput;
use App\Modules\Production\Application\Data\ScrapEntry;
use App\Modules\Production\Application\ProductionForms;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Production\Domain\ScrapReason;
use App\Modules\Shared\Infrastructure\PhotoStore;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Écrans de saisie et de suivi : boulanger, enfourneur, pâtissier, producteur laitier. */
final class WorkshopController extends Controller
{
    private const RUN_RULES = [
        'workshop_id' => ['required', 'uuid'],
        'materials' => ['required', 'array', 'min:1', 'max:50'],
        'materials.*.product_id' => ['required', 'uuid'],
        'materials.*.quantity' => ['required', 'regex:/^\d+([.,]\d{1,3})?$/'],
        'materials.*.unit' => ['required', 'in:stock,purchase'],
        'products' => ['required', 'array', 'min:1', 'max:50'],
        'products.*.product_id' => ['required', 'uuid', 'distinct'],
        'comment' => ['nullable', 'string', 'max:2000'],
    ];

    private const PASTRY = [Permissions::PASTRY_OPERATE, Permissions::DAIRY_OPERATE];

    private const RUN_NAMES = [
        'workshop_id' => 'atelier', 'materials' => 'matières', 'materials.*.quantity' => 'quantité', 'products' => 'quantités produites',
        'products.*.product_id' => 'produit', 'products.*.quantity' => 'quantité', 'comment' => 'commentaire',
    ];

    public function kneading(Request $request, ProductionForms $forms, RecordKneading $action): Response
    {
        $this->authorize(Permissions::BAKERY_OPERATE);

        $form = $forms->build($this->currentUser($request)->id, [ProductionLine::Bakery]);

        return Inertia::render('production/kneading', [
            'form' => $form,
            'issues' => $action->availableIssues($form['workshops'], $form['products']),
            'selectedIssue' => $request->query('issue'),
        ]);
    }

    public function storeKneading(Request $request, RecordKneading $action): RedirectResponse
    {
        $this->authorize(Permissions::BAKERY_OPERATE);
        $data = $request->validate(self::RUN_RULES + ['products.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'], 'issue_id' => ['nullable', 'uuid']], [], self::RUN_NAMES);
        $batch = $action->handle($this->currentUser($request)->id, (string) $data['workshop_id'], $this->materials($data), $this->products($data), $data['comment'] ?? null, $data['issue_id'] ?? null);

        return to_route('production.mine')->with('success', "Lot {$batch['number']} créé. Le remettre à l’enfourneur quand les pâtons sont prêts.");
    }

    public function hand(Request $request, string $batch, HandDough $action): RedirectResponse
    {
        $this->authorize(Permissions::BAKERY_OPERATE);
        $action->hand($this->currentUser($request)->id, $batch);

        return back()->with('success', 'Pâtons remis à l’enfourneur.');
    }

    public function oven(Request $request, Batches $batches): Response
    {
        $this->authorize(Permissions::OVEN_OPERATE);

        return Inertia::render('production/oven', ['batches' => $batches->forOven($this->currentUser($request)->id)]);
    }

    public function receiveDough(Request $request, string $batch, HandDough $action): RedirectResponse
    {
        $this->authorize(Permissions::OVEN_OPERATE);
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:50'], 'lines.*.id' => ['required', 'uuid', 'distinct'], 'lines.*.quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
        ], [], ['lines.*.quantity' => 'pâtons reçus']);
        $received = [];
        foreach ((array) $data['lines'] as $line) {
            $received[(string) $line['id']] = (int) $line['quantity'];
        }
        $action->receive($this->currentUser($request)->id, $batch, $received);

        return back()->with('success', 'Pâtons reçus : le lot est au four.');
    }

    public function bake(Request $request, string $batch, Batches $batches): Response|RedirectResponse
    {
        $this->authorize(Permissions::OVEN_OPERATE);
        $detail = $batches->show($this->currentUser($request)->id, $batch) ?? abort(404);
        if (! $detail['can']['bake']) {
            return to_route('production.batches.show', $batch);
        }

        return Inertia::render('production/bake', [
            'batch' => $detail,
            'reasons' => $this->reasons(),
        ]);
    }

    public function storeBaking(Request $request, string $batch, RecordBaking $action, PhotoStore $photos): RedirectResponse
    {
        $this->authorize(Permissions::OVEN_OPERATE);
        $data = $request->validate([
            'lines' => ['required', 'array', 'max:50'],
            'lines.*.id' => ['required', 'uuid', 'distinct'],
            'lines.*.good' => ['required', 'integer', 'min:0', 'max:1000000'],
        ] + $this->scrapRules('lines'), self::SCRAP_MESSAGES, [
            'lines.*.good' => 'pains cuits conformes',
        ] + $this->scrapNames('lines'));
        $this->results($photos, (array) $data['lines'], 'id', fn (array $entries) => $action->handle($this->currentUser($request)->id, $batch, $entries));

        // Même message quel que soit l'écart ou le taux de rebut : aucune alerte pour les opérateurs.
        return to_route('production.dispatch')->with('success', 'Cuisson enregistrée. Répartir maintenant les pains cuits par site.');
    }

    public function mine(Request $request, Batches $batches): Response
    {
        abort_unless(Gate::any([Permissions::BAKERY_OPERATE, Permissions::OVEN_OPERATE]), 403);

        return Inertia::render('production/my-batches', ['kind' => Gate::allows(Permissions::BAKERY_OPERATE) ? 'bakery' : 'oven', 'batches' => $batches->mine($this->currentUser($request)->id, true)]);
    }

    public function scraps(Request $request, Batches $batches): Response
    {
        abort_unless(Gate::any([Permissions::BAKERY_OPERATE, Permissions::OVEN_OPERATE, ...self::PASTRY]), 403);

        return Inertia::render('production/scraps', ['scraps' => $batches->myScraps($this->currentUser($request)->id)]);
    }

    public function yields(Request $request, Batches $batches): Response
    {
        $this->authorize(Permissions::BAKERY_OPERATE);

        return Inertia::render('production/yields', ['batches' => $batches->mine($this->currentUser($request)->id, true)]);
    }

    public function run(Request $request, ProductionForms $forms): Response
    {
        abort_unless(Gate::any(self::PASTRY), 403);

        return Inertia::render('production/run', [
            'form' => $forms->build($this->currentUser($request)->id, [ProductionLine::Pastry, ProductionLine::Dairy]), 'reasons' => $this->reasons(),
        ]);
    }

    public function storeRun(Request $request, RecordWorkshopProduction $action, PhotoStore $photos): RedirectResponse
    {
        abort_unless(Gate::any(self::PASTRY), 403);
        $data = $request->validate(self::RUN_RULES + ['products.*.good' => ['required', 'integer', 'min:0', 'max:1000000'], 'products.*.expires_on' => ['nullable', 'date_format:Y-m-d']] + $this->scrapRules('products'),
            self::SCRAP_MESSAGES, self::RUN_NAMES + ['products.*.good' => 'pièces conformes', 'products.*.expires_on' => 'date limite'] + $this->scrapNames('products'));
        $numbers = $this->results($photos, (array) $data['products'], 'product_id', fn (array $results) => $action->handle(
            $this->currentUser($request)->id, (string) $data['workshop_id'], $this->materials($data), $results, $data['comment'] ?? null,
        ));

        return to_route('production.dispatch')->with('success', (count($numbers) > 1 ? 'Lots créés : ' : 'Lot créé : ').implode(', ', $numbers).'. Les répartir par site.');
    }

    public function expiries(Request $request, Batches $batches): Response
    {
        abort_unless(Gate::any(self::PASTRY), 403);

        return Inertia::render('production/my-batches', ['kind' => 'pastry', 'batches' => $batches->mine($this->currentUser($request)->id, false)]);
    }

    public function stock(Request $request, ProductionForms $forms): Response
    {
        abort_unless(Gate::any([Permissions::BAKERY_OPERATE, ...self::PASTRY]), 403);

        return Inertia::render('production/stock', ['locations' => $forms->stock($this->currentUser($request)->id)]);
    }

    private const SCRAP_MESSAGES = [
        'lines.*.scraps.*.note.required_if' => 'Préciser le motif « Autre ».', 'products.*.scraps.*.note.required_if' => 'Préciser le motif « Autre ».',
    ];

    /** @return array<string, mixed> */
    private function scrapRules(string $list): array
    {
        return [
            "{$list}.*.scraps" => ['nullable', 'array', 'max:10'],
            "{$list}.*.scraps.*.quantity" => ['required', 'integer', 'min:1', 'max:1000000'],
            "{$list}.*.scraps.*.reason" => ['required', Rule::enum(ScrapReason::class)],
            "{$list}.*.scraps.*.note" => ['nullable', 'string', 'max:200', "required_if:{$list}.*.scraps.*.reason,other"],
            "{$list}.*.scraps.*.photo" => ['required', ...array_slice(PhotoStore::RULES, 1)],
        ];
    }

    /** @return array<string, string> */
    private function scrapNames(string $list): array
    {
        return [
            "{$list}.*.scraps.*.quantity" => 'quantité de rebut', "{$list}.*.scraps.*.reason" => 'motif',
            "{$list}.*.scraps.*.note" => 'précision', "{$list}.*.scraps.*.photo" => 'photo',
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private function reasons(): array
    {
        return array_map(fn (ScrapReason $r) => ['value' => $r->value, 'label' => $r->label()], ScrapReason::cases());
    }

    /**
     * Enregistre les photos de rebut, puis lance l'Action avec les conformes et rebuts de chaque ligne.
     *
     * @template T
     *
     * @param  array<array-key, mixed>  $lines
     * @param  string  $key  champ qui identifie la ligne
     * @param  Closure(array<string, BakingEntry>): T  $action
     * @return T
     */
    private function results(PhotoStore $photos, array $lines, string $key, Closure $action): mixed
    {
        $files = [];
        foreach ($lines as $i => $line) {
            foreach ((array) ($line['scraps'] ?? []) as $j => $scrap) {
                $files["{$i}.{$j}"] = $scrap['photo'];
            }
        }

        return $photos->with('production', $files, function (array $paths) use ($lines, $key, $action) {
            $entries = [];
            foreach ($lines as $i => $line) {
                $scraps = [];
                foreach ((array) ($line['scraps'] ?? []) as $j => $scrap) {
                    $scraps[] = new ScrapEntry((int) $scrap['quantity'], ScrapReason::from((string) $scrap['reason']), $paths["{$i}.{$j}"] ?? null, $scrap['note'] ?? null);
                }
                $entries[(string) $line[$key]] = new BakingEntry((int) $line['good'], $scraps, $line['expires_on'] ?? null);
            }

            return $action($entries);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<MaterialInput>
     */
    private function materials(array $data): array
    {
        return array_map(fn (array $m) => new MaterialInput((string) $m['product_id'], (string) $m['quantity'], (string) $m['unit']), array_values((array) $data['materials']));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int>
     */
    private function products(array $data): array
    {
        $result = [];
        foreach ((array) $data['products'] as $p) {
            $result[(string) $p['product_id']] = (int) $p['quantity'];
        }

        return $result;
    }
}

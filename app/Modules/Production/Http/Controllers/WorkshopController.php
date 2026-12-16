<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Actions\RecordBaking;
use App\Modules\Production\Application\Actions\RecordKneading;
use App\Modules\Production\Application\Actions\RecordWorkshopProduction;
use App\Modules\Production\Application\Actions\SendToOven;
use App\Modules\Production\Application\Batches;
use App\Modules\Production\Application\Data\BakingEntry;
use App\Modules\Production\Application\Data\MaterialInput;
use App\Modules\Production\Application\Data\ScrapEntry;
use App\Modules\Production\Application\ProductionForms;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Production\Domain\ScrapReason;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Infrastructure\PhotoStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Écrans de saisie et de suivi des ateliers : boulanger, pâtissier. */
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
        'products.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        'comment' => ['nullable', 'string', 'max:2000'],
    ];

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
        $data = $request->validate(self::RUN_RULES, [], self::RUN_NAMES);
        $batch = $action->handle($this->currentUser($request)->id, (string) $data['workshop_id'], $this->materials($data), $this->products($data), $data['comment'] ?? null);

        return to_route('production.oven')->with('success', "Lot {$batch['number']} créé.");
    }

    public function startIssue(Request $request, RecordKneading $action, SendToOven $oven): RedirectResponse
    {
        $this->authorize(Permissions::BAKERY_OPERATE);
        $data = $request->validate([
            'issue_id' => ['required', 'uuid'],
            'product_id' => ['required', 'uuid'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
        $actorId = $this->currentUser($request)->id;
        $batch = Transaction::run(function () use ($action, $oven, $actorId, $data) {
            $batch = $action->fromIssue($actorId, $data['issue_id'], $data['product_id'], $data['comment'] ?? null);
            $oven->handle($actorId, $batch['id']);

            return $batch;
        });

        return to_route('production.oven')->with('success', "Lot {$batch['number']} mis au four.");
    }

    public function oven(Request $request, Batches $batches): Response
    {
        $this->authorize(Permissions::BAKERY_OPERATE);

        return Inertia::render('production/oven', ['batches' => $batches->forOven($this->currentUser($request)->id)]);
    }

    public function sendToOven(Request $request, string $batch, SendToOven $action): RedirectResponse
    {
        $this->authorize(Permissions::BAKERY_OPERATE);
        $action->handle($this->currentUser($request)->id, $batch);

        return back()->with('success', 'Lot mis au four.');
    }

    public function bake(Request $request, string $batch, Batches $batches): Response|RedirectResponse
    {
        $this->authorize(Permissions::BAKERY_OPERATE);
        $detail = $batches->show($this->currentUser($request)->id, $batch) ?? abort(404);
        if (! $detail['can']['bake']) {
            return to_route('production.batches.show', $batch);
        }

        return Inertia::render('production/bake', [
            'batch' => $detail,
            'reasons' => array_map(fn (ScrapReason $r) => ['value' => $r->value, 'label' => $r->label()], ScrapReason::cases()),
        ]);
    }

    public function storeBaking(Request $request, string $batch, RecordBaking $action, PhotoStore $photos): RedirectResponse
    {
        $this->authorize(Permissions::BAKERY_OPERATE);
        $data = $request->validate([
            'lines' => ['required', 'array', 'max:50'],
            'lines.*.id' => ['required', 'uuid', 'distinct'],
            'lines.*.good' => ['required', 'integer', 'min:0', 'max:1000000'],
            'lines.*.scraps' => ['nullable', 'array', 'max:10'],
            'lines.*.scraps.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.scraps.*.reason' => ['required', Rule::enum(ScrapReason::class)],
            'lines.*.scraps.*.note' => ['nullable', 'string', 'max:200', 'required_if:lines.*.scraps.*.reason,other'],
            'lines.*.scraps.*.photo' => ['required', ...array_slice(PhotoStore::RULES, 1)],
        ], ['lines.*.scraps.*.note.required_if' => 'Préciser le motif « Autre ».'], [
            'lines.*.good' => 'baguettes cuites conformes', 'lines.*.scraps.*.quantity' => 'quantité de rebut',
            'lines.*.scraps.*.reason' => 'motif', 'lines.*.scraps.*.note' => 'précision', 'lines.*.scraps.*.photo' => 'photo',
        ]);
        $files = [];
        foreach ((array) $data['lines'] as $i => $line) {
            foreach ((array) ($line['scraps'] ?? []) as $j => $scrap) {
                $files["{$i}.{$j}"] = $scrap['photo'];
            }
        }
        $photos->with('production', $files, function (array $paths) use ($request, $batch, $action, $data) {
            $entries = [];
            foreach ((array) $data['lines'] as $i => $line) {
                $scraps = [];
                foreach ((array) ($line['scraps'] ?? []) as $j => $scrap) {
                    $scraps[] = new ScrapEntry((int) $scrap['quantity'], ScrapReason::from((string) $scrap['reason']), $paths["{$i}.{$j}"] ?? null, $scrap['note'] ?? null);
                }
                $entries[(string) $line['id']] = new BakingEntry((int) $line['good'], $scraps);
            }
            $action->handle($this->currentUser($request)->id, $batch, $entries);
        });

        // Même message quel que soit le taux de rebut : aucune alerte pour les opérateurs.
        return to_route('production.oven')->with('success', 'Cuisson enregistrée : les baguettes conformes sont en stock.');
    }

    public function mine(Request $request, Batches $batches): Response
    {
        $this->authorize(Permissions::BAKERY_OPERATE);

        return Inertia::render('production/my-batches', ['kind' => 'bakery', 'batches' => $batches->mine($this->currentUser($request)->id, true)]);
    }

    public function scraps(Request $request, Batches $batches): Response
    {
        $this->authorize(Permissions::BAKERY_OPERATE);

        return Inertia::render('production/scraps', ['scraps' => $batches->myScraps($this->currentUser($request)->id)]);
    }

    public function yields(Request $request, Batches $batches): Response
    {
        $this->authorize(Permissions::BAKERY_OPERATE);

        return Inertia::render('production/yields', ['batches' => $batches->mine($this->currentUser($request)->id, true)]);
    }

    public function run(Request $request, ProductionForms $forms): Response
    {
        $this->authorize(Permissions::PASTRY_OPERATE);

        return Inertia::render('production/run', ['form' => $forms->build($this->currentUser($request)->id, [ProductionLine::Pastry, ProductionLine::Dairy])]);
    }

    public function storeRun(Request $request, RecordWorkshopProduction $action): RedirectResponse
    {
        $this->authorize(Permissions::PASTRY_OPERATE);
        $data = $request->validate(self::RUN_RULES, [], self::RUN_NAMES);
        $numbers = $action->handle($this->currentUser($request)->id, (string) $data['workshop_id'], $this->materials($data), $this->products($data), $data['comment'] ?? null);

        return to_route('production.expiries')->with('success', (count($numbers) > 1 ? 'Lots créés : ' : 'Lot créé : ').implode(', ', $numbers).'.');
    }

    public function expiries(Request $request, Batches $batches): Response
    {
        $this->authorize(Permissions::PASTRY_OPERATE);

        return Inertia::render('production/my-batches', ['kind' => 'pastry', 'batches' => $batches->mine($this->currentUser($request)->id, false)]);
    }

    public function stock(Request $request, ProductionForms $forms): Response
    {
        $this->authorize(Permissions::PASTRY_OPERATE);

        return Inertia::render('production/stock', ['locations' => $forms->stock($this->currentUser($request)->id)]);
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

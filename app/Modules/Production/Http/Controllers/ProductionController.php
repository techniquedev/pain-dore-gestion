<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Actions\SaveThresholds;
use App\Modules\Production\Application\Batches;
use App\Modules\Production\Application\Thresholds;
use App\Modules\Shared\Infrastructure\PhotoStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Production en lecture (direction : tous les sites, gérant : le sien), fiche d'un lot, seuils de contrôle. */
final class ProductionController extends Controller
{
    public function index(Request $request, Batches $batches, Sites $sites, Thresholds $thresholds): Response
    {
        $this->authorize(Permissions::PRODUCTION_VIEW);
        $input = $request->validate([
            'site' => ['nullable', 'uuid'], 'baker' => ['nullable', 'uuid'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $userId = $this->currentUser($request)->id;
        $today = CarbonImmutable::now((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'));
        $filters = [
            'site' => $input['site'] ?? null, 'baker' => $input['baker'] ?? null,
            'from' => $input['from'] ?? $today->subDays(6)->format('Y-m-d'), 'to' => $input['to'] ?? $today->format('Y-m-d'),
        ];
        $siteIds = $batches->visibleSites($userId, $filters['site']);
        $options = array_values(array_filter($sites->all($batches->visibleSites($userId, null)), fn (array $s) => $s['type'] !== 'headquarters'));
        $siteIds = array_values(array_intersect(array_column($options, 'id'), $siteIds));
        $period = [$siteIds, $filters['from'], $filters['to'], $filters['baker']];
        $canThresholds = Gate::allows(Permissions::THRESHOLD_MANAGE);

        return Inertia::render('production/index', [
            'filters' => $filters,
            'sites' => array_map(fn (array $s) => ['id' => $s['id'], 'code' => $s['code'], 'name' => $s['name']], $options),
            'bakers' => $batches->bakers($userId),
            'totals' => ['site' => $batches->totals('site', ...$period), 'day' => $batches->totals('day', ...$period), 'baker' => $batches->totals('baker', ...$period)],
            'batches' => $batches->search($userId, $filters),
            'thresholds' => $canThresholds ? [
                'defaults' => $thresholds->for(null),
                'global' => $thresholds->row(null),
                'sites' => array_map(fn (array $s) => ['id' => $s['id'], 'values' => $thresholds->row($s['id'])], $options),
            ] : null,
        ]);
    }

    public function show(Request $request, string $batch, Batches $batches): Response
    {
        return Inertia::render('production/show', ['batch' => $batches->show($this->currentUser($request)->id, $batch) ?? abort(404)]);
    }

    public function photo(Request $request, string $batch, string $scrap, Batches $batches, PhotoStore $photos): StreamedResponse
    {
        return $photos->response($batches->photoPath($this->currentUser($request)->id, $batch, $scrap));
    }

    public function thresholds(Request $request, SaveThresholds $action): RedirectResponse
    {
        $this->authorize(Permissions::THRESHOLD_MANAGE);
        $percent = ['nullable', 'regex:/^\d+([.,]\d{1,2})?$/'];
        $data = $request->validate([
            'site_id' => ['nullable', 'uuid'], 'min_eps_per_bag' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_scrap_percent' => $percent, 'max_recipe_gap_percent' => $percent, 'max_consumption_gap_percent' => $percent,
            'max_cash_gap' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ], [], [
            'min_eps_per_bag' => 'rendement minimum', 'max_scrap_percent' => 'taux de rebut', 'max_recipe_gap_percent' => 'écart avec la recette',
            'max_consumption_gap_percent' => 'écart de consommation', 'max_cash_gap' => 'écart de caisse',
        ]);
        $action->handle($this->currentUser($request)->id, $data['site_id'] ?? null, array_map(
            fn ($v) => $v === null ? null : (string) $v, array_diff_key($data, ['site_id' => true]),
        ));

        return back()->with('success', 'Seuils enregistrés.');
    }
}

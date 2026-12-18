<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Application\Actions\CreateRecipeVersion;
use App\Modules\Catalog\Application\CatalogQueries;
use App\Modules\Catalog\Application\Data\RecipeData;
use App\Modules\Catalog\Http\Requests\SaveRecipeRequest;
use App\Modules\Identity\Application\MoneyGuard;
use App\Modules\Identity\Domain\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Fiches techniques (lien « Recette » depuis Produits & tarifs). */
final class RecipeController extends Controller
{
    public function show(Request $request, string $code, CatalogQueries $catalog, MoneyGuard $money): Response
    {
        $this->authorize(Permissions::RECIPE_VIEW);
        $revision = $request->integer('revision') ?: null;
        $recipe = $catalog->recipe($code, $revision) ?? abort(404);

        return Inertia::render('admin/recipes/show', $money->filter($this->currentUser($request)->id, [
            'recipe' => $recipe,
            'can' => ['manage' => Gate::allows(Permissions::RECIPE_MANAGE), 'view_values' => Gate::allows(Permissions::VALUE_VIEW)],
        ]));
    }

    /** Nouvelle fiche, ou nouvelle version d'une fiche (pré-remplie avec la dernière version). */
    public function form(Request $request, CatalogQueries $catalog, MoneyGuard $money, ?string $code = null): Response
    {
        $this->authorize(Permissions::RECIPE_MANAGE);
        $recipe = $code === null ? null : ($catalog->recipe($code) ?? abort(404));

        return Inertia::render('admin/recipes/form', $money->filter($this->currentUser($request)->id, [
            'recipe' => $recipe,
            'materials' => CatalogQueries::active($catalog->rawMaterials()),
            'units' => $catalog->units(),
        ]));
    }

    public function store(SaveRecipeRequest $request, CreateRecipeVersion $action): RedirectResponse
    {
        $created = $action->handle($this->currentUser($request)->id, RecipeData::fromArray($request->validated()));

        return to_route('admin.recipes.show', $created['code'])
            ->with('success', $created['revision'] === 1 ? 'Fiche technique créée.' : "Version {$created['revision']} enregistrée.");
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Application\Actions\ChangeProductPrice;
use App\Modules\Catalog\Application\Actions\ChangeReferenceCost;
use App\Modules\Catalog\Application\Actions\CreateCategory;
use App\Modules\Catalog\Application\Actions\UpdateProduct;
use App\Modules\Catalog\Application\CatalogQueries;
use App\Modules\Catalog\Application\Data\ProductUpdateData;
use App\Modules\Catalog\Domain\PriceType;
use App\Modules\Catalog\Http\Requests\ChangePriceRequest;
use App\Modules\Catalog\Http\Requests\UpdateProductRequest;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Domain\Id;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Produits & tarifs. */
final class ProductController extends Controller
{
    public function index(Request $request, CatalogQueries $catalog): Response
    {
        abort_unless(Gate::any([Permissions::PRICE_UPDATE, Permissions::RECIPE_VIEW]), 403);
        $tab = $request->query('tab') === 'raw' ? 'raw' : 'finished';

        return Inertia::render('admin/products/index', [
            'tab' => $tab,
            'products' => $catalog->finishedProducts(),
            'materials' => $catalog->rawMaterials(),
            'categories' => $catalog->categories(),
            'units' => $catalog->units(),
            'recipes' => $catalog->recipes(),
            'can' => $this->abilities(),
        ]);
    }

    public function show(string $product, CatalogQueries $catalog): Response
    {
        abort_unless(Gate::any([Permissions::PRICE_UPDATE, Permissions::RECIPE_VIEW]), 403);
        $detail = $catalog->product(Id::fromBytes($product)) ?? abort(404);

        return Inertia::render('admin/products/show', [
            'product' => $detail,
            'categories' => $catalog->categories($detail['type']),
            'units' => $catalog->units(),
            'recipes' => $catalog->recipes(),
            'can' => $this->abilities(),
        ]);
    }

    public function update(UpdateProductRequest $request, string $product, UpdateProduct $action): RedirectResponse
    {
        $action->handle($this->currentUser($request)->id, Id::fromBytes($product), ProductUpdateData::fromArray($request->validated()));

        return back()->with('success', 'Produit enregistré.');
    }

    public function price(ChangePriceRequest $request, string $product, ChangeProductPrice $action): RedirectResponse
    {
        $data = $request->validated();
        $type = PriceType::from((string) $data['price_type']);
        $action->handle($this->currentUser($request)->id, Id::fromBytes($product), $type, isset($data['amount']) ? (int) $data['amount'] : null);

        return back()->with('success', "{$type->label()} enregistré.");
    }

    public function referenceCost(ChangePriceRequest $request, string $product, ChangeReferenceCost $action): RedirectResponse
    {
        $action->handle($this->currentUser($request)->id, Id::fromBytes($product), (int) $request->validated()['amount']);

        return back()->with('success', 'Coût de référence enregistré.');
    }

    public function storeCategory(Request $request, CreateCategory $action): RedirectResponse
    {
        $this->authorize(Permissions::CATEGORY_MANAGE);
        $data = $request->validate(['name' => ['required', 'string', 'max:100']], [], ['name' => 'nom']);
        $action->handle($this->currentUser($request)->id, (string) $data['name']);

        return back()->with('success', 'Catégorie ajoutée.');
    }

    /** @return array{update: bool, price: bool, category: bool, recipe: bool} */
    private function abilities(): array
    {
        return [
            'update' => Gate::allows(Permissions::PRODUCT_UPDATE),
            'price' => Gate::allows(Permissions::PRICE_UPDATE),
            'category' => Gate::allows(Permissions::CATEGORY_MANAGE),
            'recipe' => Gate::allows(Permissions::RECIPE_MANAGE),
        ];
    }
}

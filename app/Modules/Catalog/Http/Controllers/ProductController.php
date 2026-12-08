<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Application\Actions\ChangeProductPrice;
use App\Modules\Catalog\Application\Actions\ChangeReferenceCost;
use App\Modules\Catalog\Application\Actions\CreateCategory;
use App\Modules\Catalog\Application\Actions\CreateProduct;
use App\Modules\Catalog\Application\Actions\UpdateProduct;
use App\Modules\Catalog\Application\CatalogQueries;
use App\Modules\Catalog\Application\Data\ProductData;
use App\Modules\Catalog\Application\Data\ProductSheet;
use App\Modules\Catalog\Domain\PriceType;
use App\Modules\Catalog\Http\Requests\ChangePriceRequest;
use App\Modules\Catalog\Http\Requests\SaveProductRequest;
use App\Modules\Identity\Application\MoneyGuard;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Infrastructure\PhotoStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Administration › Produits & tarifs. */
final class ProductController extends Controller
{
    /** L'une de ces permissions ouvre l'écran ; les montants sont retirés sans catalog.value.view. */
    private const VIEW = [Permissions::PRICE_UPDATE, Permissions::RECIPE_VIEW, Permissions::PRODUCT_CREATE];

    public function index(Request $request, CatalogQueries $catalog, MoneyGuard $money): Response
    {
        abort_unless(Gate::any(self::VIEW), 403);

        return Inertia::render('admin/products/index', $money->filter($this->currentUser($request)->id, [
            'tab' => $request->query('tab') === 'raw' ? 'raw' : 'finished',
            'products' => $catalog->finishedProducts(),
            'materials' => $catalog->rawMaterials(),
            'categories' => $catalog->categories(),
            'units' => $catalog->units(),
            'recipes' => $catalog->recipes(),
            'can' => $this->abilities(),
        ]));
    }

    public function show(Request $request, string $product, CatalogQueries $catalog, MoneyGuard $money): Response
    {
        abort_unless(Gate::any(self::VIEW), 403);
        $detail = $catalog->product($product) ?? abort(404);

        return Inertia::render('admin/products/show', $money->filter($this->currentUser($request)->id, [
            'product' => $detail,
            'categories' => $catalog->categories($detail['type']),
            'units' => $catalog->units(),
            'recipes' => $catalog->recipes(),
            'can' => $this->abilities(),
        ]));
    }

    public function photo(string $product, CatalogQueries $catalog, PhotoStore $photos): StreamedResponse
    {
        $this->authorize(Permissions::PRODUCT_VIEW);

        return $photos->response($catalog->photoPath($product));
    }

    public function store(SaveProductRequest $request, CreateProduct $action, PhotoStore $photos): RedirectResponse
    {
        $created = $photos->with('products', ['photo' => $request->file('photo')], fn (array $paths) => $action->handle(
            $this->currentUser($request)->id, ProductData::fromArray($request->validated(), $paths['photo'] ?? null),
        ));

        return to_route('admin.products.show', $created['id'])->with('success', "Produit {$created['sku']} créé.");
    }

    public function update(SaveProductRequest $request, string $product, UpdateProduct $action, PhotoStore $photos): RedirectResponse
    {
        $data = $request->validated();
        $photos->with('products', ['photo' => $request->file('photo')], function (array $paths) use ($request, $product, $action, $data) {
            $action->handle(
                $this->currentUser($request)->id, $product, (int) $data['version'],
                ProductSheet::fromArray($data, $paths['photo'] ?? null), (bool) ($data['is_active'] ?? true),
            );
        });

        return back()->with('success', 'Produit enregistré.');
    }

    public function price(ChangePriceRequest $request, string $product, ChangeProductPrice $action): RedirectResponse
    {
        $data = $request->validated();
        $type = PriceType::from((string) $data['price_type']);
        $action->handle($this->currentUser($request)->id, $product, $type, isset($data['amount']) ? (int) $data['amount'] : null);

        return back()->with('success', "{$type->label()} enregistré.");
    }

    public function referenceCost(ChangePriceRequest $request, string $product, ChangeReferenceCost $action): RedirectResponse
    {
        $action->handle($this->currentUser($request)->id, $product, (int) $request->validated()['amount']);

        return back()->with('success', 'Coût de référence enregistré.');
    }

    public function storeCategory(Request $request, CreateCategory $action): RedirectResponse
    {
        $this->authorize(Permissions::CATEGORY_MANAGE);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'kind' => ['nullable', 'in:finished,raw'], 'production_line' => ['nullable', 'in:bakery,pastry,dairy'],
        ], [], ['name' => 'nom', 'production_line' => 'atelier']);
        $action->handle($this->currentUser($request)->id, (string) $data['name'], (string) ($data['kind'] ?? 'finished'), (string) ($data['production_line'] ?? 'pastry'));

        return back()->with('success', 'Catégorie ajoutée.');
    }

    /** @return array<string, bool> */
    private function abilities(): array
    {
        return [
            'create' => Gate::allows(Permissions::PRODUCT_CREATE),
            'update' => Gate::allows(Permissions::PRODUCT_UPDATE),
            'price' => Gate::allows(Permissions::PRICE_UPDATE),
            'view_values' => Gate::allows(Permissions::VALUE_VIEW),
            'view_recipe' => Gate::allows(Permissions::RECIPE_VIEW),
            'category' => Gate::allows(Permissions::CATEGORY_MANAGE),
            'recipe' => Gate::allows(Permissions::RECIPE_MANAGE),
        ];
    }
}

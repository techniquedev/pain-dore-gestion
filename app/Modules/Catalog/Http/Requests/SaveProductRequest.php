<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Catalog\Application\ProductNames;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Domain\StockLocation;
use App\Modules\Shared\Infrastructure\PhotoStore;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Création (POST) et modification (PUT) d'un produit fini ou d'une matière première. */
final class SaveProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->creating() ? Permissions::PRODUCT_CREATE : Permissions::PRODUCT_UPDATE) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $decimal = 'regex:/^\d+([.,]\d{1,3})?$/';
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'confirm_similar' => ['boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['nullable', 'uuid'],
            'purchase_unit_id' => ['nullable', 'uuid'],
            'packaging_name' => ['nullable', 'string', 'max:20', 'required_with:packaging_quantity'],
            'packaging_quantity' => ['nullable', $decimal, 'required_with:packaging_name'],
            'minimum' => ['nullable', $decimal],
            'is_perishable' => ['boolean'],
            'shelf_life_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'is_flour' => ['boolean'],
            'locations' => ['required', 'array', 'min:1'],
            'locations.*' => ['distinct', Rule::enum(StockLocation::class)],
            'main_location' => ['required', 'in_array:locations.*'],
            'photo' => PhotoStore::RULES,
            'format' => ['nullable', 'string', 'max:30'],
            'unit_weight_grams' => ['nullable', $decimal],
            'recipe_code' => ['nullable', 'string', 'max:20'],
        ];
        if (! $this->creating()) {
            return $rules + ['version' => ['required', 'integer', 'min:1']];
        }

        // Les montants n'existent dans ce formulaire que pour la direction.
        $amount = $this->user()?->can(Permissions::PRICE_UPDATE) ? ['nullable', 'integer', 'min:1', 'max:100000000'] : ['prohibited'];

        return $rules + [
            'type' => ['required', 'in:finished,raw'],
            'stock_unit_id' => ['required', 'uuid'],
            'retail_price' => [...$amount, 'prohibited_if:type,raw'],
            'wholesale_price' => [...$amount, 'prohibited_if:type,raw'],
            'reference_cost' => [...$amount, 'prohibited_if:type,finished'],
        ];
    }

    /**
     * Doublon probable : à la création et au renommage, l'écran demande une confirmation (confirm_similar).
     *
     * @return list<Closure(Validator): void>
     */
    public function after(ProductNames $names): array
    {
        return [function (Validator $validator) use ($names) {
            if ($validator->errors()->isNotEmpty() || $this->boolean('confirm_similar')) {
                return;
            }
            $name = $this->string('name')->toString();
            $productId = $this->creating() ? null : (string) $this->route('product');
            $warning = $productId === null || $names->isRenamed($productId, $name) ? $names->warning($name, $productId) : null;
            if ($warning !== null) {
                $validator->errors()->add('similar', $warning);
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nom', 'description' => 'description', 'category_id' => 'catégorie', 'stock_unit_id' => 'unité de stock',
            'purchase_unit_id' => 'unité d’achat', 'packaging_name' => 'conditionnement', 'packaging_quantity' => 'quantité par conditionnement',
            'minimum' => 'stock minimum', 'is_perishable' => 'périssable', 'shelf_life_days' => 'durée de conservation', 'is_flour' => 'farine', 'locations' => 'emplacements autorisés', 'locations.*' => 'emplacement', 'main_location' => 'emplacement principal', 'photo' => 'photo', 'format' => 'format',
            'unit_weight_grams' => 'grammage', 'recipe_code' => 'fiche technique', 'retail_price' => 'prix détail',
            'wholesale_price' => 'prix gros', 'reference_cost' => 'coût de référence',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'locations.required' => 'Choisir au moins un emplacement autorisé.',
            'main_location.required' => 'Choisir l’emplacement principal.',
            'main_location.in_array' => 'L’emplacement principal doit faire partie des emplacements autorisés.',
        ];
    }

    private function creating(): bool
    {
        return $this->routeIs('admin.products.store');
    }
}

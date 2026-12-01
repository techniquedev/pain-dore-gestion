<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Identity\Domain\Permissions;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permissions::PRODUCT_UPDATE) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'uuid'],
            'format' => ['nullable', 'string', 'max:30'],
            'unit_weight_grams' => ['nullable', 'regex:/^\d+([.,]\d{1,3})?$/'],
            'recipe_code' => ['nullable', 'string', 'max:20'],
            'purchase_unit_id' => ['nullable', 'uuid'],
            'minimum' => ['nullable', 'regex:/^\d+([.,]\d{1,3})?$/'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nom', 'category_id' => 'catégorie', 'format' => 'format', 'unit_weight_grams' => 'grammage',
            'recipe_code' => 'fiche technique', 'purchase_unit_id' => 'unité d’achat', 'minimum' => 'stock minimum',
        ];
    }
}

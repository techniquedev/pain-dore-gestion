<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Catalog\Domain\PriceType;
use App\Modules\Identity\Domain\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Prix détail / gros d'un produit fini, ou coût de référence d'une matière. */
final class ChangePriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permissions::PRICE_UPDATE) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $costRoute = $this->routeIs('admin.products.reference-cost');

        return [
            'price_type' => [$costRoute ? 'prohibited' : 'required', Rule::enum(PriceType::class)],
            // Vide : retire le prix (ex. pas de prix gros). Obligatoire pour un coût de référence.
            'amount' => [$costRoute ? 'required' : 'nullable', 'integer', 'min:1', 'max:100000000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['price_type' => 'type de prix', 'amount' => 'montant'];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\SiteType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveSiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permissions::SITE_MANAGE) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(SiteType::class)],
            'address' => ['nullable', 'string', 'max:255'],
            'produces_bakery' => ['boolean'],
            'produces_pastry' => ['boolean'],
            'produces_dairy' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nom', 'type' => 'type', 'address' => 'adresse', 'produces_bakery' => 'produit de la boulangerie',
            'produces_pastry' => 'produit de la pâtisserie', 'produces_dairy' => 'produit des produits laitiers',
        ];
    }
}

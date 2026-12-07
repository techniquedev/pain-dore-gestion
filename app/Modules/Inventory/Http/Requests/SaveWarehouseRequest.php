<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Requests;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\WarehouseType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permissions::SITE_MANAGE) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Le site se choisit à la création seulement ; le code est automatique.
            'site_id' => $this->isMethod('post') ? ['required', 'uuid'] : ['prohibited'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(WarehouseType::class)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['site_id' => 'site', 'name' => 'libellé', 'type' => 'type'];
    }
}

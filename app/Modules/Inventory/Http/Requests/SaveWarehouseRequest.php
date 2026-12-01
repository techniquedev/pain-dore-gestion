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
            'site_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(WarehouseType::class)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['site_id' => 'site', 'code' => 'code', 'name' => 'libellé', 'type' => 'type'];
    }
}

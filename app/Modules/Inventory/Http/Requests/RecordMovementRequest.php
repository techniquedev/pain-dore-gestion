<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Requests;

use App\Modules\Identity\Domain\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** « Nouveau mouvement » : un emplacement, un type, plusieurs lignes. */
final class RecordMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any([Permissions::MOVEMENT_IN, Permissions::MOVEMENT_OUT, Permissions::MOVEMENT_ADJUST]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'uuid'],
            'type' => ['required', 'in:in,out,scrap,adjustment'],
            'reason' => ['required_if:type,adjustment,scrap', 'nullable', 'string', 'max:240'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:/^-?\d+([.,]\d{1,3})?$/'],
            'lines.*.unit' => ['required', 'in:stock,purchase'],
            'lines.*.lot_id' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'warehouse_id' => 'emplacement', 'type' => 'type de mouvement', 'reason' => 'motif', 'lines' => 'lignes',
            'lines.*.product_id' => 'produit', 'lines.*.quantity' => 'quantité', 'lines.*.unit' => 'unité', 'lines.*.lot_id' => 'lot',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.required_if' => 'Le motif est obligatoire pour un ajustement ou un rebut.'];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Identity\Domain\Permissions;
use Illuminate\Foundation\Http\FormRequest;

final class SaveRecipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permissions::RECIPE_MANAGE) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $decimal = 'regex:/^\d+([.,]\d{1,3})?$/';

        return [
            'code' => ['nullable', 'string', 'max:20'],   // fiche à réviser ; vide : nouvelle fiche
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', 'in:standard,eps'],
            'batch_label' => ['required', 'string', 'max:100'],
            'expected_pieces' => ['required_if:kind,standard', 'nullable', $decimal],
            'dough_weight_grams' => ['required_if:kind,eps', 'nullable', $decimal],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.ingredient_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', $decimal],
            'lines.*.unit_id' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'code' => 'code', 'name' => 'nom', 'kind' => 'type', 'batch_label' => 'unité de production',
            'expected_pieces' => 'pièces attendues', 'dough_weight_grams' => 'poids de pâte', 'lines' => 'matières',
            'lines.*.ingredient_id' => 'matière', 'lines.*.quantity' => 'quantité', 'lines.*.unit_id' => 'unité',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['required_if' => 'Le champ :attribute est obligatoire pour ce type de fiche.'];
    }
}

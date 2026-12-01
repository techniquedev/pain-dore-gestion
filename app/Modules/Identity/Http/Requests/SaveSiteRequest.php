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
            // Le code n'est saisi qu'à la création ; il est figé ensuite.
            'code' => [$this->isMethod('post') ? 'required' : 'prohibited', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(SiteType::class)],
            'address' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['code' => 'code', 'name' => 'nom', 'type' => 'type', 'address' => 'adresse'];
    }
}

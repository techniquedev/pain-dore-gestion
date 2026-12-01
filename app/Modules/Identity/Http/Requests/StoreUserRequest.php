<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Application\Actions\CreateUser;
use App\Modules\Identity\Domain\Permissions;
use Illuminate\Foundation\Http\FormRequest;

final class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permissions::USER_MANAGE) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:'.CreateUser::MIN_PASSWORD_LENGTH, 'confirmed'],
            'pin' => ['required', 'string', 'regex:'.CreateUser::PIN_PATTERN],
            'site_id' => ['required', 'uuid'],
            'role' => ['required', 'string', 'max:50'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nom', 'email' => 'adresse e-mail', 'phone' => 'téléphone', 'password' => 'mot de passe',
            'pin' => 'code PIN', 'site_id' => 'site', 'role' => 'poste',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['pin.regex' => 'Le code PIN doit contenir 4 à 6 chiffres.'];
    }
}

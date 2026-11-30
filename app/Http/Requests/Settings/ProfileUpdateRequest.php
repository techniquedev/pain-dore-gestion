<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Models\User;
use App\Modules\Shared\Domain\Id;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                // users.id est en BINARY(16) : ignore($user->id) comparerait la colonne
                // binaire à l'UUID texte et l'utilisateur entrerait en conflit avec lui-même.
                Rule::unique(User::class)->where(
                    fn (Builder $query) => $query->where('id', '!=', Id::toBytes($user->id)),
                ),
            ],
        ];
    }
}

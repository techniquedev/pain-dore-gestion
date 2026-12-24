<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Auth\PinDevices;
use App\Models\User;
use App\Modules\Identity\Application\Actions\RecordLoginAttempt;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connexion par identifiant et mot de passe. L'identifiant est l'adresse e-mail, ou sa partie
 * avant « @ » (« caissiere ») quand un seul compte la porte ; le champ garde le nom « email ».
 * - 5 échecs consécutifs sur un compte le verrouillent jusqu'au déverrouillage
 *   par le directeur (RecordLoginAttempt / UnlockUser) ;
 * - un compte désactivé ne peut pas se connecter ;
 * - le limiteur par adresse IP + e-mail reste en place contre les essais sur
 *   des adresses inexistantes.
 */
class LoginRequest extends FormRequest
{
    private const IP_MAX_ATTEMPTS = 10;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['email' => 'identifiant', 'password' => 'mot de passe'];
    }

    /** @throws ValidationException */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $user = $this->identifiedUser();
        $attempts = app(RecordLoginAttempt::class);

        if ($user !== null && $user->locked_at !== null) {
            $this->fail(self::lockedMessage());
        }

        if ($user === null || ! Hash::check($this->string('password')->toString(), $user->getAuthPassword())) {
            RateLimiter::hit($this->throttleKey());
            if ($user !== null && $attempts->failed($user->id)) {
                $this->fail(self::lockedMessage());
            }
            $this->fail('Identifiant ou mot de passe incorrect.');
        }

        if (! $user->is_active) {
            $this->fail('Ce compte est désactivé. Adressez-vous au Directeur Général.');
        }

        Auth::login($user, $this->boolean('remember'));
        RateLimiter::clear($this->throttleKey());
        $attempts->succeeded($user->id);
        if ($this->boolean('remember_pin')) {
            PinDevices::remember($this, $user);
        }
    }

    /** « Caissière » et « caissiere » désignent le même compte ; ambigu (deux domaines) : aucun. */
    private function identifiedUser(): ?User
    {
        $identifier = $this->string('email')->trim()->lower()->toString();
        if (str_contains($identifier, '@')) {
            return User::query()->where('email', $identifier)->first();
        }
        $matches = User::query()->whereRaw("split_part(email, '@', 1) = ?", [Str::ascii($identifier)])->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /** @throws ValidationException */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::IP_MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        $this->fail('Trop de tentatives. Réessayez dans '.(int) ceil($seconds / 60).' minute(s).');
    }

    public function throttleKey(): string
    {
        return Str::transliterate($this->string('email')->lower().'|'.$this->ip());
    }

    public static function lockedMessage(): string
    {
        return 'Compte verrouillé après '.RecordLoginAttempt::maxFailures().' tentatives incorrectes. Adressez-vous au Directeur Général.';
    }

    /** @throws ValidationException */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['email' => $message]);
    }
}

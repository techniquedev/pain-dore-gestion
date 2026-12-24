<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Auth\PinDevices;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Modules\Identity\Application\Actions\RecordLoginAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Connexion par PIN, sur un poste déjà activé (voir PinDevices).
 * Mêmes règles que le mot de passe : 5 échecs consécutifs verrouillent le compte.
 */
final class PinSessionController extends Controller
{
    public function store(Request $request, RecordLoginAttempt $attempts): RedirectResponse
    {
        $data = $request->validate(
            ['account' => ['required', 'uuid'], 'pin' => ['required', 'string', 'max:6']],
            attributes: ['account' => 'compte', 'pin' => 'code PIN'],
        );

        $user = PinDevices::find($request, $data['account']);
        if ($user === null) {
            $this->fail('Ce compte n’est plus activé sur ce poste : connectez-vous avec l’identifiant et le mot de passe.');
        }
        if ($user->locked_at !== null) {
            $this->fail(LoginRequest::lockedMessage());
        }
        if (! Hash::check($data['pin'], (string) $user->pin_hash)) {
            $this->fail($attempts->failed($user->id) ? LoginRequest::lockedMessage() : 'Code PIN incorrect.');
        }

        Auth::login($user);
        $attempts->succeeded($user->id);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function destroy(Request $request, string $account): RedirectResponse
    {
        PinDevices::forget($request, $account);

        return redirect()->route('login');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['pin' => $message]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Comptes autorisés à se connecter par PIN sur CE poste.
 * Un compte y entre après une connexion par e-mail et mot de passe. La liste vit dans un cookie
 * chiffré (infalsifiable) : sans lui, un PIN ne sert à rien depuis Internet.
 * L'empreinte retire le compte du poste si son mot de passe ou son PIN change.
 */
final class PinDevices
{
    private const COOKIE = 'pd_pin';

    private const MINUTES = 60 * 24 * 365;

    private const MAX_ACCOUNTS = 8;

    /** @return list<array{id: string, name: string}> */
    public static function options(Request $request): array
    {
        return array_values(array_map(
            fn (User $user) => ['id' => (string) $user->id, 'name' => (string) $user->name],
            self::users($request),
        ));
    }

    public static function find(Request $request, string $userId): ?User
    {
        return self::users($request)[$userId] ?? null;
    }

    public static function remember(Request $request, User $user): void
    {
        if ($user->pin_hash === null) {
            return;
        }
        $entries = [(string) $user->id => self::stamp($user)] + self::entries($request);
        self::store(array_slice($entries, 0, self::MAX_ACCOUNTS, true));
    }

    public static function forget(Request $request, string $userId): void
    {
        $entries = self::entries($request);
        unset($entries[$userId]);
        self::store($entries);
    }

    /** @return array<string, User> comptes encore valables, dans l'ordre du cookie */
    private static function users(Request $request): array
    {
        $entries = self::entries($request);
        if ($entries === []) {
            return [];
        }
        $found = User::query()->whereIn('id', array_keys($entries))->where('is_active', true)->get()->keyBy('id');

        $users = [];
        foreach ($entries as $id => $stamp) {
            $user = $found->get($id);
            if ($user instanceof User && $user->pin_hash !== null && hash_equals(self::stamp($user), $stamp)) {
                $users[$id] = $user;
            }
        }

        return $users;
    }

    /** @return array<string, string> id du compte => empreinte */
    private static function entries(Request $request): array
    {
        $raw = $request->cookie(self::COOKIE);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? array_filter($decoded, is_string(...)) : [];
    }

    /** @param array<string, string> $entries */
    private static function store(array $entries): void
    {
        Cookie::queue(Cookie::make(self::COOKIE, (string) json_encode($entries), self::MINUTES, sameSite: 'lax'));
    }

    private static function stamp(User $user): string
    {
        return hash_hmac('sha256', $user->getAuthPassword().'|'.$user->pin_hash, (string) config('app.key'));
    }
}

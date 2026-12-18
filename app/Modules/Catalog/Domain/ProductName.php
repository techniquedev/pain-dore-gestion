<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

use Illuminate\Support\Str;

/** Comparaison des noms d'articles, pour éviter les doublons du catalogue (décision du 18/12/2026). */
final class ProductName
{
    /** Mots de liaison, ignorés dans les mots communs. */
    private const IGNORED = ['aux', 'avec', 'des', 'les', 'par', 'pour', 'sans', 'sur', 'une'];

    /** Deux noms de même clé sont identiques : sans majuscules, accents ni espaces en trop. */
    public static function key(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(Str::ascii($name))));
    }

    /**
     * Ressemblance de deux noms : 3 identiques, 2 l'un contenu dans l'autre (au début d'un mot),
     * de 0,5 à 1 pour les mots communs (part du nom qui a le moins de mots), 0 sinon.
     */
    public static function similarity(string $a, string $b): float
    {
        if (self::key($a) === self::key($b)) {
            return 3.0;
        }
        [$plainA, $plainB] = [self::plain($a), self::plain($b)];
        if (self::contains($plainA, $plainB) || self::contains($plainB, $plainA)) {
            return 2.0;
        }
        [$wordsA, $wordsB] = [self::words($plainA), self::words($plainB)];
        $shortest = min(count($wordsA), count($wordsB));
        $share = $shortest === 0 ? 0.0 : count(array_intersect($wordsA, $wordsB)) / $shortest;

        return $share >= 0.5 ? $share : 0.0;
    }

    private static function contains(string $name, string $part): bool
    {
        return strlen($part) >= 3 && str_contains(" {$name}", " {$part}");
    }

    /** Ponctuation retirée : « Margarine / beurre » et « margarine-beurre » se comparent. */
    private static function plain(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', self::key($name)));
    }

    /** @return list<string> mots de 3 lettres au moins, au singulier, sans les nombres ni les mots de liaison */
    private static function words(string $plain): array
    {
        $words = array_filter(explode(' ', $plain), fn (string $w) => strlen($w) >= 3 && ! ctype_digit($w) && ! in_array($w, self::IGNORED, true));

        return array_values(array_unique(array_map(fn (string $w) => strlen($w) > 3 ? rtrim($w, 'sx') : $w, $words)));
    }
}

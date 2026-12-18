<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\Permissions;

/**
 * Confidentialité des montants (décision du 07/12/2026) : les valeurs en FCFA sont
 * réservées à la direction (catalog.value.view). Pour les autres, les champs sont
 * retirés côté serveur, à toute profondeur : la réponse ne les contient pas.
 *
 * Un nouveau champ en FCFA envoyé à un écran s'ajoute à FIELDS. Exceptions : les prix et totaux
 * d'un ticket (unit_price, line_total, total_amount…), que la caisse montre au client, et les
 * montants d'une clôture ou d'une remise (cash_sales, counted_amount…) pour qui l'a comptée, et
 * l'attendu (expected_amount) de sa propre caisse ouverte (décision du 16/12/2026). L'écran « Caisses bloquées »
 * montre au contrôleur l'attendu, l'écart et le montant final de son site (décision du 18/12/2026).
 */
final class MoneyGuard
{
    public const FIELDS = [
        'retail_price', 'wholesale_price', 'cost', 'reference_cost', 'price_history',
        'batch_cost', 'line_cost', 'value', 'values',
        'turnover', 'turnover_today', 'cash_total', 'mobile_total', 'expected_amount', 'gap_amount', 'final_amount',
    ];

    public function __construct(private readonly Authorizer $authorizer) {}

    public function allows(string $userId): bool
    {
        return $this->authorizer->allows($userId, Permissions::VALUE_VIEW);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function filter(string $userId, array $data): array
    {
        return $this->allows($userId) ? $data : self::strip($data);
    }

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $data
     * @return array<TKey, mixed>
     */
    private static function strip(array $data): array
    {
        $result = [];
        foreach ($data as $key => $item) {
            // « value » en texte est le code d'une option de liste ({value, label}), pas un montant.
            if (is_string($key) && in_array($key, self::FIELDS, true) && ! ($key === 'value' && is_string($item))) {
                continue;
            }
            $result[$key] = is_array($item) ? self::strip($item) : $item;
        }

        return $result;
    }
}

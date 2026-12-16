<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\Screens;
use Illuminate\Support\Facades\Route;

/**
 * Menu de l'application : groupes de la barre d'icônes et écrans de chacun,
 * limités à ce que les permissions de l'utilisateur ouvrent. Un groupe sans
 * écran accessible n'apparaît pas.
 */
final class Navigation
{
    /**
     * @param  list<string>  $permissions
     * @return list<array{key: string, label: string, screens: list<array{key: string, label: string, url: string, route: string}>}>
     */
    public function for(array $permissions): array
    {
        $groups = [];
        foreach (Screens::accessibleWith($permissions) as $screen) {
            if (! Route::has($screen['route'])) {
                continue;   // écran déclaré mais pas encore livré
            }
            $groups[$screen['group']][] = [
                'key' => $screen['key'],
                'label' => match ($screen['key']) {
                    'kneading' => 'Lancer une cuisson',
                    'oven' => 'Fours et résultats',
                    'issues' => 'Envoyer à l’atelier',
                    'stock' => 'État des stocks',
                    'production' => 'Lots et rendements',
                    'handovers' => 'Remises de caisse',
                    default => $screen['label'],
                },
                'url' => route($screen['route'], absolute: false),
                'route' => $screen['route'],
            ];
        }

        $result = [];
        foreach (Screens::GROUPS as $key => $label) {
            if (isset($groups[$key])) {
                $result[] = ['key' => $key, 'label' => $label, 'screens' => $groups[$key]];
            }
        }

        $order = ['pilotage', 'stocks', 'production', 'shop', 'commercial', 'purchasing', 'admin'];
        usort($result, fn (array $a, array $b) => array_search($a['key'], $order, true) <=> array_search($b['key'], $order, true));

        return $result;
    }
}

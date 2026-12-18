<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\Screens;
use Illuminate\Support\Facades\Route;

/**
 * Menu de l'application : groupes de la barre d'icônes et écrans de chacun,
 * limités à ce que les permissions de l'utilisateur ouvrent. Un groupe sans
 * écran accessible n'apparaît pas.
 */
final class Navigation
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Sites $sites,
    ) {}

    /**
     * @param  list<string>  $permissions
     * @return list<array{key: string, label: string, screens: list<array{key: string, label: string, url: string, route: string}>}>
     */
    public function for(string $userId, array $permissions): array
    {
        $permissions = $this->usable($userId, $permissions);
        $groups = [];
        foreach (Screens::accessibleWith($permissions) as $screen) {
            if (! Route::has($screen['route'])) {
                continue;   // écran déclaré mais pas encore livré
            }
            $groups[$screen['group']][] = [
                'key' => $screen['key'],
                'label' => match ($screen['key']) {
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

        return $result;
    }

    /**
     * Sans les droits qui ne servent que sur le site principal, pour qui ne les tient pas là-bas.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function usable(string $userId, array $permissions): array
    {
        if (array_intersect(Permissions::MAIN_SITE_ONLY, $permissions) === []) {
            return $permissions;
        }
        $main = $this->sites->mainId();

        return array_values(array_filter($permissions, fn (string $p) => ! in_array($p, Permissions::MAIN_SITE_ONLY, true)
            || ($main !== null && $this->authorizer->allows($userId, $p, $main))));
    }
}

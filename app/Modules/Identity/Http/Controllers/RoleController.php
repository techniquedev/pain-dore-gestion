<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Domain\Permissions;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Rôles & droits (lecture seule, calculé depuis les permissions réelles). */
final class RoleController extends Controller
{
    public function index(Accounts $accounts): Response
    {
        $this->authorize(Permissions::ROLE_VIEW);

        return Inertia::render('admin/roles/index', [
            'roles' => array_map(
                fn (array $r) => ['code' => $r['code'], 'label' => $r['label'], 'screens' => $r['screens']],
                $accounts->roles(),
            ),
        ]);
    }
}

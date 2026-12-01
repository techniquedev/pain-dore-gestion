<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Actions\CreateUserWithRole;
use App\Modules\Identity\Application\Actions\DeactivateUser;
use App\Modules\Identity\Application\Actions\ReactivateUser;
use App\Modules\Identity\Application\Actions\UnlockUser;
use App\Modules\Identity\Application\Data\UserData;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Http\Requests\StoreUserRequest;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Utilisateurs. */
final class UserController extends Controller
{
    public function index(Request $request, Accounts $accounts, Sites $sites, CurrentSite $currentSite): Response
    {
        abort_unless(Gate::any([Permissions::USER_MANAGE, Permissions::USER_VIEW]), 403);
        $filters = $request->validate([
            'site' => ['nullable', 'uuid'],
            'role' => ['nullable', 'string', 'max:50'],
        ]);

        $actorId = $this->currentUser($request)->id;
        $visible = $accounts->visibleSiteIds($actorId);

        return Inertia::render('admin/users/index', [
            'users' => $accounts->users($visible, $filters['site'] ?? null, $filters['role'] ?? null),
            'sites' => $sites->all($visible),
            'roles' => $this->roleOptions($accounts),
            'filters' => ['site' => $filters['site'] ?? null, 'role' => $filters['role'] ?? null],
            'can' => [
                'manage' => Gate::allows(Permissions::USER_MANAGE),
                'create' => Gate::allows(Permissions::USER_MANAGE) && $currentSite->isCentral(),
            ],
            'currentUserId' => $actorId,
        ]);
    }

    public function create(Accounts $accounts, Sites $sites, CurrentSite $currentSite): Response
    {
        $this->authorize(Permissions::USER_MANAGE);

        return Inertia::render('admin/users/create', [
            'sites' => array_values(array_filter($sites->all(), fn (array $s) => $s['is_active'])),
            'roles' => $this->roleOptions($accounts),
            'central' => $currentSite->isCentral(),
        ]);
    }

    public function store(StoreUserRequest $request, CreateUserWithRole $action): RedirectResponse
    {
        $data = $request->validated();
        $user = $action->handle(
            $this->currentUser($request)->id,
            UserData::fromArray($data),
            (string) $data['site_id'],
            (string) $data['role'],
        );

        return to_route('admin.users.index')->with('success', "Compte de {$user->name} créé.");
    }

    public function deactivate(Request $request, string $user, DeactivateUser $action): RedirectResponse
    {
        $this->authorize(Permissions::USER_MANAGE);
        $action->handle($this->currentUser($request)->id, Id::fromBytes($user));

        return back()->with('success', 'Compte désactivé.');
    }

    public function reactivate(Request $request, string $user, ReactivateUser $action): RedirectResponse
    {
        $this->authorize(Permissions::USER_MANAGE);
        $action->handle($this->currentUser($request)->id, Id::fromBytes($user));

        return back()->with('success', 'Compte réactivé.');
    }

    public function unlock(Request $request, string $user, UnlockUser $action): RedirectResponse
    {
        $this->authorize(Permissions::USER_MANAGE);
        $action->handle($this->currentUser($request)->id, Id::fromBytes($user));

        return back()->with('success', 'Compte déverrouillé.');
    }

    /** @return list<array{value: string, label: string}> */
    private function roleOptions(Accounts $accounts): array
    {
        return array_map(fn (array $r) => ['value' => $r['code'], 'label' => $r['label']], $accounts->roles());
    }
}

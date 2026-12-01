<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Actions\ChangeSiteStatus;
use App\Modules\Identity\Application\Actions\SaveSite;
use App\Modules\Identity\Application\Data\SiteData;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Identity\Http\Requests\SaveSiteRequest;
use App\Modules\Shared\Application\Contracts\StorageLocations;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Sites & emplacements. */
final class SiteController extends Controller
{
    public function index(Request $request, Accounts $accounts, Sites $sites, StorageLocations $locations, CurrentSite $currentSite): Response
    {
        abort_unless(Gate::any([Permissions::SITE_MANAGE, Permissions::SITE_VIEW]), 403);

        $list = $sites->all($accounts->visibleSiteIds($this->currentUser($request)->id));
        $byId = $locations->bySite(array_column($list, 'id'));

        return Inertia::render('admin/sites/index', [
            'sites' => array_map(fn (array $s) => $s + ['locations' => $byId[$s['id']] ?? []], $list),
            'types' => SiteType::options(),
            'locationTypes' => $locations->types(),
            'can' => ['manage' => Gate::allows(Permissions::SITE_MANAGE) && $currentSite->isCentral()],
        ]);
    }

    public function store(SaveSiteRequest $request, SaveSite $action): RedirectResponse
    {
        $action->create($this->currentUser($request)->id, SiteData::fromArray($request->validated()));

        return back()->with('success', 'Site créé.');
    }

    public function update(SaveSiteRequest $request, string $site, SaveSite $action): RedirectResponse
    {
        $action->update($this->currentUser($request)->id, Id::fromBytes($site), SiteData::fromArray($request->validated()));

        return back()->with('success', 'Site modifié.');
    }

    public function deactivate(Request $request, string $site, ChangeSiteStatus $action): RedirectResponse
    {
        $this->authorize(Permissions::SITE_MANAGE);
        $action->deactivate($this->currentUser($request)->id, Id::fromBytes($site));

        return back()->with('success', 'Site désactivé.');
    }

    public function reactivate(Request $request, string $site, ChangeSiteStatus $action): RedirectResponse
    {
        $this->authorize(Permissions::SITE_MANAGE);
        $action->reactivate($this->currentUser($request)->id, Id::fromBytes($site));

        return back()->with('success', 'Site réactivé.');
    }
}

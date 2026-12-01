<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\ChangeWarehouseStatus;
use App\Modules\Inventory\Application\Actions\SaveWarehouse;
use App\Modules\Inventory\Application\Data\WarehouseData;
use App\Modules\Inventory\Http\Requests\SaveWarehouseRequest;
use App\Modules\Shared\Domain\Id;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Emplacements, depuis l'écran Administration › Sites & emplacements. */
final class WarehouseController extends Controller
{
    public function store(SaveWarehouseRequest $request, SaveWarehouse $action): RedirectResponse
    {
        $action->create($this->currentUser($request)->id, WarehouseData::fromArray($request->validated()));

        return back()->with('success', 'Emplacement créé.');
    }

    public function update(SaveWarehouseRequest $request, string $warehouse, SaveWarehouse $action): RedirectResponse
    {
        $action->update($this->currentUser($request)->id, Id::fromBytes($warehouse), WarehouseData::fromArray($request->validated()));

        return back()->with('success', 'Emplacement modifié.');
    }

    public function deactivate(Request $request, string $warehouse, ChangeWarehouseStatus $action): RedirectResponse
    {
        $this->authorize(Permissions::SITE_MANAGE);
        $action->handle($this->currentUser($request)->id, Id::fromBytes($warehouse), false);

        return back()->with('success', 'Emplacement désactivé.');
    }

    public function reactivate(Request $request, string $warehouse, ChangeWarehouseStatus $action): RedirectResponse
    {
        $this->authorize(Permissions::SITE_MANAGE);
        $action->handle($this->currentUser($request)->id, Id::fromBytes($warehouse), true);

        return back()->with('success', 'Emplacement réactivé.');
    }
}

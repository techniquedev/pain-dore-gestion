<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\ChangeWarehouseStatus;
use App\Modules\Inventory\Application\Actions\SaveWarehouse;
use App\Modules\Inventory\Application\Data\WarehouseData;
use App\Modules\Inventory\Http\Requests\SaveWarehouseRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Emplacements, depuis l'écran Administration › Sites & emplacements. */
final class WarehouseController extends Controller
{
    public function store(SaveWarehouseRequest $request, SaveWarehouse $action): RedirectResponse
    {
        $data = $request->validated();
        $action->create($this->currentUser($request)->id, (string) $data['site_id'], WarehouseData::fromArray($data));

        return back()->with('success', 'Emplacement créé.');
    }

    public function update(SaveWarehouseRequest $request, string $warehouse, SaveWarehouse $action): RedirectResponse
    {
        $action->update($this->currentUser($request)->id, $warehouse, WarehouseData::fromArray($request->validated()));

        return back()->with('success', 'Emplacement modifié.');
    }

    public function deactivate(Request $request, string $warehouse, ChangeWarehouseStatus $action): RedirectResponse
    {
        $this->authorize(Permissions::SITE_MANAGE);
        $action->handle($this->currentUser($request)->id, $warehouse, false);

        return back()->with('success', 'Emplacement désactivé.');
    }

    public function reactivate(Request $request, string $warehouse, ChangeWarehouseStatus $action): RedirectResponse
    {
        $this->authorize(Permissions::SITE_MANAGE);
        $action->handle($this->currentUser($request)->id, $warehouse, true);

        return back()->with('success', 'Emplacement réactivé.');
    }
}

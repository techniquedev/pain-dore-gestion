<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Requests;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Infrastructure\PhotoStore;
use Illuminate\Foundation\Http\FormRequest;

final class ReceiveDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permissions::DELIVERY_RECEIVE) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $decimal = 'regex:/^\d+([.,]\d{1,3})?$/';

        return [
            'driver_name' => ['required', 'string', 'max:100'],
            'vehicle_plate' => ['nullable', 'string', 'max:20'],
            'received_at' => ['required', 'date_format:Y-m-d\TH:i'],   // heure de Porto-Novo
            'comment' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array'],
            'lines.*.id' => ['required', 'uuid'],
            'lines.*.unit' => ['required', 'in:stock,purchase'],
            'lines.*.received' => ['required', $decimal],
            'lines.*.damaged' => ['nullable', $decimal],
            'lines.*.damage_reason' => ['nullable', 'string', 'max:200'],
            'lines.*.lot_number' => ['nullable', 'string', 'max:50'],
            'lines.*.expires_on' => ['nullable', 'date_format:Y-m-d'],
            'lines.*.photo' => PhotoStore::RULES,
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'driver_name' => 'nom du livreur', 'vehicle_plate' => 'immatriculation', 'received_at' => 'date de réception', 'comment' => 'commentaire',
            'lines.*.received' => 'quantité reçue', 'lines.*.damaged' => 'quantité abîmée', 'lines.*.damage_reason' => 'motif',
            'lines.*.lot_number' => 'lot', 'lines.*.expires_on' => 'DLC', 'lines.*.photo' => 'photo', 'lines.*.unit' => 'unité',
        ];
    }
}

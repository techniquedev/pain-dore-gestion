<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Eloquent;

use Illuminate\Database\Eloquent\Model;

/**
 * Modèle de base. Règle 3 : relations, casts et scopes uniquement.
 * Aucune logique métier, aucun observer, aucun événement Eloquent métier.
 *
 * @property int $version
 */
abstract class BaseModel extends Model
{
    use UsesUuid;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer'];
    }
}

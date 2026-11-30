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
    use UsesBinaryUuid;

    /** @var list<string> colonnes BINARY(16) autres que la clé primaire */
    protected array $uuidColumns = ['site_id', 'created_by'];

    /** Convertit les UUID texte en binaire dans les where (voir UsesBinaryUuid). */
    protected static string $builder = UuidBuilder::class;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer'];
    }
}

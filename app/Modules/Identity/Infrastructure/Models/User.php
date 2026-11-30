<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\UsesBinaryUuid;
use App\Modules\Shared\Infrastructure\Eloquent\UuidBuilder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string $id
 * @property string $name
 * @property string $email
 * @property bool $is_active
 * @property string|null $created_by
 */
class User extends Authenticatable
{
    use HasApiTokens;
    use Notifiable;
    use SoftDeletes;
    use UsesBinaryUuid;

    protected $table = 'users';

    /** @var list<string> */
    protected array $uuidColumns = ['created_by'];

    /** Convertit les UUID texte en binaire dans les where (voir UsesBinaryUuid). */
    protected static string $builder = UuidBuilder::class;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['name', 'email', 'phone', 'password', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'locked_until' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'version' => 'integer',
        ];
    }

    /** @return HasMany<UserSiteRole, $this> */
    public function siteRoles(): HasMany
    {
        return $this->hasMany(UserSiteRole::class, 'user_id');
    }
}

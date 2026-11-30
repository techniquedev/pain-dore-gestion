<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un utilisateur, un site, un rôle. Pas de SiteScope ici : le résolveur de
 * permissions filtre explicitement sur le site courant.
 *
 * @property string $user_id
 * @property string $role_id
 * @property string $site_id
 */
class UserSiteRole extends BaseModel
{
    protected $table = 'user_site_roles';

    protected array $uuidColumns = ['user_id', 'role_id', 'site_id', 'created_by'];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }
}

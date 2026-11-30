<?php

declare(strict_types=1);

namespace App\Models;

use App\Modules\Identity\Infrastructure\Models\User as IdentityUser;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Point d'entrée attendu par Laravel et le kit de démarrage (auth, factories).
 * Le vrai modèle vit dans le module Identity.
 */
class User extends IdentityUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;
}

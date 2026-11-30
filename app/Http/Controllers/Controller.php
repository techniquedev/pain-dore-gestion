<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Utilisateur connecté d'une route protégée par le middleware auth.
     * Lève AuthenticationException (401 / redirection vers la connexion) s'il manque.
     */
    protected function currentUser(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return $user;
    }
}

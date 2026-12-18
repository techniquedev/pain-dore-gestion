<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use DomainException;

/** Suppression refusée : l'article a déjà servi. L'écran propose de l'archiver à la place. */
final class ProductInUse extends DomainException
{
    public function __construct()
    {
        parent::__construct('Cet article a déjà été utilisé : il ne peut pas être supprimé. Vous pouvez l’archiver.');
    }
}

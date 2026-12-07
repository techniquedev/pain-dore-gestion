<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

enum AlertStatus: string
{
    case New = 'new';
    case InProgress = 'in_progress';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nouvelle',
            self::InProgress => 'En cours',
            self::Closed => 'Close',
        };
    }
}

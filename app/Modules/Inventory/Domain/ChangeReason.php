<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

/** Motifs d'une demande de modification par le magasinier central. */
enum ChangeReason: string
{
    case InsufficientStock = 'insufficient_stock';
    case Damaged = 'damaged';
    case Unavailable = 'unavailable';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::InsufficientStock => 'Stock insuffisant',
            self::Damaged => 'Produit abîmé',
            self::Unavailable => 'Produit non disponible',
            self::Other => 'Autre',
        };
    }
}

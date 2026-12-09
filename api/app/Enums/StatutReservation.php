<?php

namespace App\Enums;

enum StatutReservation: string
{
    case Active = 'ACTIVE';
    case Annulee = 'ANNULEE';
    case Retiree = 'RETIREE';
    case Expiree = 'EXPIREE';

    public function libelle(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Annulee => 'Annulée',
            self::Retiree => 'Retirée',
            self::Expiree => 'Expirée',
        };
    }
}

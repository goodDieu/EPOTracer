<?php

namespace App\Enums;

enum StatutSoutenance: string
{
    case Planifiee = 'PLANIFIEE';
    case Annulee = 'ANNULEE';
    case Tenue = 'TENUE';

    public function libelle(): string
    {
        return match ($this) {
            self::Planifiee => 'Planifiée',
            self::Annulee => 'Annulée',
            self::Tenue => 'Tenue',
        };
    }
}

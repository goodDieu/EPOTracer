<?php

namespace App\Enums;

enum StatutRencontre: string
{
    case Planifiee = 'PLANIFIEE';
    case Reportee = 'REPORTEE';
    case Annulee = 'ANNULEE';
    case Terminee = 'TERMINEE';

    public function libelle(): string
    {
        return match ($this) {
            self::Planifiee => 'Planifiée',
            self::Reportee => 'Reportée',
            self::Annulee => 'Annulée',
            self::Terminee => 'Terminée',
        };
    }
}

<?php

namespace App\Enums;

enum TypeProjet: string
{
    case Pfa = 'PFA';
    case Pfe = 'PFE';

    public function libelle(): string
    {
        return match ($this) {
            self::Pfa => 'Projet de fin d\'année',
            self::Pfe => 'Projet de fin d\'études',
        };
    }
}

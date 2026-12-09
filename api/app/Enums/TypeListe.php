<?php

namespace App\Enums;

enum TypeListe: string
{
    case Principale = 'PRINCIPALE';
    case Complementaire = 'COMPLEMENTAIRE';

    public function libelle(): string
    {
        return match ($this) {
            self::Principale => 'Principale',
            self::Complementaire => 'Complémentaire',
        };
    }
}

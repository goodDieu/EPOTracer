<?php

namespace App\Enums;

enum StatutInventaire: string
{
    case EnCours = 'EN_COURS';
    case Termine = 'TERMINE';

    public function libelle(): string
    {
        return match ($this) {
            self::EnCours => 'En cours',
            self::Termine => 'Terminé',
        };
    }
}

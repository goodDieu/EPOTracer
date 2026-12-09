<?php

namespace App\Enums;

enum StatutBon: string
{
    case EnCours = 'EN_COURS';
    case Confirme = 'CONFIRME';

    public function libelle(): string
    {
        return match ($this) {
            self::EnCours => 'En préparation',
            self::Confirme => 'Confirmé',
        };
    }
}

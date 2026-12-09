<?php

namespace App\Enums;

enum StatutDefaut: string
{
    case Ouvert = 'OUVERT';
    case Traite = 'TRAITE';

    public function libelle(): string
    {
        return match ($this) {
            self::Ouvert => 'Ouvert',
            self::Traite => 'Traité',
        };
    }
}

<?php

namespace App\Enums;

enum EtatComposant: string
{
    case Disponible = 'DISPONIBLE';
    case Reserve = 'RESERVE';
    case Remis = 'REMIS';
    case HorsService = 'HORS_SERVICE';
    case Rebut = 'REBUT';
    case Sorti = 'SORTI';

    public function libelle(): string
    {
        return match ($this) {
            self::Disponible => 'Disponible',
            self::Reserve => 'Réservé',
            self::Remis => 'Remis à un projet',
            self::HorsService => 'Hors service',
            self::Rebut => 'Au rebut',
            self::Sorti => 'Sorti du stock',
        };
    }
}

<?php

namespace App\Enums;

enum StatutAnnee: string
{
    case Preparation = 'PREPARATION';
    case Ouverte = 'OUVERTE';
    case Cloturee = 'CLOTUREE';

    public function libelle(): string
    {
        return match ($this) {
            self::Preparation => 'En préparation',
            self::Ouverte => 'Ouverte',
            self::Cloturee => 'Clôturée',
        };
    }
}

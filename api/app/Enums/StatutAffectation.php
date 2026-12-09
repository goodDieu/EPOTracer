<?php

namespace App\Enums;

enum StatutAffectation: string
{
    case EnCours = 'EN_COURS';
    case Cloturee = 'CLOTUREE';

    public function libelle(): string
    {
        return match ($this) {
            self::EnCours => 'En cours',
            self::Cloturee => 'Clôturée',
        };
    }
}

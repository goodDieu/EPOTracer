<?php

namespace App\Enums;

enum StatutParrainage: string
{
    case EnAttente = 'EN_ATTENTE';
    case Acceptee = 'ACCEPTEE';
    case Refusee = 'REFUSEE';
    case Annulee = 'ANNULEE';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Acceptee => 'Acceptée',
            self::Refusee => 'Refusée',
            self::Annulee => 'Annulée',
        };
    }
}

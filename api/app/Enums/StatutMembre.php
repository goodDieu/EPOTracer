<?php

namespace App\Enums;

enum StatutMembre: string
{
    case EnAttente = 'EN_ATTENTE';
    case Acceptee = 'ACCEPTEE';
    case Refusee = 'REFUSEE';
    case Annulee = 'ANNULEE';
    case Retiree = 'RETIREE';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'Invitation en attente',
            self::Acceptee => 'Membre',
            self::Refusee => 'Invitation refusée',
            self::Annulee => 'Invitation annulée',
            self::Retiree => 'Ne fait plus partie de l\'équipe',
        };
    }
}

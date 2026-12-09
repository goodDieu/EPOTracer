<?php

namespace App\Enums;

enum TypeMouvement: string
{
    case Entree = 'ENTREE';
    case Reservation = 'RESERVATION';
    case Liberation = 'LIBERATION';
    case Sortie = 'SORTIE';
    case Ajustement = 'AJUSTEMENT';
    case Inventaire = 'INVENTAIRE';

    public function libelle(): string
    {
        return match ($this) {
            self::Entree => 'Entrée en stock',
            self::Reservation => 'Réservation',
            self::Liberation => 'Libération',
            self::Sortie => 'Remise à un projet',
            self::Ajustement => 'Ajustement',
            self::Inventaire => 'Régularisation d\'inventaire',
        };
    }
}

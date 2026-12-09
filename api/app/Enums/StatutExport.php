<?php

namespace App\Enums;

enum StatutExport: string
{
    case EnAttente = 'EN_ATTENTE';
    case Pret = 'PRET';
    case Echec = 'ECHEC';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En préparation',
            self::Pret => 'Prêt',
            self::Echec => 'Échec',
        };
    }
}

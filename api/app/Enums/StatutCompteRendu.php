<?php

namespace App\Enums;

enum StatutCompteRendu: string
{
    case Brouillon = 'BROUILLON';
    case Soumis = 'SOUMIS';
    case Approuve = 'APPROUVE';
    case ModificationDemandee = 'MODIFICATION_DEMANDEE';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Soumis => 'Soumis à l\'encadrant',
            self::Approuve => 'Approuvé',
            self::ModificationDemandee => 'Modification demandée',
        };
    }
}

<?php

namespace App\Enums;

enum DecisionRestitution: string
{
    case Reintegre = 'REINTEGRE';
    case PrototypeConserve = 'PROTOTYPE_CONSERVE';
    case Rebut = 'REBUT';
    case RenduProprietaire = 'RENDU_PROPRIETAIRE';

    public function libelle(): string
    {
        return match ($this) {
            self::Reintegre => 'Réintégré au stock',
            self::PrototypeConserve => 'Prototype conservé',
            self::Rebut => 'Mis au rebut',
            self::RenduProprietaire => 'Rendu au propriétaire',
        };
    }
}

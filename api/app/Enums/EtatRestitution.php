<?php

namespace App\Enums;

enum EtatRestitution: string
{
    case BonEtat = 'BON_ETAT';
    case Endommage = 'ENDOMMAGE';
    case Manquant = 'MANQUANT';
    case Consomme = 'CONSOMME';
    case ConserveParEtudiant = 'CONSERVE_PAR_ETUDIANT';

    public function libelle(): string
    {
        return match ($this) {
            self::BonEtat => 'Bon état',
            self::Endommage => 'Endommagé',
            self::Manquant => 'Manquant',
            self::Consomme => 'Consommé',
            self::ConserveParEtudiant => 'Conservé dans le prototype',
        };
    }
}

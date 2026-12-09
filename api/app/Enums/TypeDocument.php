<?php

namespace App\Enums;

enum TypeDocument: string
{
    case Rapport = 'RAPPORT';
    case Presentation = 'PRESENTATION';
    case CahierDesCharges = 'CAHIER_DES_CHARGES';
    case Schema = 'SCHEMA';
    case CodeSource = 'CODE_SOURCE';
    case Autre = 'AUTRE';
    case RessourceEntreprise = 'RESSOURCE_ENTREPRISE';

    public function libelle(): string
    {
        return match ($this) {
            self::Rapport => 'Rapport',
            self::Presentation => 'Présentation',
            self::CahierDesCharges => 'Cahier des charges',
            self::Schema => 'Schéma',
            self::CodeSource => 'Code source',
            self::Autre => 'Autre document',
            self::RessourceEntreprise => 'Document de l\'entreprise',
        };
    }
}

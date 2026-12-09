<?php

namespace App\Enums;

enum OrigineSujet: string
{
    case Enseignant = 'ENSEIGNANT';
    case Etudiants = 'ETUDIANTS';
    case Entreprise = 'ENTREPRISE';

    public function libelle(): string
    {
        return match ($this) {
            self::Enseignant => 'Enseignant',
            self::Etudiants => 'Idée d\'étudiants',
            self::Entreprise => 'Entreprise',
        };
    }
}

<?php

namespace App\Enums;

enum TypeProfil: string
{
    case Etudiant = 'ETUDIANT';
    case Enseignant = 'ENSEIGNANT';
    case Administrateur = 'ADMINISTRATEUR';
    case Csaf = 'CSAF';
    case ResponsableLaboratoire = 'RESPONSABLE_LABORATOIRE';
    case Entreprise = 'ENTREPRISE';

    public function libelle(): string
    {
        return match ($this) {
            self::Etudiant => 'Étudiant',
            self::Enseignant => 'Enseignant',
            self::Administrateur => 'Administrateur',
            self::Csaf => 'CSAF',
            self::ResponsableLaboratoire => 'Responsable de laboratoire',
            self::Entreprise => 'Entreprise',
        };
    }
}

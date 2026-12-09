<?php

namespace App\Enums;

enum ProprieteComposant: string
{
    case Ecole = 'ECOLE';
    case Etudiant = 'ETUDIANT';

    public function libelle(): string
    {
        return match ($this) {
            self::Ecole => 'École',
            self::Etudiant => 'Étudiant',
        };
    }
}

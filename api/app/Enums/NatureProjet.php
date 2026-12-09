<?php

namespace App\Enums;

/** « Type de projet » de la fiche : projet académique ou projet d'entreprise. */
enum NatureProjet: string
{
    case Academique = 'ACADEMIQUE';
    case Entreprise = 'ENTREPRISE';

    public function libelle(): string
    {
        return match ($this) {
            self::Academique => 'Projet académique',
            self::Entreprise => 'Projet entreprise',
        };
    }
}

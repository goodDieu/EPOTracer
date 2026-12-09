<?php

namespace App\Enums;

enum ModeAffectation: string
{
    case ChoixCatalogue = 'CHOIX_CATALOGUE';
    case Initiateurs = 'INITIATEURS';
    case Exception = 'EXCEPTION';

    public function libelle(): string
    {
        return match ($this) {
            self::ChoixCatalogue => 'Choisi dans le catalogue',
            self::Initiateurs => 'Idée de l\'équipe',
            self::Exception => 'Affectation exceptionnelle',
        };
    }
}

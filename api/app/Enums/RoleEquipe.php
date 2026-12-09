<?php

namespace App\Enums;

enum RoleEquipe: string
{
    case Chef = 'CHEF';
    case Membre = 'MEMBRE';

    public function libelle(): string
    {
        return match ($this) {
            self::Chef => 'Chef d\'équipe',
            self::Membre => 'Membre',
        };
    }
}

<?php

namespace App\Enums;

enum RoleEncadrement: string
{
    case Encadrant = 'ENCADRANT';
    case CoEncadrant = 'CO_ENCADRANT';

    public function libelle(): string
    {
        return match ($this) {
            self::Encadrant => 'Encadrant',
            self::CoEncadrant => 'Co-encadrant',
        };
    }
}

<?php

namespace App\Enums;

enum StatutEquipe: string
{
    case Active = 'ACTIVE';
    case Dissoute = 'DISSOUTE';

    public function libelle(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Dissoute => 'Dissoute',
        };
    }
}

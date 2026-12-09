<?php

namespace App\Enums;

enum StatutPassation: string
{
    case Deposee = 'DEPOSEE';
    case Confirmee = 'CONFIRMEE';

    public function libelle(): string
    {
        return match ($this) {
            self::Deposee => 'Déposée',
            self::Confirmee => 'Confirmée par l\'encadrant',
        };
    }
}

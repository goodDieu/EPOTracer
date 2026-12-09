<?php

namespace App\Enums;

enum ModeSuivi: string
{
    case Unitaire = 'UNITAIRE';
    case ParLot = 'PAR_LOT';

    public function libelle(): string
    {
        return match ($this) {
            self::Unitaire => 'À l\'unité',
            self::ParLot => 'Par lot (quantité)',
        };
    }
}

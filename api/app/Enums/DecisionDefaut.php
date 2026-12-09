<?php

namespace App\Enums;

enum DecisionDefaut: string
{
    case RemisEnService = 'REMIS_EN_SERVICE';
    case HorsService = 'HORS_SERVICE';

    public function libelle(): string
    {
        return match ($this) {
            self::RemisEnService => 'Remis en service',
            self::HorsService => 'Mis hors service',
        };
    }
}

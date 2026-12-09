<?php

namespace App\Enums;

enum SensAvis: string
{
    case Favorable = 'FAVORABLE';
    case Reserve = 'RESERVE';
    case Defavorable = 'DEFAVORABLE';

    public function libelle(): string
    {
        return match ($this) {
            self::Favorable => 'Favorable',
            self::Reserve => 'Favorable avec réserves',
            self::Defavorable => 'Défavorable',
        };
    }
}

<?php

namespace App\Enums;

enum FormeRencontre: string
{
    case Presentiel = 'PRESENTIEL';
    case EnLigne = 'EN_LIGNE';

    public function libelle(): string
    {
        return match ($this) {
            self::Presentiel => 'En présentiel',
            self::EnLigne => 'En ligne',
        };
    }
}

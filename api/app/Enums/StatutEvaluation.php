<?php

namespace App\Enums;

enum StatutEvaluation: string
{
    case Brouillon = 'BROUILLON';
    case Publiee = 'PUBLIEE';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Publiee => 'Publiée',
        };
    }
}

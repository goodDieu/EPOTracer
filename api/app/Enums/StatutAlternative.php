<?php

namespace App\Enums;

enum StatutAlternative: string
{
    case Proposee = 'PROPOSEE';
    case Acceptee = 'ACCEPTEE';
    case Refusee = 'REFUSEE';

    public function libelle(): string
    {
        return match ($this) {
            self::Proposee => 'Proposée',
            self::Acceptee => 'Acceptée',
            self::Refusee => 'Refusée',
        };
    }
}

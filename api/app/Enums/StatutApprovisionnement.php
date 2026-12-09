<?php

namespace App\Enums;

enum StatutApprovisionnement: string
{
    case ACommander = 'A_COMMANDER';
    case Commandee = 'COMMANDEE';
    case Recue = 'RECUE';
    case Indisponible = 'INDISPONIBLE';

    public function libelle(): string
    {
        return match ($this) {
            self::ACommander => 'À commander',
            self::Commandee => 'Commandée',
            self::Recue => 'Reçue',
            self::Indisponible => 'Indisponible',
        };
    }
}

<?php

namespace App\Enums;

enum StatutListe: string
{
    case Brouillon = 'BROUILLON';
    case Soumise = 'SOUMISE';
    case Validee = 'VALIDEE';
    case Ajustee = 'AJUSTEE';
    case Rejetee = 'REJETEE';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Soumise => 'Soumise au CSAF',
            self::Validee => 'Validée',
            self::Ajustee => 'Validée avec ajustements',
            self::Rejetee => 'Rejetée',
        };
    }
}

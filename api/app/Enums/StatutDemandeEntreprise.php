<?php

namespace App\Enums;

enum StatutDemandeEntreprise: string
{
    case EnAttente = 'EN_ATTENTE';
    case Validee = 'VALIDEE';
    case Refusee = 'REFUSEE';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Validee => 'Validée',
            self::Refusee => 'Refusée',
        };
    }
}

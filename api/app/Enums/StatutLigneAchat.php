<?php

namespace App\Enums;

enum StatutLigneAchat: string
{
    case EnAttente = 'EN_ATTENTE';
    case Validee = 'VALIDEE';
    case Ajustee = 'AJUSTEE';
    case Refusee = 'REFUSEE';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Validee => 'Validée',
            self::Ajustee => 'Quantité ajustée',
            self::Refusee => 'Refusée',
        };
    }
}

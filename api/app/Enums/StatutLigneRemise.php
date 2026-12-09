<?php

namespace App\Enums;

enum StatutLigneRemise: string
{
    case AVerifier = 'A_VERIFIER';
    case Remise = 'REMISE';
    case Manquante = 'MANQUANTE';
    case AchatPersonnel = 'ACHAT_PERSONNEL';
    case Remplacee = 'REMPLACEE';

    public function libelle(): string
    {
        return match ($this) {
            self::AVerifier => 'À vérifier',
            self::Remise => 'Remise',
            self::Manquante => 'Manquante',
            self::AchatPersonnel => 'Achat personnel',
            self::Remplacee => 'Remplacée',
        };
    }
}

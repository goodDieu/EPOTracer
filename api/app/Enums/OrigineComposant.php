<?php

namespace App\Enums;

enum OrigineComposant: string
{
    case AchatEcole = 'ACHAT_ECOLE';
    case Don = 'DON';
    case Recuperation = 'RECUPERATION';
    case AchatPersonnel = 'ACHAT_PERSONNEL';
    case Inventaire = 'INVENTAIRE';

    public function libelle(): string
    {
        return match ($this) {
            self::AchatEcole => 'Achat de l\'école',
            self::Don => 'Don',
            self::Recuperation => 'Récupération',
            self::AchatPersonnel => 'Achat personnel',
            self::Inventaire => 'Inventaire initial',
        };
    }
}

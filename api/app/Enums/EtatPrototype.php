<?php

namespace App\Enums;

enum EtatPrototype: string
{
    case Fonctionnel = 'FONCTIONNEL';
    case Partiel = 'PARTIEL';
    case NonFonctionnel = 'NON_FONCTIONNEL';

    public function libelle(): string
    {
        return match ($this) {
            self::Fonctionnel => 'Fonctionnel',
            self::Partiel => 'Partiellement fonctionnel',
            self::NonFonctionnel => 'Non fonctionnel',
        };
    }
}

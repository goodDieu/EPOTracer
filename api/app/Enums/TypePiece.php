<?php

namespace App\Enums;

enum TypePiece: string
{
    case Cnib = 'CNIB';
    case CarteEtudiant = 'CARTE_ETUDIANT';
    case Passeport = 'PASSEPORT';
    case Autre = 'AUTRE';

    public function libelle(): string
    {
        return match ($this) {
            self::Cnib => 'CNIB',
            self::CarteEtudiant => 'Carte d\'étudiant',
            self::Passeport => 'Passeport',
            self::Autre => 'Autre pièce',
        };
    }
}

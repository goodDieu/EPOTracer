<?php

namespace App\Enums;

enum StatutImport: string
{
    case Analyse = 'ANALYSE';
    case Confirme = 'CONFIRME';
    case Annule = 'ANNULE';
}

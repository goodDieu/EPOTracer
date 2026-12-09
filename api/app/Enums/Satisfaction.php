<?php

namespace App\Enums;

enum Satisfaction: string
{
    case Satisfaisant = 'SATISFAISANT';
    case PartiellementSatisfaisant = 'PARTIELLEMENT_SATISFAISANT';
    case Insatisfaisant = 'INSATISFAISANT';

    public function libelle(): string
    {
        return match ($this) {
            self::Satisfaisant => 'Satisfaisant',
            self::PartiellementSatisfaisant => 'Partiellement satisfaisant',
            self::Insatisfaisant => 'Insatisfaisant',
        };
    }
}

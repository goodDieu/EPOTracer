<?php

namespace App\Enums;

enum StatutSujet: string
{
    case Brouillon = 'BROUILLON';
    case Soumis = 'SOUMIS';
    case EnEvaluation = 'EN_EVALUATION';
    case Disponible = 'DISPONIBLE';
    case Attribue = 'ATTRIBUE';
    case Refuse = 'REFUSE';
    case Retire = 'RETIRE';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Soumis => 'Soumis',
            self::EnEvaluation => 'En évaluation',
            self::Disponible => 'Disponible',
            self::Attribue => 'Attribué',
            self::Refuse => 'Refusé',
            self::Retire => 'Retiré',
        };
    }

    /** La fiche peut encore être modifiée par son auteur. */
    public function modifiable(): bool
    {
        return in_array($this, [self::Brouillon, self::Soumis, self::Disponible, self::Refuse], true);
    }
}

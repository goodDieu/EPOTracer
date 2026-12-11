<?php

namespace App\Support;

use App\Models\Classe;
use App\Models\Filiere;
use Illuminate\Validation\Validator;

/**
 * Cohérence Département → Filière → Classe dans les formulaires :
 * une classe appartient à une filière, une filière à un département.
 */
final class Hierarchie
{
    /** Ajoute les erreurs de cohérence au validateur (champs departement_id, filiere_id, classe_id). */
    public static function verifier(Validator $validator, mixed $departementId, mixed $filiereId, mixed $classeId): void
    {
        $departementId = is_string($departementId) && $departementId !== '' ? $departementId : null;
        $filiereId = is_string($filiereId) && $filiereId !== '' ? $filiereId : null;
        $classeId = is_string($classeId) && $classeId !== '' ? $classeId : null;

        if ($classeId !== null && $filiereId === null) {
            $validator->errors()->add('filiere_id', 'Choisissez d\'abord la filière de la classe.');

            return;
        }
        if ($filiereId !== null && $departementId === null) {
            $validator->errors()->add('departement_id', 'Choisissez d\'abord le département de la filière.');

            return;
        }
        if ($filiereId !== null && ! Filiere::whereKey($filiereId)->where('departement_id', $departementId)->exists()) {
            $validator->errors()->add('filiere_id', 'Cette filière n\'appartient pas au département choisi.');
        }
        if ($classeId !== null && ! Classe::whereKey($classeId)->where('filiere_id', $filiereId)->exists()) {
            $validator->errors()->add('classe_id', 'Cette classe n\'appartient pas à la filière choisie.');
        }
    }
}

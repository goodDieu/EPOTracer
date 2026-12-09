<?php

namespace App\Http\Requests;

use App\Enums\NatureProjet;
use App\Enums\NiveauEtude;
use App\Enums\TypeProjet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Rubriques de la fiche. Les brouillons peuvent être incomplets ; la complétude est vérifiée à la soumission.
 */
class SujetRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'titre' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'min:3', 'max:255'],
            'type_projet' => ['sometimes', Rule::enum(TypeProjet::class)],
            'nature' => ['sometimes', Rule::enum(NatureProjet::class)],
            'description' => ['nullable', 'string', 'max:20000'],
            'objectif_general' => ['nullable', 'string', 'max:5000'],
            'objectifs_specifiques' => ['sometimes', 'array', 'max:30'],
            'objectifs_specifiques.*' => ['nullable', 'string', 'max:1000'],
            'taches' => ['sometimes', 'array', 'max:40'],
            'taches.*' => ['nullable', 'string', 'max:1000'],
            'mots_cles' => ['sometimes', 'array', 'max:20'],
            'mots_cles.*' => ['nullable', 'string', 'max:80'],
            'niveau_etude' => ['nullable', Rule::enum(NiveauEtude::class)],
            'filiere_id' => ['nullable', 'uuid', 'exists:filieres,id'],
            'competences' => ['nullable', 'string', 'max:2000'],
            'bibliographies' => ['sometimes', 'array', 'max:40'],
            'bibliographies.*' => ['nullable', 'string', 'max:1000'],
            'departement_id' => ['sometimes', 'uuid', 'exists:departements,id'],
            'projet_source_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}

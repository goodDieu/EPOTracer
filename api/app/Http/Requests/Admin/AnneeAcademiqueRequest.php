<?php

namespace App\Http\Requests\Admin;

use App\Models\AnneeAcademique;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnneeAcademiqueRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $annee = $this->route('annee');
        $requis = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'libelle' => [$requis, 'string', 'regex:/^\d{4}-\d{4}$/', Rule::unique('annees_academiques', 'libelle')
                ->ignore($annee instanceof AnneeAcademique ? $annee->id : null)],
            'date_debut' => [$requis, 'date'],
            'date_fin' => [$requis, 'date', 'after:date_debut'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['libelle.regex' => 'Le libellé doit avoir la forme 2026-2027.'];
    }
}

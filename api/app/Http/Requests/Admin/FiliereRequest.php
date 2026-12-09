<?php

namespace App\Http\Requests\Admin;

use App\Models\Filiere;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiliereRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $filiere = $this->route('filiere');
        $departementId = $this->input('departement_id', $filiere instanceof Filiere ? $filiere->departement_id : null);
        $requis = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'departement_id' => [$requis, 'uuid', 'exists:departements,id'],
            'nom' => [$requis, 'string', 'max:150', Rule::unique('filieres', 'nom')
                ->where('departement_id', $departementId)
                ->ignore($filiere instanceof Filiere ? $filiere->id : null)],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

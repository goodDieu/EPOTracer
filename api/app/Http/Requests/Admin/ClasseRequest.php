<?php

namespace App\Http\Requests\Admin;

use App\Models\Classe;
use App\Models\Filiere;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ClasseRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $classe = $this->route('classe');
        $departementId = $this->input('departement_id', $classe instanceof Classe ? $classe->departement_id : null);
        $requis = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'departement_id' => [$requis, 'uuid', 'exists:departements,id'],
            'filiere_id' => ['nullable', 'uuid', 'exists:filieres,id'],
            'nom' => [$requis, 'string', 'max:100', Rule::unique('classes', 'nom')
                ->where('departement_id', $departementId)
                ->ignore($classe instanceof Classe ? $classe->id : null)],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $filiereId = $this->input('filiere_id');
            $classe = $this->route('classe');
            $departementId = $this->input('departement_id', $classe instanceof Classe ? $classe->departement_id : null);

            if (is_string($filiereId) && Filiere::whereKey($filiereId)->where('departement_id', '!=', $departementId)->exists()) {
                $validator->errors()->add('filiere_id', 'Cette filière appartient à un autre département.');
            }
        }];
    }
}

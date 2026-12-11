<?php

namespace App\Http\Requests\Admin;

use App\Models\Classe;
use App\Models\Filiere;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ClasseRequest extends FormRequest
{
    /**
     * Le département d'une classe est celui de sa filière (fourni ou déduit).
     */
    protected function prepareForValidation(): void
    {
        $filiere = is_string($this->input('filiere_id')) ? Filiere::find($this->input('filiere_id')) : null;
        if ($filiere instanceof Filiere && ! $this->filled('departement_id')) {
            $this->merge(['departement_id' => $filiere->departement_id]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $classe = $this->route('classe');
        $filiereId = $this->input('filiere_id', $classe instanceof Classe ? $classe->filiere_id : null);
        $requis = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'departement_id' => [$requis, 'uuid', 'exists:departements,id'],
            'filiere_id' => [$requis, 'uuid', 'exists:filieres,id'],
            'nom' => [$requis, 'string', 'max:100', Rule::unique('classes', 'nom')
                ->where('filiere_id', $filiereId)
                ->ignore($classe instanceof Classe ? $classe->id : null)],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $classe = $this->route('classe');
            $filiereId = $this->input('filiere_id', $classe instanceof Classe ? $classe->filiere_id : null);
            $departementId = $this->input('departement_id', $classe instanceof Classe ? $classe->departement_id : null);

            if (is_string($filiereId) && Filiere::whereKey($filiereId)->where('departement_id', '!=', $departementId)->exists()) {
                $validator->errors()->add('filiere_id', 'Cette filière appartient à un autre département.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'filiere_id.required' => 'Choisissez la filière de la classe.',
            'nom.unique' => 'Cette filière a déjà une classe de ce nom.',
        ];
    }
}

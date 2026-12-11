<?php

namespace App\Http\Requests\Admin;

use App\Models\EtudiantAutorise;
use App\Support\Hierarchie;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class EtudiantAutoriseRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('ine'))) {
            $this->merge(['ine' => mb_strtoupper(trim($this->input('ine')))]);
        }
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $ligne = $this->route('etudiantAutorise');
        $id = $ligne instanceof EtudiantAutorise ? $ligne->id : null;
        $requis = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'ine' => [$requis, 'string', 'regex:/^[A-Z0-9]{6,30}$/', Rule::unique('etudiants_autorises', 'ine')->ignore($id)],
            'email' => [$requis, 'email', 'max:255', Rule::unique('etudiants_autorises', 'email')->ignore($id)],
            'institut_id' => ['nullable', 'uuid', 'exists:instituts,id'],
            'departement_id' => [$requis, 'uuid', 'exists:departements,id'],
            'filiere_id' => ['nullable', 'uuid', 'exists:filieres,id'],
            'classe_id' => ['nullable', 'uuid', 'exists:classes,id'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $ligne = $this->route('etudiantAutorise');
            $existante = $ligne instanceof EtudiantAutorise ? $ligne : null;
            Hierarchie::verifier($validator,
                $this->input('departement_id', $existante?->departement_id),
                $this->has('filiere_id') ? $this->input('filiere_id') : $existante?->filiere_id,
                $this->has('classe_id') ? $this->input('classe_id') : $existante?->classe_id);
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ine.regex' => 'L\'INE ne contient que des lettres et des chiffres (6 à 30 caractères).',
            'ine.unique' => 'Cet INE figure déjà dans la liste officielle.',
            'email.unique' => 'Cette adresse figure déjà dans la liste officielle.',
        ];
    }
}

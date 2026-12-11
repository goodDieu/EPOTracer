<?php

namespace App\Http\Requests\Auth;

use App\Support\Hierarchie;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class InscriptionEtudiantRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'ine' => is_string($this->input('ine')) ? mb_strtoupper(trim($this->input('ine'))) : $this->input('ine'),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ine' => ['required', 'string', 'regex:/^[A-Z0-9]{6,30}$/', 'unique:etudiants,ine'],
            'email' => ['required', 'email', 'max:255', Rule::unique('utilisateurs', 'email')->whereNull('deleted_at')],
            'nom' => ['required', 'string', 'max:100'],
            'prenom' => ['required', 'string', 'max:100'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'confirmed', 'max:255', Password::defaults()],
            // Rattachement facultatif à l'inscription (complétable plus tard dans le profil), mais cohérent.
            'departement_id' => ['nullable', 'uuid', 'exists:departements,id'],
            'filiere_id' => ['nullable', 'uuid', 'exists:filieres,id'],
            'classe_id' => ['nullable', 'uuid', 'exists:classes,id'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            Hierarchie::verifier($validator, $this->input('departement_id'), $this->input('filiere_id'), $this->input('classe_id'));
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ine.regex' => 'L\'INE ne contient que des lettres et des chiffres (6 à 30 caractères).',
            'ine.unique' => 'Un compte existe déjà avec cet INE. Connectez-vous ou utilisez « Mot de passe oublié ».',
            'email.unique' => 'Un compte existe déjà avec cette adresse. Connectez-vous ou utilisez « Mot de passe oublié ».',
        ];
    }
}

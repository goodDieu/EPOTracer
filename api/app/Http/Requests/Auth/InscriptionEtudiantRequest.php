<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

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
        ];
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

<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class InscriptionEntrepriseRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:100'],
            'prenom' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('utilisateurs', 'email')->whereNull('deleted_at')],
            'telephone' => ['nullable', 'string', 'max:30'],
            'poste' => ['nullable', 'string', 'max:100'],
            'password' => ['required', 'string', 'confirmed', 'max:255', Password::defaults()],
            'departement_id' => ['required', 'uuid', 'exists:departements,id'],
            'raison_sociale' => ['required', 'string', 'max:200'],
            'secteur_activite' => ['nullable', 'string', 'max:100'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:100'],
            'pays' => ['nullable', 'string', 'max:100'],
            'telephone_entreprise' => ['nullable', 'string', 'max:30'],
            'email_entreprise' => ['nullable', 'email', 'max:255'],
            'site_web' => ['nullable', 'url:http,https', 'max:255'],
        ];
    }
}

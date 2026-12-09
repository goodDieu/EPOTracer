<?php

namespace App\Http\Requests\Admin;

use App\Enums\TypeProfil;
use App\Models\Classe;
use App\Models\Utilisateur;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Création / modification d'un compte par l'administration, avec les données propres au profil.
 */
class CompteRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
        if (is_string($this->input('ine'))) {
            $this->merge(['ine' => mb_strtoupper(trim($this->input('ine')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $compte = $this->route('compte');
        $id = $compte instanceof Utilisateur ? $compte->id : null;
        $creation = $this->isMethod('POST');
        $requis = $creation ? 'required' : 'sometimes';
        $profil = $creation ? TypeProfil::tryFrom((string) $this->input('type_profil')) : ($compte instanceof Utilisateur ? $compte->type_profil : null);

        return [
            'nom' => [$requis, 'string', 'max:100'],
            'prenom' => [$requis, 'string', 'max:100'],
            'email' => [$requis, 'email', 'max:255', Rule::unique('utilisateurs', 'email')->ignore($id)->whereNull('deleted_at')],
            'telephone' => ['nullable', 'string', 'max:30'],
            'type_profil' => $creation ? ['required', new Enum(TypeProfil::class)] : ['prohibited'],
            // Mot de passe provisoire facultatif : à défaut, celui défini dans le profil de l'admin.
            'password' => $creation ? ['nullable', 'string', 'max:255', Password::defaults()] : ['prohibited'],

            'departement_id' => [Rule::requiredIf(in_array($profil, [TypeProfil::Enseignant, TypeProfil::Etudiant], true) && $creation), 'nullable', 'uuid', 'exists:departements,id'],
            'grade' => ['nullable', 'string', 'max:60'],
            'specialite' => ['nullable', 'string', 'max:120'],
            'ine' => [Rule::requiredIf($profil === TypeProfil::Etudiant && $creation), 'nullable', 'string', 'max:30',
                Rule::unique('etudiants', 'ine')->ignore($id, 'utilisateur_id')],
            'classe_id' => ['nullable', 'uuid', 'exists:classes,id'],
            'laboratoire_ids' => ['nullable', 'array'],
            'laboratoire_ids.*' => ['uuid', 'distinct', 'exists:laboratoires,id'],
            'fonction' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $classeId = $this->input('classe_id');
            $departementId = $this->input('departement_id');
            if (is_string($classeId) && is_string($departementId)
                && Classe::whereKey($classeId)->where('departement_id', '!=', $departementId)->exists()) {
                $validator->errors()->add('classe_id', 'Cette classe appartient à un autre département.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'departement_id.required' => 'Choisissez le département de rattachement.',
            'ine.required' => 'L\'INE est obligatoire pour un étudiant.',
            'ine.unique' => 'Cet INE est déjà utilisé par un autre étudiant.',
            'email.unique' => 'Un compte utilise déjà cette adresse e-mail.',
        ];
    }
}

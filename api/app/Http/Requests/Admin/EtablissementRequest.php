<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class EtablissementRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:200'],
            'sigle' => ['nullable', 'string', 'max:30'],
            'ministere' => ['nullable', 'string', 'max:255'],
            'secretariat' => ['nullable', 'string', 'max:255'],
            'direction' => ['nullable', 'string', 'max:255'],
            'direction_adjointe' => ['nullable', 'string', 'max:255'],
            'pays' => ['required', 'string', 'max:100'],
            'devise' => ['nullable', 'string', 'max:150'],
            'ville' => ['nullable', 'string', 'max:100'],
            'email_expediteur' => ['nullable', 'email', 'max:255'],
            'nom_expediteur' => ['nullable', 'string', 'max:150'],
        ];
    }
}

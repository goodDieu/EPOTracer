<?php

namespace App\Http\Requests\Admin;

use App\Models\Departement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DepartementRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $departement = $this->route('departement');
        $id = $departement instanceof Departement ? $departement->id : null;
        $requis = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'institut_id' => ['nullable', 'uuid', 'exists:instituts,id'],
            'nom' => [$requis, 'string', 'max:150', Rule::unique('departements', 'nom')->ignore($id)],
            'code' => [$requis, 'string', 'max:20', Rule::unique('departements', 'code')->ignore($id)],
            'duree_reservation_jours' => ['sometimes', 'integer', 'min:1', 'max:365'],
        ];
    }
}

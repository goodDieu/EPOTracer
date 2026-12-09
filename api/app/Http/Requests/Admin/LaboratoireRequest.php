<?php

namespace App\Http\Requests\Admin;

use App\Models\Laboratoire;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LaboratoireRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $laboratoire = $this->route('laboratoire');
        $id = $laboratoire instanceof Laboratoire ? $laboratoire->id : null;
        $requis = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'nom' => [$requis, 'string', 'max:150', Rule::unique('laboratoires', 'nom')->ignore($id)],
            'code' => [$requis, 'string', 'max:20', Rule::unique('laboratoires', 'code')->ignore($id)],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

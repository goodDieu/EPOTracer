<?php

namespace App\Http\Requests\Admin;

use App\Models\Institut;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InstitutRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $institut = $this->route('institut');
        $id = $institut instanceof Institut ? $institut->id : null;
        $requis = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'nom' => [$requis, 'string', 'max:150', Rule::unique('instituts', 'nom')->ignore($id)],
            'code' => [$requis, 'string', 'max:20', Rule::unique('instituts', 'code')->ignore($id)],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

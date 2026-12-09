<?php

namespace App\Http\Resources\Admin;

use App\Models\Institut;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Institut */
class InstitutResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'code' => $this->code,
            'description' => $this->description,
            'nombre_departements' => $this->whenCounted('departements'),
        ];
    }
}

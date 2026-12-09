<?php

namespace App\Http\Resources\Admin;

use App\Models\Filiere;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Filiere */
class FiliereResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'description' => $this->description,
            'departement' => $this->whenLoaded('departement', fn () => ['id' => $this->departement->id, 'nom' => $this->departement->nom]),
            'nombre_classes' => $this->whenCounted('classes'),
        ];
    }
}

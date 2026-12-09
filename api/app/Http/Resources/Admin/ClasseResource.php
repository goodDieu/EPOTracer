<?php

namespace App\Http\Resources\Admin;

use App\Models\Classe;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Classe */
class ClasseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'departement' => $this->whenLoaded('departement', fn () => ['id' => $this->departement->id, 'nom' => $this->departement->nom]),
            'filiere' => $this->whenLoaded('filiere', fn () => $this->filiere ? ['id' => $this->filiere->id, 'nom' => $this->filiere->nom] : null),
        ];
    }
}

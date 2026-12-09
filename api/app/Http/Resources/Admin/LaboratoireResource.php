<?php

namespace App\Http\Resources\Admin;

use App\Models\Laboratoire;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Laboratoire */
class LaboratoireResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'code' => $this->code,
            'description' => $this->description,
            'responsables' => $this->whenLoaded('responsables', fn () => $this->responsables
                ->map(fn (Utilisateur $u): array => ['id' => $u->id, 'nom_complet' => $u->nom_complet])
                ->values()),
        ];
    }
}

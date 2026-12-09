<?php

namespace App\Http\Resources;

use App\Models\ModeleComposant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Modèle du catalogue, avec la disponibilité calculée par la requête (disponibles_unites, disponibles_lots).
 *
 * @mixin ModeleComposant
 */
class ModeleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'designation' => $this->designation,
            'reference' => $this->reference,
            'fabricant' => $this->fabricant,
            'caracteristiques' => $this->caracteristiques,
            'prix_indicatif' => $this->prix_indicatif,
            'mode_suivi' => ['code' => $this->mode_suivi->value, 'libelle' => $this->mode_suivi->libelle()],
            'categorie' => ['id' => $this->categorie->id, 'libelle' => $this->categorie->libelle],
            'actif' => $this->actif,
            'disponible' => (int) ($this->getAttribute('disponibles_unites') ?? 0) + (int) ($this->getAttribute('disponibles_lots') ?? 0),
        ];
    }
}

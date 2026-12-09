<?php

namespace App\Http\Resources\Admin;

use App\Models\Departement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Departement */
class DepartementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'code' => $this->code,
            'duree_reservation_jours' => $this->duree_reservation_jours,
            'institut' => $this->whenLoaded('institut', fn () => $this->institut ? ['id' => $this->institut->id, 'nom' => $this->institut->nom] : null),
            'chef' => $this->whenLoaded('chefActuel', fn () => $this->chefActuel ? [
                'id' => $this->chefActuel->enseignant_id,
                'nom_complet' => $this->chefActuel->enseignant->nom_complet,
                'depuis' => $this->chefActuel->date_debut->toDateString(),
            ] : null),
            'nombre_filieres' => $this->whenCounted('filieres'),
            'nombre_classes' => $this->whenCounted('classes'),
        ];
    }
}

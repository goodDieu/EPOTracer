<?php

namespace App\Http\Resources\Admin;

use App\Enums\TypeProjet;
use App\Models\Departement;
use App\Models\RegleDepartement;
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
            // Taille maximale des équipes (valeur par défaut si le département n'a rien fixé).
            'regles' => $this->whenLoaded('regles', fn () => collect(TypeProjet::cases())->map(fn (TypeProjet $type): array => [
                'type_projet' => $type->value,
                'libelle' => $type->libelle(),
                'taille_equipe_max' => $this->regles->firstWhere('type_projet', $type)->taille_equipe_max ?? RegleDepartement::TAILLE_PAR_DEFAUT,
            ])->values()),
            'nombre_filieres' => $this->whenCounted('filieres'),
            'nombre_classes' => $this->whenCounted('classes'),
        ];
    }
}

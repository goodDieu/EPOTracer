<?php

namespace App\Http\Resources\Admin;

use App\Models\AnneeAcademique;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AnneeAcademique */
class AnneeAcademiqueResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'libelle' => $this->libelle,
            'date_debut' => $this->date_debut->toDateString(),
            'date_fin' => $this->date_fin->toDateString(),
            'statut' => ['code' => $this->statut->value, 'libelle' => $this->statut->libelle()],
        ];
    }
}

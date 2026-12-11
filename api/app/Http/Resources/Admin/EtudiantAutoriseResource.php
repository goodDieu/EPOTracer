<?php

namespace App\Http\Resources\Admin;

use App\Models\EtudiantAutorise;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EtudiantAutorise */
class EtudiantAutoriseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ine' => $this->ine,
            'email' => $this->email,
            'institut' => $this->institut ? ['id' => $this->institut->id, 'nom' => $this->institut->nom] : null,
            'departement' => ['id' => $this->departement->id, 'nom' => $this->departement->nom],
            'filiere' => $this->filiere ? ['id' => $this->filiere->id, 'nom' => $this->filiere->nom] : null,
            'classe' => $this->classe ? ['id' => $this->classe->id, 'nom' => $this->classe->nom] : null,
            'inscrit' => $this->estInscrit(),
            'inscrit_le' => $this->inscrit_le?->toIso8601String(),
            'compte' => $this->utilisateur ? ['id' => $this->utilisateur->id, 'nom_complet' => $this->utilisateur->nom_complet] : null,
        ];
    }
}

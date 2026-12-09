<?php

namespace App\Http\Resources;

use App\Models\Lot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Lot */
class LotResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'modele' => ['id' => $this->modele->id, 'designation' => $this->modele->designation, 'reference' => $this->modele->reference, 'categorie' => $this->modele->categorie->libelle],
            'emplacement' => ['id' => $this->emplacement->id, 'nom' => $this->emplacement->nom, 'laboratoire' => $this->emplacement->laboratoire->nom],
            'quantite_totale' => $this->quantite_totale,
            'quantite_reservee' => $this->quantite_reservee,
            'quantite_disponible' => $this->quantite_totale - $this->quantite_reservee,
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['modele.categorie', 'emplacement.laboratoire'];
    }
}

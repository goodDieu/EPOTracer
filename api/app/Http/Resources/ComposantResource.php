<?php

namespace App\Http\Resources;

use App\Models\Composant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Composant */
class ComposantResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'identifiant' => $this->identifiant,
            'modele' => ['id' => $this->modele->id, 'designation' => $this->modele->designation, 'reference' => $this->modele->reference, 'categorie' => $this->modele->categorie->libelle],
            'emplacement' => $this->emplacement ? ['id' => $this->emplacement->id, 'nom' => $this->emplacement->nom, 'laboratoire' => $this->emplacement->laboratoire->nom] : null,
            'etat' => ['code' => $this->etat->value, 'libelle' => $this->etat->libelle()],
            'propriete' => ['code' => $this->propriete->value, 'libelle' => $this->propriete->libelle()],
            'origine' => ['code' => $this->origine->value, 'libelle' => $this->origine->libelle()],
            'proprietaire' => $this->proprietaire?->nom_complet,
            'date_acquisition' => $this->date_acquisition?->toDateString(),
            'motif_hors_service' => $this->motif_hors_service,
            'impressions_etiquette' => $this->impressions_etiquette,
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['modele.categorie', 'emplacement.laboratoire', 'proprietaire'];
    }
}

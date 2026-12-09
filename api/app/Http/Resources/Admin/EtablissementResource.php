<?php

namespace App\Http\Resources\Admin;

use App\Models\AnneeAcademique;
use App\Models\Etablissement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Etablissement */
class EtablissementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $annee = AnneeAcademique::ouverte();

        return [
            'nom' => $this->nom,
            'sigle' => $this->sigle,
            'ministere' => $this->ministere,
            'secretariat' => $this->secretariat,
            'direction' => $this->direction,
            'direction_adjointe' => $this->direction_adjointe,
            'pays' => $this->pays,
            'devise' => $this->devise,
            'ville' => $this->ville,
            'email_expediteur' => $this->email_expediteur,
            'nom_expediteur' => $this->nom_expediteur,
            'logo_url' => $this->logo_chemin ? '/api/v1/etablissement/logo?v='.$this->updated_at?->timestamp : null,
            'annee_ouverte' => $annee?->libelle,
        ];
    }
}

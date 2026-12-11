<?php

namespace App\Http\Resources;

use App\Models\RessourceProjet;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RessourceProjet */
class RessourceProjetResource extends JsonResource
{
    /** @return array<string, mixed> */
    public static function donnees(RessourceProjet $r, Utilisateur $moi): array
    {
        $r->loadMissing(['archive', 'projet', 'ajoutePar']);

        return [
            'id' => $r->id,
            'type' => $r->type,
            'libelle' => $r->libelle,
            'url' => $r->type === RessourceProjet::LIEN ? $r->url : null,
            'format_mime' => $r->format_mime,
            'taille_octets' => $r->taille_octets,
            'ajoute_par' => $r->ajoutePar?->nom_complet,
            'ajoute_le' => $r->created_at->toIso8601String(),
            'supprimable' => $moi->estAdministrateur() || $r->ajoute_par_id === $moi->id
                || ($r->archive !== null && $moi->departementDirigeId() === $r->archive->departement_id)
                || ($r->projet !== null && $moi->departementDirigeId() === $r->projet->departement_id),
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Utilisateur $moi */
        $moi = $request->user();

        return self::donnees($this->resource, $moi);
    }
}

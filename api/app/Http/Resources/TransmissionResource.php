<?php

namespace App\Http\Resources;

use App\Models\LigneApprovisionnement;
use App\Models\Transmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Transmission */
class TransmissionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $rapport = $this->getRelation('rapport');

        return [
            'id' => $this->id,
            'date' => $this->created_at->toIso8601String(),
            'commentaire' => $this->commentaire,
            'agent' => $this->agent?->nom_complet,
            'laboratoire' => $this->laboratoire->nom,
            'liste' => ['id' => $this->liste->id, 'version' => $this->liste->version, 'type' => $this->liste->type->libelle(), 'total_valide' => $this->liste->total_valide],
            'projet' => ['id' => $this->liste->projet->id, 'titre' => $this->liste->projet->titre, 'equipe' => $this->liste->projet->equipe->nom],
            'lignes' => $this->lignes->map(fn (LigneApprovisionnement $l): array => [
                'id' => $l->id,
                'designation' => $l->ligneAchat->designation,
                'modele' => $l->ligneAchat->modele ? ['id' => $l->ligneAchat->modele->id, 'designation' => $l->ligneAchat->modele->designation] : null,
                'quantite_accordee' => $l->ligneAchat->quantite_accordee,
                'prix_unitaire_estime' => $l->ligneAchat->prix_unitaire,
                'statut' => ['code' => $l->statut->value, 'libelle' => $l->statut->libelle()],
                'quantite_recue' => $l->quantite_recue,
                'prix_reel_unitaire' => $l->prix_reel_unitaire,
                'total_reel' => $l->quantite_recue !== null && $l->prix_reel_unitaire !== null ? $l->quantite_recue * $l->prix_reel_unitaire : null,
                'fournisseur' => $l->fournisseur,
                'commandee_le' => $l->commandee_le?->toDateString(),
                'recue_le' => $l->recue_le?->toDateString(),
                'motif_indisponibilite' => $l->motif_indisponibilite,
            ])->values(),
            'rapport' => $rapport ? ['total_reel' => $rapport->total_reel, 'commentaire' => $rapport->commentaire, 'date' => $rapport->created_at->toIso8601String(),
                'responsable' => $rapport->responsable?->nom_complet] : null,
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['agent', 'laboratoire', 'liste.projet.equipe', 'lignes.ligneAchat.modele', 'rapport.responsable'];
    }
}

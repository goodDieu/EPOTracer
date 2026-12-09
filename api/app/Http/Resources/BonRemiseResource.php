<?php

namespace App\Http\Resources;

use App\Enums\StatutAlternative;
use App\Enums\StatutBon;
use App\Enums\StatutLigneRemise;
use App\Models\AccuseReception;
use App\Models\BonRemise;
use App\Models\LigneRemise;
use App\Models\MembreEquipe;
use App\Models\PropositionAlternative;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BonRemise */
class BonRemiseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Utilisateur|null $moi */
        $moi = $request->user();
        $equipe = $this->projet->equipe;
        $membre = $moi !== null && $equipe->aPourMembre($moi);
        $responsable = $moi?->gereLaboratoire($this->laboratoire_id) === true;
        $enCours = $this->statut === StatutBon::EnCours;
        $signataires = $this->accuses->pluck('etudiant_id');

        return [
            'id' => $this->id,
            'statut' => ['code' => $this->statut->value, 'libelle' => $this->statut->libelle()],
            'date' => $this->created_at->toIso8601String(),
            'confirme_le' => $this->confirme_le?->toIso8601String(),
            'laboratoire' => $this->laboratoire->nom,
            'responsable' => $this->responsable?->nom_complet,
            'projet' => ['id' => $this->projet->id, 'titre' => $this->projet->titre, 'equipe' => $equipe->nom],
            'lignes' => $this->lignes->map(fn (LigneRemise $l): array => [
                'id' => $l->id,
                'designation' => $l->designation,
                'identifiant' => $l->composant?->identifiant,
                'origine' => $l->ligne_achat_id !== null ? 'Achat' : 'Stock',
                'quantite_attendue' => $l->quantite_attendue,
                'quantite_remise' => $l->quantite_remise,
                'statut' => ['code' => $l->statut->value, 'libelle' => $l->statut->libelle()],
                'commentaire' => $l->commentaire,
                'alternatives' => $l->alternatives->map(fn (PropositionAlternative $a): array => [
                    'id' => $a->id, 'description' => $a->description, 'prix_estime' => $a->prix_estime, 'modele' => $a->modele?->designation,
                    'statut' => ['code' => $a->statut->value, 'libelle' => $a->statut->libelle()],
                    'repondre' => $membre && $a->statut === StatutAlternative::Proposee,
                ])->values(),
                'verifier' => $responsable && $enCours && $l->statut === StatutLigneRemise::AVerifier,
                'proposer' => $responsable && $enCours && $l->statut === StatutLigneRemise::Manquante && ! $l->alternatives->contains('statut', StatutAlternative::Proposee),
                'achat_personnel' => $membre && $l->statut === StatutLigneRemise::Manquante,
            ])->values(),
            'membres' => $equipe->membres->map(fn (MembreEquipe $m): array => [
                'id' => $m->etudiant_id, 'nom_complet' => $m->etudiant->nom_complet, 'a_signe' => $signataires->contains($m->etudiant_id),
            ])->values(),
            'accuses' => $this->accuses->map(fn (AccuseReception $a): array => [
                'etudiant' => $a->etudiant->nom_complet, 'piece' => $a->type_piece->libelle(), 'date' => $a->updated_at->toIso8601String(),
            ])->values(),
            'permissions' => [
                'accuser' => $membre && $enCours,
                'confirmer' => $enCours && $moi !== null && $equipe->aPourChef($moi),
                'deja_signe' => $moi !== null && $signataires->contains($moi->id),
            ],
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['laboratoire', 'responsable', 'projet.equipe.membres.etudiant', 'lignes.composant', 'lignes.alternatives.modele', 'accuses.etudiant'];
    }
}

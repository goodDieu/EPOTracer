<?php

namespace App\Http\Resources;

use App\Enums\StatutCompteRendu;
use App\Enums\StatutRencontre;
use App\Models\ParticipantRencontre;
use App\Models\Rencontre;
use App\Models\Utilisateur;
use App\Models\VersionCompteRendu;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Rencontre */
class RencontreResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Utilisateur|null $moi */
        $moi = $request->user();
        $estEncadrant = $moi?->id === $this->enseignant_id;
        $estMembre = $moi !== null && $this->participants->contains('etudiant_id', $moi->id);
        $cr = $this->compteRendu;
        $ouverte = in_array($this->statut, [StatutRencontre::Planifiee, StatutRencontre::Reportee], true);

        return [
            'id' => $this->id,
            'objet' => $this->objet,
            'forme' => ['code' => $this->forme->value, 'libelle' => $this->forme->libelle()],
            'lieu' => $this->lieu,
            'statut' => ['code' => $this->statut->value, 'libelle' => $this->statut->libelle()],
            'date_prevue' => $this->date_prevue->toIso8601String(),
            'date_initiale' => $this->date_initiale->toIso8601String(),
            'date_effective' => $this->date_effective?->toIso8601String(),
            'motif_report' => $this->motif_report,
            'motif_annulation' => $this->motif_annulation,
            'projet' => ['id' => $this->projet->id, 'titre' => $this->projet->titre, 'equipe' => $this->projet->equipe->nom],
            'enseignant' => ['id' => $this->enseignant_id, 'nom_complet' => $this->enseignant->nom_complet],
            'demandee_par' => $this->demandeePar?->nom_complet,
            'participants' => $this->participants->map(fn (ParticipantRencontre $p): array => [
                'id' => $p->etudiant_id, 'nom_complet' => $p->etudiant->nom_complet, 'present' => $p->present,
            ])->values(),
            'compte_rendu' => $cr ? [
                'statut' => ['code' => $cr->statut->value, 'libelle' => $cr->statut->libelle()],
                'revision' => $cr->revision,
                'grandes_lignes' => $cr->grandes_lignes,
                'recommandations' => $cr->recommandations,
                'suggestions' => $cr->suggestions,
                'remarques' => $cr->remarques,
                'constat' => $cr->constat,
                'etat_satisfaction' => $cr->etat_satisfaction ? ['code' => $cr->etat_satisfaction->value, 'libelle' => $cr->etat_satisfaction->libelle()] : null,
                'commentaire_enseignant' => $cr->commentaire_enseignant,
                'redacteur' => $cr->redacteur?->nom_complet,
                'modifie_le' => $cr->updated_at->toIso8601String(),
                'versions' => $cr->versions->map(fn (VersionCompteRendu $v): array => [
                    'version' => $v->version,
                    'soumis_le' => $v->soumis_le->toIso8601String(),
                    'redacteur' => $v->redacteur?->nom_complet,
                    'decision' => $v->decision ? StatutCompteRendu::from($v->decision)->libelle() : null,
                    'commentaire_enseignant' => $v->commentaire_enseignant,
                    'examinateur' => $v->examinateur?->nom_complet,
                    'grandes_lignes' => $v->contenu['grandes_lignes'] ?? '',
                ])->values(),
            ] : null,
            'permissions' => [
                'reporter' => $ouverte && ($estEncadrant || $estMembre),
                'annuler' => $ouverte && ($estEncadrant || $estMembre),
                'terminer' => $ouverte && $estEncadrant,
                'rediger' => $estMembre && $this->statut === StatutRencontre::Terminee
                    && ($cr === null || in_array($cr->statut, [StatutCompteRendu::Brouillon, StatutCompteRendu::ModificationDemandee], true)),
                'examiner' => $estEncadrant && $cr?->statut === StatutCompteRendu::Soumis,
            ],
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['projet.equipe', 'enseignant', 'demandeePar', 'participants.etudiant', 'compteRendu.redacteur', 'compteRendu.versions.redacteur', 'compteRendu.versions.examinateur'];
    }
}

<?php

namespace App\Http\Resources;

use App\Enums\NiveauEtude;
use App\Enums\RoleEncadrement;
use App\Enums\StatutSujet;
use App\Models\AvisPertinence;
use App\Models\Encadrement;
use App\Models\Sujet;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * Sujet avec sa fiche complète, son origine lisible, ses encadrants et les actions permises.
 *
 * @mixin Sujet
 */
class SujetResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Utilisateur|null $moi */
        $moi = $request->user();
        $projet = $this->relationLoaded('projets') ? $this->projets->sortByDesc('created_at')->first() : null;

        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'origine' => ['code' => $this->origine->value, 'libelle' => $this->libelleOrigine()],
            'statut' => ['code' => $this->statut->value, 'libelle' => $this->statut->libelle()],
            'type_projet' => ['code' => $this->type_projet->value, 'libelle' => $this->type_projet->libelle()],
            'nature' => ['code' => $this->nature->value, 'libelle' => $this->nature->libelle()],
            'departement' => [
                'id' => $this->departement->id,
                'nom' => $this->departement->nom,
                'institut' => $this->departement->institut ? $this->departement->institut->nom.' ('.$this->departement->institut->code.')' : null,
            ],
            'version' => $this->version,
            'motif_refus' => $this->motif_refus,
            'fiche' => [
                'auteurs' => $this->auteurs(),
                'description' => $this->description,
                'objectif_general' => $this->objectif_general,
                'objectifs_specifiques' => $this->objectifs_specifiques,
                'taches' => $this->taches,
                'mots_cles' => $this->mots_cles,
                'niveau_etude' => $this->niveau_etude ? ['code' => $this->niveau_etude->value, 'libelle' => $this->niveau_etude->libelle()] : null,
                'filiere' => $this->filiere ? ['id' => $this->filiere->id, 'nom' => $this->filiere->nom] : null,
                'competences' => $this->competences,
                'bibliographies' => $this->bibliographies,
            ],
            'encadrants' => $this->encadrements->sortBy(fn (Encadrement $e): int => $e->role === RoleEncadrement::Encadrant ? 0 : 1)->map(fn (Encadrement $e): array => [
                'id' => $e->enseignant_id,
                'nom_complet' => $e->enseignant->nom_complet,
                'role' => ['code' => $e->role->value, 'libelle' => $e->role->libelle()],
            ])->values(),
            'equipe' => $projet ? ['id' => $projet->equipe_id, 'nom' => $projet->equipe->nom] : ($this->equipe ? ['id' => $this->equipe->id, 'nom' => $this->equipe->nom] : null),
            'projet_source' => $this->projetSource ? ['id' => $this->projetSource->id, 'titre' => $this->projetSource->titre] : null,
            'avis' => $this->whenLoaded('avis', fn () => $this->avis->map(fn (AvisPertinence $a): array => [
                'enseignant' => $a->enseignant->nom_complet,
                'sens' => ['code' => $a->sens->value, 'libelle' => $a->sens->libelle()],
                'commentaire' => $a->commentaire,
                'date' => $a->updated_at->toIso8601String(),
            ])->values()),
            'specification' => $this->specification_nom !== null ? ['nom' => $this->specification_nom] : null,
            'soumis_le' => $this->soumis_le?->toIso8601String(),
            'modifie_le' => $this->updated_at->toIso8601String(),
            'permissions' => $moi ? [
                'modifier' => Gate::forUser($moi)->allows('update', $this->resource) && $this->statut->modifiable(),
                'soumettre' => Gate::forUser($moi)->allows('update', $this->resource) && in_array($this->statut, [StatutSujet::Brouillon, StatutSujet::Refuse], true),
                'evaluer' => Gate::forUser($moi)->allows('evaluer', $this->resource),
                'encadrer' => Gate::forUser($moi)->allows('encadrer', $this->resource),
                'choisir' => Gate::forUser($moi)->allows('choisir', $this->resource) && $this->statut === StatutSujet::Disponible,
                'specification' => $this->entreprise_id !== null && $moi->representant?->entreprise_id === $this->entreprise_id,
            ] : null,
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['departement.institut', 'proposant', 'equipe', 'entreprise', 'filiere', 'projetSource', 'encadrements.enseignant', 'projets.equipe'];
    }

    /** @return list<array{value: string, label: string}> */
    public static function niveaux(): array
    {
        return array_map(fn (NiveauEtude $n): array => ['value' => $n->value, 'label' => $n->libelle()], NiveauEtude::cases());
    }
}

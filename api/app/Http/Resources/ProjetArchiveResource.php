<?php

namespace App\Http\Resources;

use App\Models\ProjetArchive;
use App\Models\RessourceProjet;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/** @mixin ProjetArchive */
class ProjetArchiveResource extends JsonResource
{
    /** @return list<string> */
    public static function relations(): array
    {
        return ['departement', 'filiere', 'ressources.ajoutePar', 'encadrantsComptes'];
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Utilisateur $moi */
        $moi = $request->user();
        $manquantes = $this->rubriquesManquantes();

        return [
            'id' => $this->id,
            'nature' => 'ARCHIVE',
            'titre' => $this->titre,
            'annee' => $this->annee,
            'reference' => $this->reference,
            'departement' => ['id' => $this->departement->id, 'nom' => $this->departement->nom],
            'filiere' => $this->filiere ? ['id' => $this->filiere->id, 'nom' => $this->filiere->nom] : null,
            'classe' => $this->classe,
            'type_projet' => $this->type_projet ? ['code' => $this->type_projet->value, 'libelle' => $this->type_projet->libelle()] : null,
            'resume' => $this->resume,
            'objectifs' => $this->objectifs,
            'resultats' => $this->resultats,
            'etat_prototype' => $this->etat_prototype ? ['code' => $this->etat_prototype->value, 'libelle' => $this->etat_prototype->libelle()] : null,
            'difficultes' => $this->difficultes,
            'pistes_amelioration' => $this->pistes_amelioration,
            'mots_cles' => $this->mots_cles,
            'etudiants' => $this->etudiants,
            'encadrants' => $this->encadrants,
            'encadrants_comptes' => $this->encadrantsComptes->map(fn (Utilisateur $u): array => ['id' => $u->id, 'nom_complet' => $u->nom_complet])->values(),
            'entreprise' => $this->entreprise,
            'materiel' => $this->materiel,
            'publie' => $this->publie,
            'publie_le' => $this->publie_le?->toIso8601String(),
            'supprime' => $this->deleted_at !== null,
            'completude' => ['rubriques_manquantes' => $manquantes, 'pourcentage' => (int) round((6 - count($manquantes)) * 100 / 6)],
            'ressources' => $this->ressources->sortBy('created_at')->map(fn (RessourceProjet $r): array => RessourceProjetResource::donnees($r, $moi))->values(),
            'permissions' => [
                'modifier' => Gate::forUser($moi)->allows('update', $this->resource),
                'completer' => Gate::forUser($moi)->allows('completer', $this->resource),
            ],
            'mis_a_jour_le' => $this->updated_at->toIso8601String(),
        ];
    }
}

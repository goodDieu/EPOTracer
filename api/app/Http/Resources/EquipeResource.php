<?php

namespace App\Http\Resources;

use App\Enums\RoleEquipe;
use App\Models\Encadrement;
use App\Models\Equipe;
use App\Models\MembreEquipe;
use App\Models\RegleDepartement;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Équipe affichée en carte : noms complets, rôles, invitations, places restantes.
 *
 * @mixin Equipe
 */
class EquipeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Utilisateur|null $moi */
        $moi = $request->user();
        $membres = $this->membres->sortBy(fn (MembreEquipe $m): string => ($m->role === RoleEquipe::Chef ? '0' : '1').$m->etudiant->nom_complet)->values();
        $chef = $membres->first(fn (MembreEquipe $m): bool => $m->role === RoleEquipe::Chef);
        $estChef = $moi !== null && $chef?->etudiant_id === $moi->id;
        $tailleMax = RegleDepartement::tailleMax($this->departement_id, $this->type_projet);

        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'type_projet' => ['code' => $this->type_projet->value, 'libelle' => $this->type_projet->libelle()],
            'statut' => ['code' => $this->statut->value, 'libelle' => $this->statut->libelle()],
            'annee' => $this->annee->libelle,
            'departement' => ['id' => $this->departement->id, 'nom' => $this->departement->nom],
            'classe' => $this->classe ? ['id' => $this->classe->id, 'nom' => $this->classe->nom, 'filiere' => $this->classe->filiere->nom] : null,
            'chef' => $chef ? ['id' => $chef->etudiant_id, 'nom_complet' => $chef->etudiant->nom_complet] : null,
            'membres' => $membres->map(fn (MembreEquipe $m): array => [
                'id' => $m->id,
                'utilisateur_id' => $m->etudiant_id,
                'nom_complet' => $m->etudiant->nom_complet,
                'prenom' => $m->etudiant->prenom,
                'nom' => $m->etudiant->nom,
                'role' => ['code' => $m->role?->value, 'libelle' => $m->role?->libelle()],
                'depuis' => ($m->repondu_le ?? $m->created_at)->toIso8601String(),
                'moi' => $moi !== null && $m->etudiant_id === $moi->id,
            ]),
            // Les invitations en attente ne sont visibles que du chef d'équipe et des encadrants de l'administration.
            'invitations' => $estChef || $moi?->estAdministrateur() || $moi?->departementDirigeId() === $this->departement_id
                ? $this->invitations->map(fn (MembreEquipe $m): array => [
                    'id' => $m->id,
                    'nom_complet' => $m->etudiant->nom_complet,
                    'envoyee_le' => $m->created_at->toIso8601String(),
                ])->values()
                : [],
            'encadrants' => $this->projet?->sujet->encadrements->map(fn (Encadrement $e): array => [
                'id' => $e->enseignant_id,
                'nom_complet' => $e->enseignant->nom_complet,
                'role' => $e->role->libelle(),
            ])->values() ?? [],
            'sujet' => $this->projet ? ['id' => $this->projet->sujet_id, 'titre' => $this->projet->titre] : null,
            'projet' => $this->projet ? ['id' => $this->projet->id, 'statut' => $this->projet->statut->libelle()] : null,
            'taille_max' => $tailleMax,
            'places_restantes' => max(0, $tailleMax - $this->membres->count() - $this->invitations->count()),
            'cree_le' => $this->created_at->toIso8601String(),
            'je_suis_chef' => $estChef,
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['annee', 'departement', 'classe.filiere', 'membres.etudiant', 'invitations.etudiant', 'projet.sujet.encadrements.enseignant'];
    }
}

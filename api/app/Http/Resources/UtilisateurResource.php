<?php

namespace App\Http\Resources;

use App\Enums\TypeProfil;
use App\Http\Controllers\Api\V1\PreferencesController;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Utilisateur
 */
class UtilisateurResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'prenom' => $this->prenom,
            'nom_complet' => $this->nom_complet,
            'email' => $this->email,
            'telephone' => $this->telephone,
            'type_profil' => [
                'code' => $this->type_profil->value,
                'libelle' => $this->type_profil->libelle(),
            ],
            'statut' => [
                'code' => $this->statut->value,
                'libelle' => $this->statut->libelle(),
            ],
            'email_verifie' => $this->hasVerifiedEmail(),
            'doit_changer_mot_de_passe' => $this->doitChangerMotDePasse(),
            'derniere_connexion' => $this->derniere_connexion?->toIso8601String(),
            'preferences' => [...PreferencesController::DEFAUTS, ...($this->preferences ?? [])],
            // Fonction de chef de département (menus et écrans supplémentaires).
            'chef_departement' => $this->chefferie ? [
                'departement_id' => $this->chefferie->departement_id,
                'departement' => $this->chefferie->departement->nom,
            ] : null,
            // Étudiant : rattachement Département → Filière → Classe (complet = classe fixée).
            'rattachement' => $this->rattachement(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function rattachement(): ?array
    {
        if ($this->resource->type_profil !== TypeProfil::Etudiant) {
            return null;
        }
        $this->resource->loadMissing(['etudiant.departement', 'etudiant.filiere', 'etudiant.classe']);
        $etudiant = $this->resource->etudiant;
        $element = fn ($m): ?array => $m === null ? null : ['id' => $m->id, 'nom' => $m->nom];

        return [
            'departement' => $element($etudiant?->departement),
            'filiere' => $element($etudiant?->filiere),
            'classe' => $element($etudiant?->classe),
            'complet' => $etudiant?->classe_id !== null,
        ];
    }
}

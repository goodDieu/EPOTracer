<?php

namespace App\Http\Resources\Admin;

use App\Enums\TypeProfil;
use App\Models\Laboratoire;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Compte tel que vu par l'administration (avec les données du profil).
 *
 * @mixin Utilisateur
 */
class CompteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $departement = match ($this->type_profil) {
            TypeProfil::Etudiant => $this->etudiant?->departement,
            TypeProfil::Enseignant => $this->enseignant?->departement,
            default => null,
        };

        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'prenom' => $this->prenom,
            'nom_complet' => $this->nom_complet,
            'email' => $this->email,
            'telephone' => $this->telephone,
            'type_profil' => ['code' => $this->type_profil->value, 'libelle' => $this->type_profil->libelle()],
            'statut' => ['code' => $this->statut->value, 'libelle' => $this->statut->libelle()],
            'email_verifie' => $this->email_verified_at !== null,
            'invitation_en_cours' => $this->doit_changer_mot_de_passe,
            'invitation_expiree' => $this->motDePasseParDefautExpire(),
            'invitation_expire_le' => $this->doit_changer_mot_de_passe ? $this->mot_de_passe_expire_le?->toIso8601String() : null,
            'departement' => $departement ? ['id' => $departement->id, 'nom' => $departement->nom] : null,
            'est_chef_departement' => $this->type_profil === TypeProfil::Enseignant && $this->chefferie !== null,
            'enseignant' => $this->type_profil === TypeProfil::Enseignant ? [
                'grade' => $this->enseignant?->grade,
                'specialite' => $this->enseignant?->specialite,
            ] : null,
            'etudiant' => $this->type_profil === TypeProfil::Etudiant ? [
                'ine' => $this->etudiant?->ine,
                'filiere' => $this->etudiant?->filiere ? ['id' => $this->etudiant->filiere->id, 'nom' => $this->etudiant->filiere->nom] : null,
                'classe' => $this->etudiant?->classe ? ['id' => $this->etudiant->classe->id, 'nom' => $this->etudiant->classe->nom] : null,
            ] : null,
            'laboratoires' => $this->type_profil === TypeProfil::ResponsableLaboratoire
                ? $this->laboratoires->map(fn (Laboratoire $l): array => ['id' => $l->id, 'nom' => $l->nom])->values()
                : null,
            'entreprise' => $this->type_profil === TypeProfil::Entreprise && $this->representant ? [
                'raison_sociale' => $this->representant->entreprise->raison_sociale,
                'poste' => $this->representant->poste,
            ] : null,
            'derniere_connexion' => $this->derniere_connexion?->toIso8601String(),
            'cree_le' => $this->created_at->toIso8601String(),
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['etudiant.departement', 'etudiant.filiere', 'etudiant.classe', 'enseignant.departement', 'chefferie', 'laboratoires', 'representant.entreprise'];
    }
}

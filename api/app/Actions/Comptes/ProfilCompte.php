<?php

namespace App\Actions\Comptes;

use App\Enums\TypeProfil;
use App\Models\Administrateur;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\EtudiantAutorise;
use App\Models\Filiere;
use App\Models\Utilisateur;

/** Enregistre les données propres au profil d'un compte (département, INE, laboratoires…). */
final class ProfilCompte
{
    /**
     * @param  array<string, mixed>  $donnees
     */
    public static function enregistrer(Utilisateur $compte, array $donnees): void
    {
        switch ($compte->type_profil) {
            case TypeProfil::Enseignant:
                $enseignant = Enseignant::firstOrNew(['utilisateur_id' => $compte->id]);
                $enseignant->fill(array_intersect_key($donnees, array_flip(['departement_id', 'grade', 'specialite'])))->save();
                break;

            case TypeProfil::Etudiant:
                $etudiant = Etudiant::firstOrNew(['utilisateur_id' => $compte->id]);
                $champs = array_intersect_key($donnees, array_flip(['ine', 'departement_id', 'filiere_id', 'classe_id']));
                if (! $etudiant->exists && empty($champs['ine'])) {
                    break; // Pas de fiche étudiant sans INE.
                }
                // Département → Filière → Classe : la classe fixe sa filière, la filière son département.
                if (isset($champs['classe_id']) && is_string($champs['classe_id'])) {
                    $classe = Classe::query()->find($champs['classe_id']);
                    if ($classe instanceof Classe) {
                        $champs['departement_id'] = $classe->departement_id;
                        $champs['filiere_id'] = $classe->filiere_id;
                    }
                } elseif (isset($champs['filiere_id']) && is_string($champs['filiere_id'])) {
                    $filiere = Filiere::query()->find($champs['filiere_id']);
                    if ($filiere instanceof Filiere) {
                        $champs['departement_id'] = $filiere->departement_id;
                    }
                }
                $etudiant->fill($champs)->save();
                self::rattacherListeOfficielle($compte, $etudiant);
                break;

            case TypeProfil::ResponsableLaboratoire:
                if (array_key_exists('laboratoire_ids', $donnees) && is_array($donnees['laboratoire_ids'])) {
                    $compte->laboratoires()->sync($donnees['laboratoire_ids']);
                }
                break;

            case TypeProfil::Administrateur:
                $administrateur = Administrateur::firstOrNew(['utilisateur_id' => $compte->id]);
                $administrateur->fill(array_intersect_key($donnees, array_flip(['fonction'])))->save();
                break;

            default:
                break;
        }
    }

    /** Marque la ligne correspondante de la liste officielle comme inscrite. */
    private static function rattacherListeOfficielle(Utilisateur $compte, Etudiant $etudiant): void
    {
        EtudiantAutorise::where('ine', $etudiant->ine)
            ->where('email', $compte->email)
            ->whereNull('utilisateur_id')
            ->update(['utilisateur_id' => $compte->id, 'inscrit_le' => now()]);
    }
}

<?php

namespace App\Policies;

use App\Enums\OrigineSujet;
use App\Enums\StatutSujet;
use App\Enums\TypeProfil;
use App\Models\Sujet;
use App\Models\Utilisateur;

/**
 * Sujets : l'auteur gère sa fiche ; le département la voit une fois soumise ;
 * les étudiants voient le catalogue de leur département ; le chef évalue et décide.
 */
class SujetPolicy
{
    public function create(Utilisateur $utilisateur): bool
    {
        return in_array($utilisateur->type_profil, [TypeProfil::Enseignant, TypeProfil::Etudiant, TypeProfil::Entreprise], true);
    }

    public function view(Utilisateur $utilisateur, Sujet $sujet): bool
    {
        if ($this->estAuteur($utilisateur, $sujet) || $utilisateur->estAdministrateur()) {
            return true;
        }
        if ($sujet->statut === StatutSujet::Brouillon) {
            return false;
        }
        $departement = $utilisateur->departementId();

        return match ($utilisateur->type_profil) {
            TypeProfil::Enseignant => $departement === $sujet->departement_id,
            TypeProfil::Etudiant => $departement === $sujet->departement_id
                && (in_array($sujet->statut, [StatutSujet::Disponible, StatutSujet::Attribue], true) || $this->membreDeLEquipe($utilisateur, $sujet)),
            default => false,
        };
    }

    /** Modifier, soumettre, retirer : l'auteur (pour une idée, le chef de l'équipe). */
    public function update(Utilisateur $utilisateur, Sujet $sujet): bool
    {
        return $this->estAuteur($utilisateur, $sujet, true);
    }

    public function evaluer(Utilisateur $utilisateur, Sujet $sujet): bool
    {
        return $utilisateur->departementDirigeId() === $sujet->departement_id;
    }

    public function donnerAvis(Utilisateur $utilisateur, Sujet $sujet): bool
    {
        return $utilisateur->type_profil === TypeProfil::Enseignant && $utilisateur->departementId() === $sujet->departement_id;
    }

    public function encadrer(Utilisateur $utilisateur, Sujet $sujet): bool
    {
        return $this->donnerAvis($utilisateur, $sujet);
    }

    public function choisir(Utilisateur $utilisateur, Sujet $sujet): bool
    {
        return $utilisateur->type_profil === TypeProfil::Etudiant && $utilisateur->departementId() === $sujet->departement_id;
    }

    private function estAuteur(Utilisateur $utilisateur, Sujet $sujet, bool $gestion = false): bool
    {
        if ($sujet->origine === OrigineSujet::Etudiants && $sujet->equipe !== null) {
            return $gestion ? $sujet->equipe->aPourChef($utilisateur) : $sujet->equipe->aPourMembre($utilisateur);
        }
        if ($sujet->origine === OrigineSujet::Entreprise) {
            return $sujet->proposant_id === $utilisateur->id
                || ($sujet->entreprise_id !== null && $utilisateur->representant?->entreprise_id === $sujet->entreprise_id);
        }

        return $sujet->proposant_id === $utilisateur->id;
    }

    private function membreDeLEquipe(Utilisateur $utilisateur, Sujet $sujet): bool
    {
        return $sujet->equipe?->aPourMembre($utilisateur) ?? false;
    }
}

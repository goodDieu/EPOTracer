<?php

namespace App\Policies;

use App\Enums\TypeProfil;
use App\Models\Equipe;
use App\Models\Utilisateur;

/**
 * Équipes : les étudiants gèrent la leur (le chef agit au nom de l'équipe) ;
 * le chef du département et l'administration consultent.
 */
class EquipePolicy
{
    public function create(Utilisateur $utilisateur): bool
    {
        return $utilisateur->type_profil === TypeProfil::Etudiant;
    }

    public function view(Utilisateur $utilisateur, Equipe $equipe): bool
    {
        return $equipe->aPourMembre($utilisateur)
            || $utilisateur->estAdministrateur()
            || $utilisateur->departementDirigeId() === $equipe->departement_id;
    }

    public function viewDepartement(Utilisateur $utilisateur): bool
    {
        return $utilisateur->estAdministrateur() || $utilisateur->departementDirigeId() !== null;
    }

    /** Renommer, dissoudre, inviter, retirer, désigner le chef : réservé au chef d'équipe. */
    public function gerer(Utilisateur $utilisateur, Equipe $equipe): bool
    {
        return $equipe->aPourChef($utilisateur);
    }

    public function quitter(Utilisateur $utilisateur, Equipe $equipe): bool
    {
        return $equipe->aPourMembre($utilisateur);
    }
}

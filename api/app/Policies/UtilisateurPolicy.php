<?php

namespace App\Policies;

use App\Models\Utilisateur;

/** Gestion des comptes : administration uniquement, jamais sur son propre compte pour les actions risquées. */
class UtilisateurPolicy
{
    public function viewAny(Utilisateur $acteur): bool
    {
        return $acteur->estAdministrateur();
    }

    public function view(Utilisateur $acteur, Utilisateur $compte): bool
    {
        return $acteur->estAdministrateur() || $acteur->is($compte);
    }

    public function create(Utilisateur $acteur): bool
    {
        return $acteur->estAdministrateur();
    }

    public function update(Utilisateur $acteur, Utilisateur $compte): bool
    {
        return $acteur->estAdministrateur();
    }

    public function changerStatut(Utilisateur $acteur, Utilisateur $compte): bool
    {
        return $acteur->estAdministrateur() && ! $acteur->is($compte);
    }

    public function delete(Utilisateur $acteur, Utilisateur $compte): bool
    {
        return $acteur->estAdministrateur() && ! $acteur->is($compte);
    }
}

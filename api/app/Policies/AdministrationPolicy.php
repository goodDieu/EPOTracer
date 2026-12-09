<?php

namespace App\Policies;

use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Model;

/**
 * Données d'organisation (instituts, départements, filières, classes, années,
 * laboratoires, liste officielle) : gérées par l'administration uniquement.
 */
class AdministrationPolicy
{
    public function viewAny(Utilisateur $utilisateur): bool
    {
        return $utilisateur->estAdministrateur();
    }

    public function view(Utilisateur $utilisateur, Model $modele): bool
    {
        return $utilisateur->estAdministrateur();
    }

    public function create(Utilisateur $utilisateur): bool
    {
        return $utilisateur->estAdministrateur();
    }

    public function update(Utilisateur $utilisateur, Model $modele): bool
    {
        return $utilisateur->estAdministrateur();
    }

    public function delete(Utilisateur $utilisateur, Model $modele): bool
    {
        return $utilisateur->estAdministrateur();
    }
}

<?php

namespace App\Policies;

use App\Models\Classe;
use App\Models\Departement;
use App\Models\Filiere;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Model;

/**
 * Données d'organisation (instituts, départements, filières, classes, années,
 * laboratoires, liste officielle) : gérées par l'administration ; le chef de département gère
 * les règles, filières et classes de son département.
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
        return $utilisateur->estAdministrateur() || $this->duDepartementDirige($utilisateur, $modele);
    }

    public function delete(Utilisateur $utilisateur, Model $modele): bool
    {
        return $utilisateur->estAdministrateur() || ($this->duDepartementDirige($utilisateur, $modele) && ! $modele instanceof Departement);
    }

    /** Le chef de département gère les règles, filières et classes de son propre département (comme dans la v1). */
    private function duDepartementDirige(Utilisateur $utilisateur, Model $modele): bool
    {
        $departement = $utilisateur->departementDirigeId();

        return $departement !== null && match (true) {
            $modele instanceof Departement => $modele->id === $departement,
            $modele instanceof Filiere, $modele instanceof Classe => $modele->departement_id === $departement,
            default => false,
        };
    }
}

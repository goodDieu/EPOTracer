<?php

namespace App\Policies;

use App\Enums\StatutDemandeEntreprise;
use App\Models\DemandeCompteEntreprise;
use App\Models\Utilisateur;

/** Demandes de compte entreprise : le chef du département concerné, ou l'administration. */
class DemandeCompteEntreprisePolicy
{
    public function viewAny(Utilisateur $utilisateur): bool
    {
        return $utilisateur->estAdministrateur() || $utilisateur->departementDirigeId() !== null;
    }

    public function decider(Utilisateur $utilisateur, DemandeCompteEntreprise $demande): bool
    {
        if ($demande->statut !== StatutDemandeEntreprise::EnAttente) {
            return false;
        }

        return $utilisateur->estAdministrateur()
            || ($demande->departement_id !== null && $demande->departement_id === $utilisateur->departementDirigeId());
    }
}

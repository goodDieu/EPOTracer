<?php

namespace App\Policies;

use App\Enums\TypeProfil;
use App\Models\Projet;
use App\Models\Utilisateur;

/** Projets : l'équipe, ses encadrants, le chef du département, le laboratoire affecté, l'entreprise marraine, l'administration. */
class ProjetPolicy
{
    public function view(Utilisateur $utilisateur, Projet $projet): bool
    {
        return $this->membre($utilisateur, $projet)
            || $projet->estEncadrePar($utilisateur)
            || $utilisateur->departementDirigeId() === $projet->departement_id
            || $utilisateur->estAdministrateur()
            || ($utilisateur->type_profil === TypeProfil::ResponsableLaboratoire && $projet->laboratoire_id !== null
                && $utilisateur->laboratoires()->whereKey($projet->laboratoire_id)->exists())
            || $this->entrepriseDuProjet($utilisateur, $projet)
            || $this->baseDeConnaissances($utilisateur, $projet);
    }

    /** Compléter la base de connaissances (ressources, difficultés, pistes) d'un projet publié. */
    public function completerRessources(Utilisateur $utilisateur, Projet $projet): bool
    {
        return $projet->estPublie() && ($utilisateur->estAdministrateur()
            || $utilisateur->departementDirigeId() === $projet->departement_id
            || $projet->estEncadrePar($utilisateur));
    }

    /** Actions de l'équipe sur son projet (chef d'équipe). */
    public function piloter(Utilisateur $utilisateur, Projet $projet): bool
    {
        return $projet->equipe->aPourChef($utilisateur);
    }

    public function contribuer(Utilisateur $utilisateur, Projet $projet): bool
    {
        return $this->membre($utilisateur, $projet);
    }

    public function encadrer(Utilisateur $utilisateur, Projet $projet): bool
    {
        return $projet->estEncadrePar($utilisateur);
    }

    public function diriger(Utilisateur $utilisateur, Projet $projet): bool
    {
        return $utilisateur->departementDirigeId() === $projet->departement_id;
    }

    /** Entreprise marraine, ou entreprise qui a proposé le sujet attribué à l'équipe. */
    public function entrepriseDuProjet(Utilisateur $utilisateur, Projet $projet): bool
    {
        $entreprise = $utilisateur->type_profil === TypeProfil::Entreprise ? $utilisateur->representant?->entreprise_id : null;

        return $entreprise !== null && ($projet->entreprise_parrain_id === $entreprise || $projet->sujet->entreprise_id === $entreprise);
    }

    /** Un projet clôturé et publié se consulte par tout le département (base de connaissances, comme la v1). */
    /** Base de connaissances : tout projet publié se consulte dans toute l'école (pas par les entreprises). */
    public function baseDeConnaissances(Utilisateur $utilisateur, Projet $projet): bool
    {
        return $projet->estPublie() && $utilisateur->type_profil !== TypeProfil::Entreprise;
    }

    private function membre(Utilisateur $utilisateur, Projet $projet): bool
    {
        return $projet->equipe->aPourMembre($utilisateur);
    }
}

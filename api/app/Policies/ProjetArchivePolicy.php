<?php

namespace App\Policies;

use App\Enums\TypeProfil;
use App\Models\ProjetArchive;
use App\Models\Utilisateur;

/**
 * Projets antérieurs archivés : le chef de département gère ceux de son département, l'administration tous.
 * Toute l'école (tous départements) lit les fiches publiées ; les encadrants rattachés peuvent
 * compléter les ressources. Les brouillons restent aux gestionnaires ; les entreprises n'y ont pas accès.
 */
class ProjetArchivePolicy
{
    /** Gestion (liste de gestion, import) dans au moins un département. */
    public function gererUnDepartement(Utilisateur $utilisateur): bool
    {
        return $utilisateur->estAdministrateur() || $utilisateur->departementDirigeId() !== null;
    }

    public function gererDepartement(Utilisateur $utilisateur, string $departementId): bool
    {
        return $utilisateur->estAdministrateur() || $utilisateur->departementDirigeId() === $departementId;
    }

    public function update(Utilisateur $utilisateur, ProjetArchive $archive): bool
    {
        return $this->gererDepartement($utilisateur, $archive->departement_id);
    }

    public function delete(Utilisateur $utilisateur, ProjetArchive $archive): bool
    {
        return $this->update($utilisateur, $archive);
    }

    public function restore(Utilisateur $utilisateur, ProjetArchive $archive): bool
    {
        return $this->update($utilisateur, $archive);
    }

    /** Ajout de ressources : gestionnaires et encadrants rattachés (compte lié). */
    public function completer(Utilisateur $utilisateur, ProjetArchive $archive): bool
    {
        return $this->update($utilisateur, $archive)
            || ($archive->deleted_at === null && $archive->encadrantsComptes()->whereKey($utilisateur->id)->exists());
    }

    public function view(Utilisateur $utilisateur, ProjetArchive $archive): bool
    {
        if ($this->completer($utilisateur, $archive)) {
            return true;
        }

        return $archive->publie && $archive->deleted_at === null && $utilisateur->type_profil !== TypeProfil::Entreprise;
    }
}

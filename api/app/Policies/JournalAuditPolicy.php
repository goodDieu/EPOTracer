<?php

namespace App\Policies;

use App\Models\Utilisateur;

/** Journal d'audit : lecture et export par l'administration ; aucune modification possible. */
class JournalAuditPolicy
{
    public function viewAny(Utilisateur $utilisateur): bool
    {
        return $utilisateur->estAdministrateur();
    }

    public function update(): bool
    {
        return false;
    }

    public function delete(): bool
    {
        return false;
    }
}

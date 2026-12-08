<?php

namespace App\Actions\Auth;

use App\Models\Utilisateur;

class RenvoyerEmailConfirmation
{
    /**
     * N'indique jamais si l'adresse existe (pas d'énumération des comptes).
     */
    public function __invoke(string $email): void
    {
        $utilisateur = Utilisateur::where('email', mb_strtolower(trim($email)))->first();

        if ($utilisateur !== null && ! $utilisateur->hasVerifiedEmail()) {
            $utilisateur->sendEmailVerificationNotification();
        }
    }
}

<?php

namespace App\Actions\Auth;

use App\Enums\ActionAudit;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Support\Facades\Password;

class EnvoyerLienReinitialisation
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * N'indique jamais si l'adresse existe (pas d'énumération des comptes).
     */
    public function __invoke(string $email): void
    {
        $email = mb_strtolower(trim($email));
        $statut = Password::broker()->sendResetLink(['email' => $email]);

        if ($statut === Password::RESET_LINK_SENT) {
            $utilisateur = Utilisateur::where('email', $email)->first();
            $this->journal->enregistrer(ActionAudit::DemandeReinitialisation, null, $utilisateur);
        }
    }
}

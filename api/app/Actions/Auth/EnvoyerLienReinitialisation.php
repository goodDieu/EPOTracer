<?php

namespace App\Actions\Auth;

use App\Enums\ActionAudit;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use App\Support\Courriels\Courriel;
use Illuminate\Support\Facades\Log;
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

            return;
        }

        // L'écran répond toujours la même chose ; le journal du serveur dit pourquoi rien n'est parti (adresse masquée).
        $raison = match ($statut) {
            Password::INVALID_USER => 'aucun compte avec cette adresse',
            Password::RESET_THROTTLED => 'demande déjà faite il y a moins d\'une minute',
            default => (string) $statut,
        };
        Log::info('Mot de passe oublié : aucun e-mail envoyé ('.$raison.') pour '.Courriel::masquer($email).'.');
    }
}

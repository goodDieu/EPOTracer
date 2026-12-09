<?php

namespace App\Actions\Auth;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\SessionsController;
use App\Models\Utilisateur;
use App\Notifications\MotDePasseModifie;
use App\Services\JournalAuditService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class ReinitialiserMotDePasse
{
    public function __construct(private readonly JournalAuditService $journal) {}

    public function __invoke(string $email, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $motDePasse): void
    {
        $statut = Password::broker()->reset(
            ['email' => mb_strtolower(trim($email)), 'token' => $token, 'password' => $motDePasse],
            function (Utilisateur $utilisateur, string $nouveau): void {
                $utilisateur->forceFill([
                    'password' => $nouveau,
                    'remember_token' => Str::random(60),
                    'doit_changer_mot_de_passe' => false,
                    'mot_de_passe_expire_le' => null,
                    'tentatives_connexion_echouees' => 0,
                    'verrouille_jusqu_au' => null,
                ])->save();

                event(new PasswordReset($utilisateur));
                $this->journal->enregistrer(ActionAudit::ReinitialisationMotDePasse, $utilisateur, $utilisateur);
                $utilisateur->notify(new MotDePasseModifie(now()->toIso8601String(), request()->ip(), SessionsController::appareil((string) request()->userAgent())));
            },
        );

        if ($statut !== Password::PASSWORD_RESET) {
            throw new ApiException(
                'Ce lien de réinitialisation est invalide ou a expiré. Faites une nouvelle demande.',
                CodeErreur::JetonInvalide,
                422,
            );
        }
    }
}

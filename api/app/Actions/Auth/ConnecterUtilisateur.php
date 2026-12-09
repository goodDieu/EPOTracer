<?php

namespace App\Actions\Auth;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Enums\StatutCompte;
use App\Exceptions\ApiException;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class ConnecterUtilisateur
{
    public function __construct(private readonly JournalAuditService $journal) {}

    public function __invoke(string $email, #[\SensitiveParameter] string $motDePasse): Utilisateur
    {
        $utilisateur = Utilisateur::where('email', mb_strtolower(trim($email)))->first();

        if ($utilisateur?->estVerrouille()) {
            throw $this->erreurVerrouillage($utilisateur);
        }

        if ($utilisateur === null || ! Hash::check($motDePasse, $utilisateur->password)) {
            // Compare quand même un hachage pour limiter les attaques temporelles.
            if ($utilisateur === null) {
                Hash::check($motDePasse, '$2y$12$'.str_repeat('a', 53));
            } else {
                $this->enregistrerEchec($utilisateur);
            }

            throw new ApiException('Adresse e-mail ou mot de passe incorrect.', CodeErreur::IdentifiantsInvalides, 422);
        }

        $this->verifierStatut($utilisateur);

        $utilisateur->forceFill([
            'tentatives_connexion_echouees' => 0,
            'verrouille_jusqu_au' => null,
            'derniere_connexion' => now(),
        ])->save();

        Auth::guard('web')->login($utilisateur);
        request()->session()->regenerate();

        $this->journal->enregistrer(ActionAudit::Connexion, $utilisateur, $utilisateur);

        return $utilisateur;
    }

    private function verifierStatut(Utilisateur $utilisateur): void
    {
        if ($utilisateur->statut === StatutCompte::Desactive) {
            throw new ApiException('Ce compte est désactivé. Contactez l\'administration.', CodeErreur::CompteDesactive, 403);
        }

        if ($utilisateur->statut === StatutCompte::EnAttenteConfirmation || ! $utilisateur->hasVerifiedEmail()) {
            throw new ApiException(
                'Votre adresse e-mail n\'est pas encore confirmée. Consultez le lien reçu par e-mail.',
                CodeErreur::CompteNonConfirme,
                403,
            );
        }

        if ($utilisateur->motDePasseParDefautExpire()) {
            throw new ApiException(
                'Votre mot de passe provisoire a expiré. Demandez à l\'administration de vous renvoyer une invitation.',
                CodeErreur::MotDePasseParDefautExpire,
                403,
            );
        }

        if ($utilisateur->statut === StatutCompte::EnAttenteActivation) {
            throw new ApiException(
                'Votre compte attend son activation par l\'administration.',
                CodeErreur::CompteEnAttenteActivation,
                403,
            );
        }
    }

    private function enregistrerEchec(Utilisateur $utilisateur): void
    {
        $tentatives = $utilisateur->tentatives_connexion_echouees + 1;
        $maximum = (int) config('securite.verrouillage.tentatives_max');

        $utilisateur->forceFill(['tentatives_connexion_echouees' => $tentatives]);

        if ($tentatives >= $maximum) {
            $utilisateur->forceFill([
                'tentatives_connexion_echouees' => 0,
                'verrouille_jusqu_au' => now()->addMinutes((int) config('securite.verrouillage.duree_minutes')),
            ]);
        }

        $utilisateur->save();

        $this->journal->enregistrer(ActionAudit::ConnexionEchouee, null, $utilisateur, apres: ['tentative' => $tentatives]);

        if ($utilisateur->estVerrouille()) {
            $this->journal->enregistrer(ActionAudit::CompteVerrouille, null, $utilisateur, apres: [
                'verrouille_jusqu_au' => $utilisateur->verrouille_jusqu_au?->toIso8601String(),
            ]);

            throw $this->erreurVerrouillage($utilisateur);
        }
    }

    private function erreurVerrouillage(Utilisateur $utilisateur): ApiException
    {
        $secondes = max(1, (int) ceil(now()->diffInSeconds($utilisateur->verrouille_jusqu_au, true)));

        return new ApiException(
            'Trop de tentatives échouées : ce compte est temporairement verrouillé. Réessayez plus tard.',
            CodeErreur::CompteVerrouille,
            423,
            ['reessayer_dans' => $secondes],
        );
    }
}

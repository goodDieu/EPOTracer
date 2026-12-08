<?php

namespace App\Actions\Auth;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Enums\StatutCompte;
use App\Exceptions\ApiException;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Auth\Events\Verified;

class ConfirmerAdresseEmail
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * Confirme l'adresse ; le compte passe ensuite en attente d'activation.
     */
    public function __invoke(string $id, string $hash): Utilisateur
    {
        $utilisateur = Utilisateur::find($id);

        if ($utilisateur === null || ! hash_equals(sha1($utilisateur->getEmailForVerification()), $hash)) {
            throw new ApiException('Ce lien de confirmation est invalide.', CodeErreur::LienInvalide, 403);
        }

        if ($utilisateur->hasVerifiedEmail()) {
            return $utilisateur;
        }

        $avant = ['statut' => $utilisateur->statut->value];
        $utilisateur->markEmailAsVerified();

        if ($utilisateur->statut === StatutCompte::EnAttenteConfirmation) {
            $utilisateur->forceFill(['statut' => StatutCompte::EnAttenteActivation])->save();
        }

        event(new Verified($utilisateur));
        $this->journal->enregistrer(ActionAudit::ConfirmationEmail, $utilisateur, $utilisateur, avant: $avant, apres: [
            'statut' => $utilisateur->statut->value,
        ]);

        return $utilisateur;
    }
}

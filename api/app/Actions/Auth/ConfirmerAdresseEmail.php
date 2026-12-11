<?php

namespace App\Actions\Auth;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Enums\StatutCompte;
use App\Enums\StatutDemandeEntreprise;
use App\Enums\TypeProfil;
use App\Exceptions\ApiException;
use App\Models\DemandeCompteEntreprise;
use App\Models\EtudiantAutorise;
use App\Models\Utilisateur;
use App\Notifications\CompteActive;
use App\Notifications\DemandeCompteEntrepriseRecue;
use App\Notifications\InscriptionEnAttente;
use App\Notifications\InscriptionEnregistree;
use App\Services\JournalAuditService;
use App\Services\NotifieurAdministration;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;

class ConfirmerAdresseEmail
{
    public function __construct(
        private readonly JournalAuditService $journal,
        private readonly NotifieurAdministration $administration,
    ) {}

    /**
     * Confirme l'adresse. Un étudiant présent dans la liste officielle est activé
     * automatiquement ; sinon le compte attend l'activation par l'administration.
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

        $active = DB::transaction(function () use ($utilisateur): bool {
            $utilisateur->markEmailAsVerified();

            if ($utilisateur->statut !== StatutCompte::EnAttenteConfirmation) {
                return false;
            }

            if ($utilisateur->type_profil === TypeProfil::Etudiant && $this->rattacherListeOfficielle($utilisateur)) {
                $utilisateur->forceFill(['statut' => StatutCompte::Actif])->save();

                return true;
            }

            $utilisateur->forceFill(['statut' => StatutCompte::EnAttenteActivation])->save();

            return false;
        });

        event(new Verified($utilisateur));
        $this->journal->enregistrer(ActionAudit::ConfirmationEmail, $utilisateur, $utilisateur, avant: $avant, apres: [
            'statut' => $utilisateur->statut->value,
        ]);

        if ($active) {
            $this->journal->enregistrer(ActionAudit::ActivationAutomatique, null, $utilisateur, avant: $avant, apres: ['statut' => StatutCompte::Actif->value]);
            $utilisateur->notify(new CompteActive);
        } elseif ($utilisateur->statut === StatutCompte::EnAttenteActivation) {
            $utilisateur->notify(new InscriptionEnregistree);
            $this->signalerAttente($utilisateur);
        }

        return $utilisateur;
    }

    /** Rattache l'étudiant à sa ligne de la liste officielle (INE + e-mail), si elle existe. */
    private function rattacherListeOfficielle(Utilisateur $utilisateur): bool
    {
        $etudiant = $utilisateur->etudiant;

        if ($etudiant === null) {
            return false;
        }

        $ligne = EtudiantAutorise::where('ine', $etudiant->ine)
            ->where('email', $utilisateur->email)
            ->whereNull('utilisateur_id')
            ->lockForUpdate()
            ->first();

        if ($ligne === null) {
            return false;
        }

        $ligne->forceFill(['utilisateur_id' => $utilisateur->id, 'inscrit_le' => now()])->save();
        // La liste officielle fait foi. Si elle s'arrête au département (ou à la filière) et que le choix fait
        // par l'étudiant à l'inscription s'y inscrit, ce choix plus précis est conservé.
        $precise = $ligne->classe_id === null && $etudiant->departement_id === $ligne->departement_id
            && ($ligne->filiere_id === null || $etudiant->filiere_id === $ligne->filiere_id);
        if (! $precise) {
            $etudiant->forceFill([
                'departement_id' => $ligne->departement_id,
                'filiere_id' => $ligne->filiere_id,
                'classe_id' => $ligne->classe_id,
            ])->save();
        }

        return true;
    }

    private function signalerAttente(Utilisateur $utilisateur): void
    {
        if ($utilisateur->type_profil !== TypeProfil::Entreprise) {
            $this->administration->notifier(new InscriptionEnAttente($utilisateur));

            return;
        }

        $demande = DemandeCompteEntreprise::with(['entreprise', 'representant', 'departement.chefActuel.enseignant'])
            ->where('representant_id', $utilisateur->id)
            ->where('statut', StatutDemandeEntreprise::EnAttente)
            ->first();

        if ($demande === null) {
            return;
        }

        $chef = $demande->departement?->chefActuel?->enseignant;
        $notification = new DemandeCompteEntrepriseRecue($demande);

        if ($chef !== null) {
            $chef->notify($notification);
        } else {
            $this->administration->notifier($notification);
        }
    }
}

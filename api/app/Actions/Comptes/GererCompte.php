<?php

namespace App\Actions\Comptes;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Enums\StatutCompte;
use App\Exceptions\ApiException;
use App\Models\ChefDepartement;
use App\Models\Utilisateur;
use App\Notifications\CompteActive;
use App\Notifications\InvitationCompte;
use App\Services\JournalAuditService;
use Illuminate\Support\Facades\DB;

/** Modification, activation, désactivation, suppression et renvoi d'invitation d'un compte. */
class GererCompte
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function modifier(Utilisateur $compte, array $donnees, Utilisateur $admin): Utilisateur
    {
        return DB::transaction(function () use ($compte, $donnees, $admin): Utilisateur {
            $champs = array_intersect_key($donnees, array_flip(['nom', 'prenom', 'email', 'telephone']));
            $avant = $compte->only(array_keys($champs));
            $compte->forceFill($champs)->save();
            ProfilCompte::enregistrer($compte, $donnees);
            $this->journal->modification(ActionAudit::ModificationCompte, $admin, $compte, $avant);

            return $compte;
        });
    }

    public function changerStatut(Utilisateur $compte, StatutCompte $statut, Utilisateur $admin): Utilisateur
    {
        if (! in_array($statut, [StatutCompte::Actif, StatutCompte::Desactive], true)) {
            throw new ApiException('Seuls les statuts « Actif » et « Désactivé » peuvent être choisis.', CodeErreur::Validation, 422);
        }

        $avant = $compte->statut;
        if ($avant === $statut) {
            return $compte;
        }

        $compte->forceFill(['statut' => $statut]);
        // Activer un compte dont l'adresse n'a jamais été confirmée vaut confirmation par l'administration.
        if ($statut === StatutCompte::Actif && $compte->email_verified_at === null) {
            $compte->forceFill(['email_verified_at' => now()]);
        }
        $compte->save();

        $this->journal->enregistrer(
            $statut === StatutCompte::Actif ? ActionAudit::ActivationCompte : ActionAudit::DesactivationCompte,
            $admin, $compte, avant: ['statut' => $avant->value], apres: ['statut' => $statut->value],
        );

        if ($statut === StatutCompte::Actif && $avant === StatutCompte::EnAttenteActivation) {
            $compte->notify(new CompteActive);
        }

        return $compte;
    }

    /** Renvoie l'invitation : le mot de passe provisoire redevient valable 7 jours. */
    public function renvoyerInvitation(Utilisateur $compte, Utilisateur $admin): Utilisateur
    {
        if (! $compte->doit_changer_mot_de_passe) {
            throw new ApiException(
                'Ce compte a déjà choisi son mot de passe : aucune invitation à renvoyer.',
                CodeErreur::Conflit,
                409,
            );
        }

        $compte->forceFill(['mot_de_passe_expire_le' => now()->addDays(CreerCompte::JOURS_VALIDITE_PROVISOIRE)])->save();
        $compte->notify(new InvitationCompte);
        $this->journal->enregistrer(ActionAudit::RenvoiInvitation, $admin, $compte);

        return $compte;
    }

    public function supprimer(Utilisateur $compte, Utilisateur $admin): void
    {
        DB::transaction(function () use ($compte, $admin): void {
            $this->journal->enregistrer(ActionAudit::SuppressionCompte, $admin, $compte, avant: [
                'email' => $compte->email, 'statut' => $compte->statut->value,
            ]);
            // Un compte supprimé ne reste pas chef de département : la fonction prend fin aujourd'hui.
            ChefDepartement::where('enseignant_id', $compte->id)->whereNull('date_fin')->update(['date_fin' => now()->toDateString()]);
            $compte->delete();
            DB::table('sessions')->where('user_id', $compte->id)->delete();
        });
    }
}

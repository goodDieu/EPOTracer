<?php

namespace App\Actions\Comptes;

use App\Enums\RoleEquipe;
use App\Enums\StatutEquipe;
use App\Enums\StatutMembre;
use App\Enums\StatutReservation;
use App\Models\ChefDepartement;
use App\Models\Encadrement;
use App\Models\MembreEquipe;
use App\Models\Reservation;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Notifications\NouveauChefEquipe;

/**
 * Conséquences de la suppression d'un compte, quel que soit son profil. L'historique garde toujours le nom de la
 * personne (relations « withTrashed ») ; seules les fonctions EN COURS sont closes ou transmises :
 * - chef de département : fonction close (le département attend un nouveau chef) ;
 * - étudiant : invitations en attente annulées, retrait des équipes actives (une place se libère) ; s'il était chef
 *   d'équipe, le rôle passe au membre le plus ancien et celui-ci est prévenu ; réservations de stock annulées ;
 * - encadrant : l'encadrement reste dans l'historique, le chef de département est prévenu pour désigner un remplaçant ;
 * - responsable de laboratoire : retiré des responsables (les autres continuent) ;
 * - représentant d'entreprise, CSAF, administration : rien à transmettre (l'entreprise et ses autres représentants restent).
 */
class SuiteSuppressionCompte
{
    /** À appeler dans la transaction de suppression, AVANT de supprimer le compte. Renvoie les notifications à envoyer après. */
    public function __invoke(Utilisateur $compte, Utilisateur $admin): \Closure
    {
        $aPrevenir = [];

        ChefDepartement::where('enseignant_id', $compte->id)->whereNull('date_fin')->update(['date_fin' => now()->toDateString()]);

        MembreEquipe::where('etudiant_id', $compte->id)->where('statut', StatutMembre::EnAttente)->update(['statut' => StatutMembre::Annulee]);
        $adhesions = MembreEquipe::with('equipe')->where('etudiant_id', $compte->id)->where('statut', StatutMembre::Acceptee)
            ->whereHas('equipe', fn ($q) => $q->where('statut', StatutEquipe::Active))->get();
        foreach ($adhesions as $adhesion) {
            $etaitChef = $adhesion->role === RoleEquipe::Chef;
            $adhesion->forceFill(['statut' => StatutMembre::Retiree, 'role' => RoleEquipe::Membre])->save();
            if ($etaitChef) {
                $successeur = MembreEquipe::with('etudiant')->where('equipe_id', $adhesion->equipe_id)->where('statut', StatutMembre::Acceptee)
                    ->whereKeyNot($adhesion->id)->orderBy('created_at')->first();
                if ($successeur !== null) {
                    $successeur->forceFill(['role' => RoleEquipe::Chef])->save();
                    $equipe = $adhesion->equipe;
                    $aPrevenir[] = fn () => $successeur->etudiant->notify(new NouveauChefEquipe($equipe));
                }
            }
        }

        Reservation::where('etudiant_id', $compte->id)->where('statut', StatutReservation::Active)->update([
            'statut' => StatutReservation::Annulee, 'annulee_par_id' => $admin->id, 'motif_annulation' => 'Compte supprimé',
        ]);

        $encadrements = Encadrement::with('sujet.departement.chefActuel.enseignant')->where('enseignant_id', $compte->id)->get();
        foreach ($encadrements as $encadrement) {
            $sujet = $encadrement->sujet;
            $chef = $sujet->departement->chefActuel?->enseignant;
            if ($chef !== null && $chef->id !== $compte->id && $chef->deleted_at === null) {
                $aPrevenir[] = fn () => $chef->notify(new Alerte(
                    'Encadrant à désigner',
                    'Le compte de '.$compte->nom_complet.' a été supprimé : désignez un nouvel encadrant pour « '.$sujet->titre.' ».',
                    '/sujets/'.$sujet->id,
                    'user-x',
                    'action',
                ));
            }
        }

        $compte->laboratoires()->detach();

        return function () use ($aPrevenir): void {
            foreach ($aPrevenir as $prevenir) {
                $prevenir();
            }
        };
    }
}

<?php

namespace App\Actions\Laboratoire;

use App\Actions\Concerns\Refus;
use App\Enums\ActionAudit;
use App\Enums\EtatComposant;
use App\Enums\ModeSuivi;
use App\Enums\ProprieteComposant;
use App\Enums\StatutProjet;
use App\Enums\StatutReservation;
use App\Enums\TypeMouvement;
use App\Models\Composant;
use App\Models\Laboratoire;
use App\Models\Lot;
use App\Models\Projet;
use App\Models\Reservation;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Services\Echeances;
use App\Services\EtatProjet;
use App\Services\JournalAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Exploration du stock par l'équipe : réservations (durée fixée par le département), annulation, expiration,
 * fin de l'exploration ou déclaration « aucun achat nécessaire ». Affectation du laboratoire par le chef de département.
 */
class GestionReservations
{
    use Refus;

    /** Étapes pendant lesquelles l'équipe peut réserver du stock. */
    public const ETAPES_EXPLORATION = [StatutProjet::Affecte, StatutProjet::ExplorationStock];

    public function __construct(
        private readonly JournalAuditService $journal,
        private readonly EtatProjet $etat,
        private readonly GestionStock $stock,
        private readonly Echeances $echeances,
    ) {}

    public function affecterLaboratoire(Projet $projet, Laboratoire $laboratoire, Utilisateur $chef): Projet
    {
        if ($projet->laboratoire_id !== null && $projet->laboratoire_id !== $laboratoire->id
            && ($projet->reservations()->where('statut', StatutReservation::Active)->exists() || $projet->bonsRemise()->exists())) {
            throw $this->conflit('Le projet a déjà du matériel réservé ou remis dans un autre laboratoire.');
        }
        $projet->forceFill(['laboratoire_id' => $laboratoire->id])->save();
        $this->journal->enregistrer(ActionAudit::AffectationLaboratoire, $chef, $projet, apres: ['laboratoire' => $laboratoire->nom]);
        $membres = Utilisateur::whereIn('id', $projet->equipe->membres->pluck('etudiant_id'))->get();
        Notification::send($membres, new Alerte('Laboratoire affecté', 'Votre projet est rattaché au '.$laboratoire->nom.'.', '/projets/'.$projet->id, 'flask-conical'));

        return $projet;
    }

    /** @param array{composant_id?: string|null, lot_id?: string|null, quantite: int} $donnees */
    public function reserver(Projet $projet, array $donnees, Utilisateur $etudiant): Reservation
    {
        $this->echeances->verifier($projet->departement_id, $projet->type_projet, $projet->annee_id, 'RESERVATION_STOCK');

        return DB::transaction(function () use ($projet, $donnees, $etudiant): Reservation {
            $projet = Projet::query()->lockForUpdate()->findOrFail($projet->id);
            if (! in_array($projet->statut, self::ETAPES_EXPLORATION, true)) {
                throw $this->conflit('Les réservations sont fermées pour ce projet (exploration du stock terminée).');
            }
            if ($projet->laboratoire_id === null) {
                throw $this->conflit('Le chef de département doit d\'abord rattacher le projet à un laboratoire.');
            }
            $quantite = $donnees['quantite'];
            $composantId = $donnees['composant_id'] ?? null;
            $lotId = $donnees['lot_id'] ?? null;
            if (($composantId === null) === ($lotId === null)) {
                throw $this->invalide('Choisissez un composant ou un lot.');
            }
            if ($composantId !== null) {
                $composant = Composant::with('modele', 'emplacement')->lockForUpdate()->findOrFail($composantId);
                if ($quantite !== 1) {
                    throw $this->invalide('Un composant suivi à l\'unité se réserve par exemplaire.');
                }
                if ($composant->etat !== EtatComposant::Disponible || $composant->propriete !== ProprieteComposant::Ecole) {
                    throw $this->conflit('Ce composant n\'est plus disponible.');
                }
                if ($composant->emplacement?->laboratoire_id !== $projet->laboratoire_id) {
                    throw $this->conflit('Ce composant n\'est pas rangé dans le laboratoire du projet.');
                }
                $composant->forceFill(['etat' => EtatComposant::Reserve])->save();
            } else {
                $lot = Lot::with('modele', 'emplacement')->lockForUpdate()->findOrFail($lotId);
                if ($lot->modele->mode_suivi !== ModeSuivi::ParLot) {
                    throw $this->invalide('Ce modèle n\'est pas suivi en quantité.');
                }
                if ($lot->emplacement->laboratoire_id !== $projet->laboratoire_id) {
                    throw $this->conflit('Ce lot n\'est pas rangé dans le laboratoire du projet.');
                }
                if ($lot->quantite_totale - $lot->quantite_reservee < $quantite) {
                    throw $this->conflit('Quantité disponible insuffisante ('.($lot->quantite_totale - $lot->quantite_reservee).').');
                }
                $lot->forceFill(['quantite_reservee' => $lot->quantite_reservee + $quantite])->save();
                $this->stock->mouvement($lot, TypeMouvement::Reservation, $quantite, 'Réservation pour « '.$projet->titre.' ».', $etudiant, $projet->id);
            }
            $duree = (int) ($projet->departement->duree_reservation_jours ?? 14);
            $reservation = Reservation::create([
                'projet_id' => $projet->id, 'etudiant_id' => $etudiant->id, 'composant_id' => $composantId, 'lot_id' => $lotId,
                'quantite' => $quantite, 'expire_le' => now()->addDays(max(1, $duree)), 'statut' => StatutReservation::Active,
            ]);
            if ($projet->statut === StatutProjet::Affecte) {
                $this->etat->changer($projet, StatutProjet::ExplorationStock, $etudiant, 'Première réservation dans le stock.');
            }
            $this->journal->enregistrer(ActionAudit::Reservation, $etudiant, $projet, apres: ['quantite' => $quantite]);

            return $reservation;
        });
    }

    public function annuler(Reservation $reservation, ?string $motif, Utilisateur $auteur, StatutReservation $statut = StatutReservation::Annulee): Reservation
    {
        return DB::transaction(function () use ($reservation, $motif, $auteur, $statut): Reservation {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($reservation->statut !== StatutReservation::Active) {
                throw $this->conflit('Cette réservation n\'est plus active.');
            }
            $this->liberer($reservation, $auteur);
            $reservation->forceFill(['statut' => $statut, 'motif_annulation' => $motif, 'annulee_par_id' => $auteur->id])->save();
            $this->journal->enregistrer(ActionAudit::AnnulationReservation, $auteur, $reservation->load('projet'), apres: ['motif' => $motif]);
            if ($auteur->id !== $reservation->etudiant_id) {
                $reservation->etudiant->notify(new Alerte('Réservation annulée', 'Une réservation de « '.$reservation->projet->titre.' » a été annulée'.($motif ? ' : '.$motif : '.'), '/projets/'.$reservation->projet_id, 'package-x'));
            }

            return $reservation;
        });
    }

    /** Rend au stock le matériel retenu par une réservation (sans changer son statut). */
    public function liberer(Reservation $reservation, ?Utilisateur $auteur): void
    {
        if ($reservation->composant_id !== null) {
            Composant::whereKey($reservation->composant_id)->where('etat', EtatComposant::Reserve)->update(['etat' => EtatComposant::Disponible]);

            return;
        }
        $lot = Lot::query()->lockForUpdate()->find($reservation->lot_id);
        if ($lot !== null) {
            $lot->forceFill(['quantite_reservee' => max(0, $lot->quantite_reservee - $reservation->quantite)])->save();
            $this->stock->mouvement($lot, TypeMouvement::Liberation, $reservation->quantite, 'Réservation libérée.', $auteur, $reservation->projet_id);
        }
    }

    /** Expire les réservations dépassées des projets encore en exploration (tâche planifiée). */
    public function expirer(): int
    {
        $nombre = 0;
        $echues = Reservation::with('projet')->where('statut', StatutReservation::Active)->where('expire_le', '<', now())
            ->whereHas('projet', fn ($q) => $q->whereIn('statut', self::ETAPES_EXPLORATION))->get();
        foreach ($echues as $reservation) {
            DB::transaction(function () use ($reservation, &$nombre): void {
                $verrou = Reservation::query()->lockForUpdate()->find($reservation->id);
                if ($verrou === null || $verrou->statut !== StatutReservation::Active) {
                    return;
                }
                $this->liberer($verrou, null);
                $verrou->forceFill(['statut' => StatutReservation::Expiree])->save();
                $verrou->etudiant->notify(new Alerte('Réservation expirée', 'Une réservation de « '.$reservation->projet->titre.' » a expiré : le matériel est remis en stock.', '/projets/'.$reservation->projet_id, 'clock-alert'));
                $nombre++;
            });
        }

        return $nombre;
    }

    /** Fin de l'exploration : les réservations actives sont conservées jusqu'à la remise ; l'équipe rédige sa liste d'achat. */
    public function terminerExploration(Projet $projet, Utilisateur $etudiant): Projet
    {
        return DB::transaction(function () use ($projet, $etudiant): Projet {
            $projet = Projet::query()->lockForUpdate()->findOrFail($projet->id);
            if (! in_array($projet->statut, self::ETAPES_EXPLORATION, true)) {
                throw $this->conflit('Le projet n\'est pas en phase d\'exploration du stock.');
            }
            $this->prolongerReservations($projet);
            $this->etat->changer($projet, StatutProjet::RedactionAchats, $etudiant, 'Exploration du stock terminée.');
            $this->journal->enregistrer(ActionAudit::FinExploration, $etudiant, $projet);

            return $projet;
        });
    }

    /** Le stock réservé suffit : pas de liste d'achat, le matériel est prêt pour la remise. */
    public function aucunAchat(Projet $projet, string $motif, Utilisateur $etudiant): Projet
    {
        return DB::transaction(function () use ($projet, $motif, $etudiant): Projet {
            $projet = Projet::query()->lockForUpdate()->findOrFail($projet->id);
            if (! in_array($projet->statut, [...self::ETAPES_EXPLORATION, StatutProjet::RedactionAchats], true)) {
                throw $this->conflit('Cette déclaration n\'est plus possible à cette étape.');
            }
            if ($projet->listesAchat()->whereNot('statut', 'BROUILLON')->exists()) {
                throw $this->conflit('Une liste d\'achat a déjà été soumise pour ce projet.');
            }
            $this->prolongerReservations($projet);
            $projet->forceFill(['aucun_achat_necessaire' => true])->save();
            $this->etat->changer($projet, StatutProjet::MaterielPret, $etudiant, 'Aucun achat nécessaire : '.$motif);
            $this->journal->enregistrer(ActionAudit::AucunAchat, $etudiant, $projet, apres: ['motif' => $motif]);
            $responsables = $projet->laboratoire->responsables ?? collect();
            Notification::send($responsables, new Alerte('Matériel à remettre', 'L\'équipe « '.$projet->equipe->nom.' » n\'a besoin d\'aucun achat : préparez le bon de remise.', '/remises', 'package-check', 'action'));

            return $projet;
        });
    }

    /** Une fois l'exploration close, les réservations ne doivent plus expirer avant la remise. */
    private function prolongerReservations(Projet $projet): void
    {
        Reservation::where('projet_id', $projet->id)->where('statut', StatutReservation::Active)->update(['expire_le' => now()->addYear()]);
    }
}

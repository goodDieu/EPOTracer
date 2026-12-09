<?php

namespace App\Actions\Laboratoire;

use App\Actions\Concerns\Refus;
use App\Enums\ActionAudit;
use App\Enums\DecisionRestitution;
use App\Enums\EtatComposant;
use App\Enums\EtatRestitution;
use App\Enums\ModeSuivi;
use App\Enums\OrigineComposant;
use App\Enums\ProprieteComposant;
use App\Enums\StatutAffectation;
use App\Enums\StatutAlternative;
use App\Enums\StatutBon;
use App\Enums\StatutLigneRemise;
use App\Enums\StatutPassation;
use App\Enums\StatutProjet;
use App\Enums\StatutReservation;
use App\Enums\TypeMouvement;
use App\Enums\TypePiece;
use App\Models\AccuseReception;
use App\Models\AchatPersonnel;
use App\Models\Affectation;
use App\Models\BonRemise;
use App\Models\Composant;
use App\Models\LigneRemise;
use App\Models\LigneRestitution;
use App\Models\Lot;
use App\Models\ModeleComposant;
use App\Models\Projet;
use App\Models\PropositionAlternative;
use App\Models\Reservation;
use App\Models\Restitution;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Services\EtatProjet;
use App\Services\JournalAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Remise du matériel (bon de remise, vérification ligne par ligne, alternatives, achats personnels,
 * accusés de réception de chaque membre, confirmation du chef d'équipe) puis restitution en fin de projet.
 */
class GestionRemises
{
    use Refus;

    public function __construct(
        private readonly JournalAuditService $journal,
        private readonly EtatProjet $etat,
        private readonly GestionStock $stock,
        private readonly GestionReservations $reservations,
    ) {}

    /** Prépare le bon à partir des réservations actives du projet (stock réservé et achats reçus). */
    public function preparer(Projet $projet, Utilisateur $responsable): BonRemise
    {
        return DB::transaction(function () use ($projet, $responsable): BonRemise {
            $projet = Projet::query()->lockForUpdate()->findOrFail($projet->id);
            if (! in_array($projet->statut, [StatutProjet::MaterielPret, StatutProjet::Realisation], true)) {
                throw $this->conflit('Le projet n\'est pas prêt pour la remise du matériel.');
            }
            if (! $responsable->gereLaboratoire($projet->laboratoire_id)) {
                throw $this->interdit('Ce projet ne relève pas de votre laboratoire.');
            }
            if (BonRemise::where('projet_id', $projet->id)->where('statut', StatutBon::EnCours)->exists()) {
                throw $this->conflit('Un bon de remise est déjà en préparation pour ce projet.');
            }
            $reservations = Reservation::with('composant.modele', 'lot.modele')->where('projet_id', $projet->id)
                ->where('statut', StatutReservation::Active)->whereDoesntHave('lignesRemiseOuvertes')->lockForUpdate()->get();
            if ($reservations->isEmpty()) {
                throw $this->conflit('Aucun matériel réservé ou reçu n\'attend d\'être remis à ce projet.');
            }
            $bon = BonRemise::create(['projet_id' => $projet->id, 'laboratoire_id' => (string) $projet->laboratoire_id, 'responsable_id' => $responsable->id, 'statut' => StatutBon::EnCours]);
            foreach ($reservations as $reservation) {
                LigneRemise::create([
                    'bon_id' => $bon->id, 'reservation_id' => $reservation->id, 'ligne_achat_id' => $reservation->ligne_achat_id,
                    'composant_id' => $reservation->composant_id, 'lot_id' => $reservation->lot_id,
                    'designation' => $reservation->composant?->modele->designation ?? $reservation->lot?->modele->designation ?? 'Matériel',
                    'quantite_attendue' => $reservation->quantite, 'statut' => StatutLigneRemise::AVerifier,
                ]);
            }
            $this->journal->enregistrer(ActionAudit::PreparationRemise, $responsable, $bon->load('projet'));
            $this->notifierEquipe($projet, 'Bon de remise prêt', 'Le laboratoire a préparé votre matériel : chaque membre accuse réception, puis le chef d\'équipe confirme.', '/materiel');

            return $bon;
        });
    }

    public function verifierLigne(LigneRemise $ligne, StatutLigneRemise $statut, int $quantite, ?string $commentaire, Utilisateur $responsable): LigneRemise
    {
        return DB::transaction(function () use ($ligne, $statut, $quantite, $commentaire, $responsable): LigneRemise {
            $ligne = LigneRemise::query()->lockForUpdate()->findOrFail($ligne->id);
            $bon = BonRemise::with('projet')->lockForUpdate()->findOrFail($ligne->bon_id);
            $this->verifierResponsable($bon, $responsable);
            if ($ligne->statut !== StatutLigneRemise::AVerifier) {
                throw $this->conflit('Cette ligne a déjà été vérifiée.');
            }
            $reservation = Reservation::query()->lockForUpdate()->find($ligne->reservation_id);
            if ($reservation === null || $reservation->statut !== StatutReservation::Active) {
                throw $this->conflit('La réservation associée n\'est plus active.');
            }
            if ($statut === StatutLigneRemise::Remise) {
                if ($quantite !== $ligne->quantite_attendue) {
                    throw $this->invalide('La quantité remise doit correspondre à la quantité attendue ('.$ligne->quantite_attendue.') ; sinon déclarez la ligne manquante.');
                }
                if ($ligne->composant_id !== null) {
                    $composant = Composant::query()->lockForUpdate()->findOrFail($ligne->composant_id);
                    if ($composant->etat !== EtatComposant::Reserve) {
                        throw $this->conflit('Le composant réservé a changé d\'état.');
                    }
                    $composant->forceFill(['etat' => EtatComposant::Remis])->save();
                    $affectation = Affectation::create(['composant_id' => $composant->id, 'projet_id' => $bon->projet_id, 'remis_le' => now(), 'statut' => StatutAffectation::EnCours]);
                    $ligne->affectation_id = $affectation->id;
                } else {
                    $lot = Lot::query()->lockForUpdate()->findOrFail($ligne->lot_id);
                    if ($lot->quantite_totale < $quantite || $lot->quantite_reservee < $quantite) {
                        throw $this->conflit('Le stock du lot ne couvre plus la quantité réservée.');
                    }
                    $lot->forceFill(['quantite_totale' => $lot->quantite_totale - $quantite, 'quantite_reservee' => $lot->quantite_reservee - $quantite])->save();
                    $this->stock->mouvement($lot, TypeMouvement::Sortie, -$quantite, 'Remise à « '.$bon->projet->titre.' ».', $responsable, $bon->projet_id);
                }
                $reservation->forceFill(['statut' => StatutReservation::Retiree])->save();
            } elseif ($statut === StatutLigneRemise::Manquante) {
                if ($quantite !== 0) {
                    throw $this->invalide('Une ligne manquante a une quantité remise nulle.');
                }
                $this->reservations->liberer($reservation, $responsable);
                $reservation->forceFill(['statut' => StatutReservation::Annulee, 'motif_annulation' => 'Manquant lors de la remise.', 'annulee_par_id' => $responsable->id])->save();
            } else {
                throw $this->invalide('Une ligne est remise ou manquante.');
            }
            $ligne->forceFill(['statut' => $statut, 'quantite_remise' => $quantite, 'commentaire' => $commentaire])->save();
            $this->journal->enregistrer(ActionAudit::VerificationRemise, $responsable, $bon, apres: ['article' => $ligne->designation, 'statut' => $statut->libelle()]);

            return $ligne;
        });
    }

    public function proposerAlternative(LigneRemise $ligne, ?string $modeleId, string $description, ?int $prix, Utilisateur $responsable): PropositionAlternative
    {
        $bon = BonRemise::with('projet')->findOrFail($ligne->bon_id);
        $this->verifierResponsable($bon, $responsable);
        if ($ligne->statut !== StatutLigneRemise::Manquante) {
            throw $this->conflit('Une alternative ne se propose que pour une ligne manquante.');
        }
        if ($ligne->alternatives()->where('statut', StatutAlternative::Proposee)->exists()) {
            throw $this->conflit('Une alternative attend déjà la réponse de l\'équipe.');
        }
        $proposition = PropositionAlternative::create(['ligne_remise_id' => $ligne->id, 'modele_id' => $modeleId, 'responsable_id' => $responsable->id,
            'description' => $description, 'prix_estime' => $prix, 'statut' => StatutAlternative::Proposee]);
        $this->journal->enregistrer(ActionAudit::PropositionAlternative, $responsable, $bon, apres: ['article' => $ligne->designation, 'alternative' => $description]);
        $this->notifierEquipe($bon->projet, 'Alternative proposée', 'Pour « '.$ligne->designation.' » : '.$description, '/materiel');

        return $proposition;
    }

    /** Acceptation : un composant disponible du modèle proposé est réservé et ajouté au bon. */
    public function repondreAlternative(PropositionAlternative $proposition, bool $accepte, Utilisateur $etudiant): PropositionAlternative
    {
        return DB::transaction(function () use ($proposition, $accepte, $etudiant): PropositionAlternative {
            $proposition = PropositionAlternative::with('ligneRemise.bon.projet.equipe')->lockForUpdate()->findOrFail($proposition->id);
            $ligne = $proposition->ligneRemise;
            $bon = $ligne->bon;
            if (! $bon->projet->equipe->aPourMembre($etudiant)) {
                throw $this->interdit('Seule l\'équipe concernée peut répondre.');
            }
            if ($proposition->statut !== StatutAlternative::Proposee) {
                throw $this->conflit('Cette proposition a déjà reçu une réponse.');
            }
            if ($accepte && $proposition->modele_id !== null) {
                if ($bon->statut !== StatutBon::EnCours) {
                    throw $this->conflit('Le bon est déjà confirmé : demandez un nouveau bon au laboratoire.');
                }
                $modele = ModeleComposant::findOrFail($proposition->modele_id);
                if ($modele->mode_suivi === ModeSuivi::Unitaire) {
                    $composant = Composant::where('modele_id', $modele->id)->where('etat', EtatComposant::Disponible)->where('propriete', ProprieteComposant::Ecole)
                        ->whereHas('emplacement', fn ($q) => $q->where('laboratoire_id', $bon->laboratoire_id))->lockForUpdate()->first()
                        ?? throw $this->conflit('Aucun exemplaire de remplacement n\'est disponible au laboratoire.');
                    $composant->forceFill(['etat' => EtatComposant::Reserve])->save();
                    $reservation = Reservation::create(['projet_id' => $bon->projet_id, 'etudiant_id' => $etudiant->id, 'composant_id' => $composant->id, 'quantite' => 1,
                        'expire_le' => now()->addYear(), 'statut' => StatutReservation::Active]);
                } else {
                    $lot = Lot::where('modele_id', $modele->id)->whereHas('emplacement', fn ($q) => $q->where('laboratoire_id', $bon->laboratoire_id))
                        ->whereRaw('quantite_totale - quantite_reservee >= ?', [$ligne->quantite_attendue])->lockForUpdate()->first()
                        ?? throw $this->conflit('La quantité de remplacement n\'est pas disponible au laboratoire.');
                    $lot->forceFill(['quantite_reservee' => $lot->quantite_reservee + $ligne->quantite_attendue])->save();
                    $this->stock->mouvement($lot, TypeMouvement::Reservation, $ligne->quantite_attendue, 'Alternative acceptée.', $etudiant, $bon->projet_id);
                    $reservation = Reservation::create(['projet_id' => $bon->projet_id, 'etudiant_id' => $etudiant->id, 'lot_id' => $lot->id, 'quantite' => $ligne->quantite_attendue,
                        'expire_le' => now()->addYear(), 'statut' => StatutReservation::Active]);
                }
                LigneRemise::create(['bon_id' => $bon->id, 'reservation_id' => $reservation->id, 'composant_id' => $reservation->composant_id, 'lot_id' => $reservation->lot_id,
                    'designation' => $modele->designation.' (alternative)', 'quantite_attendue' => $reservation->quantite, 'statut' => StatutLigneRemise::AVerifier]);
                $ligne->forceFill(['statut' => StatutLigneRemise::Remplacee])->save();
            }
            $proposition->forceFill(['statut' => $accepte ? StatutAlternative::Acceptee : StatutAlternative::Refusee, 'repondant_id' => $etudiant->id, 'repondue_le' => now()])->save();
            $this->journal->enregistrer(ActionAudit::ReponseAlternative, $etudiant, $bon, apres: ['reponse' => $accepte ? 'Acceptée' : 'Refusée']);

            return $proposition;
        });
    }

    /** L'étudiant achète lui-même l'article manquant : il reste sa propriété et est suivi avec le projet. */
    public function achatPersonnel(LigneRemise $ligne, string $designation, int $prix, Utilisateur $etudiant): AchatPersonnel
    {
        return DB::transaction(function () use ($ligne, $designation, $prix, $etudiant): AchatPersonnel {
            $ligne = LigneRemise::with('bon.projet.equipe', 'composant', 'lot', 'reservation')->lockForUpdate()->findOrFail($ligne->id);
            if (! $ligne->bon->projet->equipe->aPourMembre($etudiant)) {
                throw $this->interdit('Seule l\'équipe concernée peut déclarer un achat personnel.');
            }
            if ($ligne->statut !== StatutLigneRemise::Manquante) {
                throw $this->conflit('Seule une ligne manquante peut être compensée par un achat personnel.');
            }
            $modeleId = $ligne->composant->modele_id ?? $ligne->lot?->modele_id;
            $composantId = null;
            if ($modeleId !== null && ModeleComposant::whereKey($modeleId)->where('mode_suivi', ModeSuivi::Unitaire)->exists()) {
                $composant = Composant::create(['modele_id' => $modeleId, 'proprietaire_id' => $etudiant->id, 'identifiant' => $this->stock->nouvelIdentifiant(),
                    'etat' => EtatComposant::Remis, 'propriete' => ProprieteComposant::Etudiant, 'origine' => OrigineComposant::AchatPersonnel, 'date_acquisition' => now()->toDateString()]);
                Affectation::create(['composant_id' => $composant->id, 'projet_id' => $ligne->bon->projet_id, 'remis_le' => now(), 'statut' => StatutAffectation::EnCours]);
                $composantId = $composant->id;
            }
            $achat = AchatPersonnel::create(['ligne_remise_id' => $ligne->id, 'etudiant_id' => $etudiant->id, 'composant_id' => $composantId,
                'designation' => $designation, 'quantite' => $ligne->quantite_attendue, 'prix_declare' => $prix]);
            $ligne->forceFill(['statut' => StatutLigneRemise::AchatPersonnel])->save();
            $this->journal->enregistrer(ActionAudit::AchatPersonnel, $etudiant, $ligne->bon, apres: ['article' => $designation, 'prix' => $prix]);

            return $achat;
        });
    }

    public function accuserReception(BonRemise $bon, TypePiece $piece, ?string $reference, Utilisateur $etudiant): AccuseReception
    {
        $bon->loadMissing('projet.equipe');
        if (! $bon->projet->equipe->aPourMembre($etudiant)) {
            throw $this->interdit('Seuls les membres de l\'équipe accusent réception.');
        }
        if ($bon->statut !== StatutBon::EnCours) {
            throw $this->conflit('Ce bon est déjà confirmé.');
        }
        $accuse = AccuseReception::updateOrCreate(['bon_id' => $bon->id, 'etudiant_id' => $etudiant->id], ['type_piece' => $piece, 'reference_piece' => $reference]);
        $this->journal->enregistrer(ActionAudit::AccuseReception, $etudiant, $bon);

        return $accuse;
    }

    public function confirmer(BonRemise $bon, Utilisateur $chef): BonRemise
    {
        return DB::transaction(function () use ($bon, $chef): BonRemise {
            $bon = BonRemise::with('projet.equipe.membres', 'projet.laboratoire.responsables')->lockForUpdate()->findOrFail($bon->id);
            if (! $bon->projet->equipe->aPourChef($chef)) {
                throw $this->interdit('Seul le chef d\'équipe confirme la remise.');
            }
            if ($bon->statut !== StatutBon::EnCours) {
                throw $this->conflit('Ce bon est déjà confirmé.');
            }
            if ($bon->lignes()->where('statut', StatutLigneRemise::AVerifier)->exists()) {
                throw $this->conflit('Le laboratoire doit d\'abord vérifier chaque ligne.');
            }
            $signataires = $bon->accuses()->pluck('etudiant_id');
            $manquants = $bon->projet->equipe->membres->pluck('etudiant_id')->diff($signataires);
            if ($manquants->isNotEmpty()) {
                throw $this->conflit('Chaque membre de l\'équipe doit accuser réception ('.$manquants->count().' manquant(s)).');
            }
            $bon->forceFill(['statut' => StatutBon::Confirme, 'confirme_le' => now()])->save();
            $projet = Projet::query()->lockForUpdate()->findOrFail($bon->projet_id);
            if ($projet->statut === StatutProjet::MaterielPret) {
                $this->etat->changer($projet, StatutProjet::Realisation, $chef, 'Matériel remis à l\'équipe.');
            }
            $this->journal->enregistrer(ActionAudit::ConfirmationRemise, $chef, $bon);
            Notification::send($bon->projet->laboratoire->responsables ?? collect(), new Alerte('Remise confirmée', 'L\'équipe « '.$bon->projet->equipe->nom.' » a confirmé la réception du matériel.', '/remises', 'package-check'));

            return $bon;
        });
    }

    /**
     * Restitution en fin de projet : chaque composant remis est inspecté une fois (état et décision).
     *
     * @param  list<array{affectation_id: string, etat: string, decision: string, commentaire?: string|null}>  $lignes
     */
    public function restituer(Projet $projet, array $lignes, ?string $commentaire, Utilisateur $responsable): Restitution
    {
        return DB::transaction(function () use ($projet, $lignes, $commentaire, $responsable): Restitution {
            $projet = Projet::with('passation')->lockForUpdate()->findOrFail($projet->id);
            if (! $responsable->gereLaboratoire($projet->laboratoire_id)) {
                throw $this->interdit('Ce projet ne relève pas de votre laboratoire.');
            }
            if (! in_array($projet->statut, [StatutProjet::Realisation, StatutProjet::Soutenu], true)) {
                throw $this->conflit('La restitution a lieu en fin de réalisation ou après la soutenance.');
            }
            if ($projet->passation?->statut !== StatutPassation::Confirmee) {
                throw $this->conflit('La fiche de passation doit d\'abord être confirmée par l\'encadrant.');
            }
            if (Restitution::where('projet_id', $projet->id)->exists()) {
                throw $this->conflit('Le matériel de ce projet a déjà été restitué.');
            }
            $affectations = Affectation::where('projet_id', $projet->id)->where('statut', StatutAffectation::EnCours)->lockForUpdate()->get()->keyBy('id');
            $saisies = collect($lignes)->keyBy('affectation_id');
            if ($saisies->count() !== count($lignes) || $saisies->count() !== $affectations->count() || $affectations->keys()->diff($saisies->keys())->isNotEmpty()) {
                throw $this->invalide('Chaque composant remis doit être inspecté exactement une fois.');
            }
            $restitution = Restitution::create(['projet_id' => $projet->id, 'responsable_id' => $responsable->id, 'commentaire' => $commentaire]);
            foreach ($affectations as $affectation) {
                $saisie = $saisies->get($affectation->id);
                $etat = EtatRestitution::from($saisie['etat']);
                $decision = DecisionRestitution::from($saisie['decision']);
                $composant = Composant::query()->lockForUpdate()->findOrFail($affectation->composant_id);
                [$destination, $erreur] = match ($decision) {
                    DecisionRestitution::Reintegre => [EtatComposant::Disponible, $etat !== EtatRestitution::BonEtat ? 'Un composant réintégré doit être en bon état.' : ($composant->propriete !== ProprieteComposant::Ecole ? 'Un composant d\'étudiant ne rejoint pas le stock de l\'école.' : null)],
                    DecisionRestitution::PrototypeConserve => [EtatComposant::Sorti, $etat !== EtatRestitution::ConserveParEtudiant ? 'Indiquez l\'état « conservé dans le prototype ».' : null],
                    DecisionRestitution::Rebut => [EtatComposant::Rebut, ! in_array($etat, [EtatRestitution::Endommage, EtatRestitution::Manquant, EtatRestitution::Consomme], true) ? 'Seul un composant endommagé, manquant ou consommé part au rebut.' : null],
                    DecisionRestitution::RenduProprietaire => [EtatComposant::Sorti, $composant->propriete !== ProprieteComposant::Etudiant ? 'Ce composant n\'appartient pas à un étudiant.' : null],
                };
                if ($erreur !== null) {
                    throw $this->invalide($erreur.' ('.$composant->identifiant.')');
                }
                LigneRestitution::create(['restitution_id' => $restitution->id, 'affectation_id' => $affectation->id, 'etat' => $etat, 'decision' => $decision, 'commentaire' => $saisie['commentaire'] ?? null]);
                $composant->forceFill(['etat' => $destination])->save();
                $affectation->forceFill(['statut' => StatutAffectation::Cloturee, 'restitue_le' => now()])->save();
            }
            $this->journal->enregistrer(ActionAudit::RestitutionMateriel, $responsable, $projet, apres: ['composants' => $affectations->count()]);
            $this->notifierEquipe($projet, 'Matériel restitué', 'Le laboratoire a réceptionné le matériel de votre projet.', '/projets/'.$projet->id);

            return $restitution;
        });
    }

    private function verifierResponsable(BonRemise $bon, Utilisateur $responsable): void
    {
        if ($bon->statut !== StatutBon::EnCours) {
            throw $this->conflit('Ce bon est déjà confirmé.');
        }
        if (! $responsable->gereLaboratoire($bon->laboratoire_id)) {
            throw $this->interdit('Ce bon ne relève pas de votre laboratoire.');
        }
    }

    private function notifierEquipe(Projet $projet, string $titre, string $message, string $lien): void
    {
        $membres = Utilisateur::whereIn('id', $projet->equipe->membres->pluck('etudiant_id'))->get();
        Notification::send($membres, new Alerte($titre, $message, $lien, 'package'));
    }
}

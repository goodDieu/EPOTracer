<?php

namespace App\Actions\Achats;

use App\Actions\Concerns\Refus;
use App\Actions\Laboratoire\GestionStock;
use App\Enums\ActionAudit;
use App\Enums\EtatComposant;
use App\Enums\ModeSuivi;
use App\Enums\OrigineComposant;
use App\Enums\ProprieteComposant;
use App\Enums\StatutAnnee;
use App\Enums\StatutApprovisionnement;
use App\Enums\StatutLigneAchat;
use App\Enums\StatutListe;
use App\Enums\StatutProjet;
use App\Enums\StatutReservation;
use App\Enums\TypeListe;
use App\Enums\TypeMouvement;
use App\Enums\TypeProfil;
use App\Models\AmendementListe;
use App\Models\BudgetEquipe;
use App\Models\Composant;
use App\Models\Emplacement;
use App\Models\Equipe;
use App\Models\LigneAchat;
use App\Models\LigneApprovisionnement;
use App\Models\ListeAchat;
use App\Models\Lot;
use App\Models\ModeleComposant;
use App\Models\ModificationBudget;
use App\Models\Projet;
use App\Models\RapportApprovisionnement;
use App\Models\Reservation;
use App\Models\Transmission;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Services\Depenses;
use App\Services\Echeances;
use App\Services\EtatProjet;
use App\Services\JournalAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Achats : budget des équipes (CSAF), listes d'achat (prix unitaire, total de ligne et total de liste), soumission,
 * amendement et décision du CSAF avec quantités accordées, transmission au laboratoire, réception ligne par ligne
 * et rapport d'approvisionnement. Les décisions verrouillent la liste et le budget de l'équipe.
 */
class GestionAchats
{
    use Refus;

    /** Étapes où l'équipe peut rédiger sa liste principale. */
    private const ETAPES_REDACTION = [StatutProjet::ExplorationStock, StatutProjet::RedactionAchats, StatutProjet::ListeRejetee];

    /** Étapes où une liste complémentaire est possible. */
    private const ETAPES_COMPLEMENT = [StatutProjet::Approvisionnement, StatutProjet::MaterielPret, StatutProjet::Realisation];

    public function __construct(
        private readonly JournalAuditService $journal,
        private readonly EtatProjet $etat,
        private readonly Echeances $echeances,
        private readonly GestionStock $stock,
        private readonly Depenses $depenses,
    ) {}

    // ----- Budget -----

    public function definirBudget(Equipe $equipe, int $montant, string $motif, Utilisateur $agent): BudgetEquipe
    {
        if ($equipe->annee->statut !== StatutAnnee::Ouverte) {
            throw $this->conflit('Le budget ne se fixe que pour les équipes de l\'année ouverte.');
        }

        return DB::transaction(function () use ($equipe, $montant, $motif, $agent): BudgetEquipe {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['budget:'.$equipe->id]);
            $budget = BudgetEquipe::query()->where('equipe_id', $equipe->id)->lockForUpdate()->first();
            $engage = $this->depenses->engageEquipe($equipe->id);
            if ($montant < $engage) {
                throw $this->conflit('Le budget ne peut pas être inférieur aux montants déjà validés ('.number_format($engage, 0, ',', ' ').' FCFA).');
            }
            $ancien = $budget?->montant;
            $budget ??= new BudgetEquipe(['equipe_id' => $equipe->id]);
            $budget->fill(['montant' => $montant, 'agent_id' => $agent->id])->save();
            ModificationBudget::create(['budget_id' => $budget->id, 'agent_id' => $agent->id, 'ancien_montant' => $ancien, 'nouveau_montant' => $montant, 'motif' => $motif]);
            $this->journal->enregistrer(ActionAudit::DefinitionBudget, $agent, $budget->load('equipe'), avant: $ancien === null ? null : ['montant' => $ancien], apres: ['montant' => $montant, 'motif' => $motif]);

            return $budget;
        });
    }

    // ----- Rédaction par l'équipe -----

    public function creerListe(Projet $projet, TypeListe $type, Utilisateur $redacteur): ListeAchat
    {
        return DB::transaction(function () use ($projet, $type, $redacteur): ListeAchat {
            $projet = Projet::query()->lockForUpdate()->findOrFail($projet->id);
            $principale = null;
            if ($type === TypeListe::Principale) {
                if (! in_array($projet->statut, self::ETAPES_REDACTION, true)) {
                    throw $this->conflit('Le projet ne permet pas de rédiger une liste d\'achat à cette étape.');
                }
                if ($projet->listesAchat()->where('type', TypeListe::Principale)->whereIn('statut', [StatutListe::Brouillon, StatutListe::Soumise, StatutListe::Validee, StatutListe::Ajustee])->exists()) {
                    throw $this->conflit('Une liste principale est déjà en cours ou validée pour ce projet.');
                }
            } else {
                $principale = $projet->listesAchat()->where('type', TypeListe::Principale)->whereIn('statut', [StatutListe::Validee, StatutListe::Ajustee])->first();
                if ($principale === null || ! in_array($projet->statut, self::ETAPES_COMPLEMENT, true)) {
                    throw $this->conflit('Une liste complémentaire suppose une liste principale validée et transmise.');
                }
                if ($projet->listesAchat()->where('type', TypeListe::Complementaire)->whereIn('statut', [StatutListe::Brouillon, StatutListe::Soumise])->exists()) {
                    throw $this->conflit('Une liste complémentaire est déjà en cours.');
                }
            }
            if ($projet->statut === StatutProjet::ExplorationStock) {
                $this->etat->changer($projet, StatutProjet::RedactionAchats, $redacteur, 'Rédaction de la liste d\'achat.');
            }
            $liste = ListeAchat::create([
                'projet_id' => $projet->id, 'redacteur_id' => $redacteur->id, 'liste_principale_id' => $principale?->id,
                'version' => ((int) $projet->listesAchat()->max('version')) + 1, 'type' => $type, 'statut' => StatutListe::Brouillon, 'total_estime' => 0,
            ]);
            $this->journal->enregistrer(ActionAudit::CreationListeAchat, $redacteur, $liste->load('projet'));

            return $liste;
        });
    }

    /** @param array{designation: string, modele_id?: string|null, quantite_demandee: int, prix_unitaire: int, justification?: string|null} $donnees */
    public function enregistrerLigne(ListeAchat $liste, ?LigneAchat $ligne, array $donnees): LigneAchat
    {
        return DB::transaction(function () use ($liste, $ligne, $donnees): LigneAchat {
            $liste = ListeAchat::query()->lockForUpdate()->findOrFail($liste->id);
            $this->verifierBrouillon($liste);
            if (($donnees['modele_id'] ?? null) !== null && ! ModeleComposant::whereKey($donnees['modele_id'])->where('actif', true)->exists()) {
                throw $this->invalide('Le modèle du catalogue choisi est inactif.');
            }
            $ligne ??= new LigneAchat(['liste_id' => $liste->id, 'statut' => StatutLigneAchat::EnAttente, 'position' => ((int) $liste->lignes()->max('position')) + 1]);
            $ligne->fill($donnees)->save();
            $this->recalculer($liste);

            return $ligne;
        });
    }

    public function supprimerLigne(LigneAchat $ligne): void
    {
        DB::transaction(function () use ($ligne): void {
            $liste = ListeAchat::query()->lockForUpdate()->findOrFail($ligne->liste_id);
            $this->verifierBrouillon($liste);
            $ligne->delete();
            $this->recalculer($liste);
        });
    }

    public function supprimerBrouillon(ListeAchat $liste): void
    {
        $this->verifierBrouillon($liste);
        $liste->delete();
    }

    public function soumettre(ListeAchat $liste, Utilisateur $redacteur): ListeAchat
    {
        $projet = $liste->projet;
        $this->echeances->verifier($projet->departement_id, $projet->type_projet, $projet->annee_id, 'LISTE_ACHAT');

        return DB::transaction(function () use ($liste, $redacteur): ListeAchat {
            $liste = ListeAchat::query()->lockForUpdate()->findOrFail($liste->id);
            $this->verifierBrouillon($liste);
            if (! $liste->lignes()->exists()) {
                throw $this->invalide('Ajoutez au moins une ligne avant de soumettre la liste.');
            }
            $liste->forceFill(['statut' => StatutListe::Soumise, 'soumise_le' => now()])->save();
            $projet = Projet::query()->lockForUpdate()->findOrFail($liste->projet_id);
            if ($liste->type === TypeListe::Principale) {
                $this->etat->changer($projet, StatutProjet::ListeSoumise, $redacteur, 'Liste d\'achat principale soumise au CSAF.');
            }
            $this->journal->enregistrer(ActionAudit::SoumissionListeAchat, $redacteur, $liste->load('projet'), apres: ['total' => $liste->total_estime]);
            Notification::send(Utilisateur::where('type_profil', TypeProfil::Csaf)->get(),
                new Alerte('Liste d\'achat à traiter', 'L\'équipe « '.$projet->equipe->nom.' » a soumis une liste de '.number_format($liste->total_estime, 0, ',', ' ').' FCFA.', '/listes-achat/'.$liste->id, 'shopping-cart', 'action'));

            return $liste;
        });
    }

    // ----- CSAF -----

    /**
     * Amendement avant décision (désignation, quantité, prix) : l'état précédent est conservé.
     *
     * @param  list<array{id: string, designation?: string, quantite_demandee?: int, prix_unitaire?: int}>  $lignes
     */
    public function amender(ListeAchat $liste, array $lignes, string $motif, Utilisateur $agent): ListeAchat
    {
        return DB::transaction(function () use ($liste, $lignes, $motif, $agent): ListeAchat {
            $liste = ListeAchat::query()->lockForUpdate()->findOrFail($liste->id);
            if ($liste->statut !== StatutListe::Soumise) {
                throw $this->conflit('Seule une liste soumise et non encore arbitrée peut être amendée.');
            }
            $existantes = LigneAchat::where('liste_id', $liste->id)->lockForUpdate()->get()->keyBy('id');
            $avant = [];
            $apres = [];
            foreach ($lignes as $modif) {
                $ligne = $existantes->get($modif['id']) ?? throw $this->invalide('Une ligne ne fait pas partie de cette liste.');
                $champs = array_intersect_key($modif, array_flip(['designation', 'quantite_demandee', 'prix_unitaire']));
                $avant[$ligne->id] = $ligne->only(array_keys($champs));
                $ligne->fill($champs)->save();
                $apres[$ligne->id] = $ligne->only(array_keys($champs));
            }
            $this->recalculer($liste);
            AmendementListe::create(['liste_id' => $liste->id, 'agent_id' => $agent->id, 'motif' => $motif, 'avant' => $avant, 'apres' => $apres]);
            $this->journal->enregistrer(ActionAudit::AmendementListeAchat, $agent, $liste->load('projet'), apres: ['motif' => $motif]);
            $this->notifierEquipe($liste, 'Liste d\'achat amendée', 'Le CSAF a amendé votre liste : '.$motif);

            return $liste;
        });
    }

    public function rejeter(ListeAchat $liste, string $motif, Utilisateur $agent): ListeAchat
    {
        return DB::transaction(function () use ($liste, $motif, $agent): ListeAchat {
            $liste = ListeAchat::query()->lockForUpdate()->findOrFail($liste->id);
            if ($liste->statut !== StatutListe::Soumise) {
                throw $this->conflit('Cette liste n\'est pas en attente de décision.');
            }
            $liste->forceFill(['statut' => StatutListe::Rejetee, 'motif_rejet' => $motif, 'agent_id' => $agent->id, 'decidee_le' => now()])->save();
            if ($liste->type === TypeListe::Principale) {
                $this->etat->changer(Projet::query()->lockForUpdate()->findOrFail($liste->projet_id), StatutProjet::ListeRejetee, $agent, $motif);
            }
            $this->journal->enregistrer(ActionAudit::DecisionListeAchat, $agent, $liste->load('projet'), apres: ['decision' => 'Rejetée', 'motif' => $motif]);
            $this->notifierEquipe($liste, 'Liste d\'achat rejetée', $motif);

            return $liste;
        });
    }

    /**
     * Validation ligne par ligne : quantité accordée (0 = refus motivé), contrôle du budget restant de l'équipe.
     *
     * @param  list<array{id: string, quantite_accordee: int, motif_refus?: string|null}>  $decisions
     */
    public function valider(ListeAchat $liste, array $decisions, ?string $commentaire, Utilisateur $agent): ListeAchat
    {
        return DB::transaction(function () use ($liste, $decisions, $commentaire, $agent): ListeAchat {
            $liste = ListeAchat::query()->lockForUpdate()->findOrFail($liste->id);
            if ($liste->statut !== StatutListe::Soumise) {
                throw $this->conflit('Cette liste n\'est pas en attente de décision.');
            }
            $projet = Projet::query()->lockForUpdate()->findOrFail($liste->projet_id);
            $lignes = LigneAchat::where('liste_id', $liste->id)->lockForUpdate()->get()->keyBy('id');
            $parLigne = collect($decisions)->keyBy('id');
            if ($parLigne->count() !== $lignes->count() || $lignes->keys()->diff($parLigne->keys())->isNotEmpty()) {
                throw $this->invalide('Chaque ligne doit recevoir une décision.');
            }
            $total = 0;
            $ajustements = false;
            foreach ($lignes as $ligne) {
                $decision = $parLigne->get($ligne->id);
                $accordee = (int) $decision['quantite_accordee'];
                if ($accordee > $ligne->quantite_demandee) {
                    throw $this->invalide('La quantité accordée ne peut pas dépasser la quantité demandée ('.$ligne->designation.').');
                }
                if ($accordee === 0 && blank($decision['motif_refus'] ?? null)) {
                    throw $this->invalide('Le refus d\'une ligne doit être motivé ('.$ligne->designation.').');
                }
                $statut = match (true) {
                    $accordee === 0 => StatutLigneAchat::Refusee,
                    $accordee < $ligne->quantite_demandee => StatutLigneAchat::Ajustee,
                    default => StatutLigneAchat::Validee,
                };
                $ajustements = $ajustements || $statut !== StatutLigneAchat::Validee;
                $ligne->forceFill(['quantite_accordee' => $accordee, 'statut' => $statut, 'motif_refus' => $accordee === 0 ? $decision['motif_refus'] : null])->save();
                $total += $accordee * $ligne->prix_unitaire;
            }
            if ($total === 0) {
                throw $this->invalide('Aucune ligne n\'est retenue : rejetez la liste avec un motif.');
            }
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['budget:'.$projet->equipe_id]);
            $budget = BudgetEquipe::query()->where('equipe_id', $projet->equipe_id)->lockForUpdate()->first();
            if ($budget === null) {
                throw $this->conflit('Aucun budget n\'est défini pour cette équipe : fixez-le avant de valider.');
            }
            $engage = $this->depenses->engageEquipe($projet->equipe_id);
            if ($engage + $total > $budget->montant) {
                throw $this->conflit('Le montant validé ('.number_format($total, 0, ',', ' ').' FCFA) dépasse le budget restant ('.number_format($budget->montant - $engage, 0, ',', ' ').' FCFA).');
            }
            $liste->forceFill(['statut' => $ajustements ? StatutListe::Ajustee : StatutListe::Validee, 'total_valide' => $total,
                'commentaire_csaf' => $commentaire, 'agent_id' => $agent->id, 'decidee_le' => now()])->save();
            if ($liste->type === TypeListe::Principale) {
                $this->etat->changer($projet, StatutProjet::ListeValidee, $agent, 'Liste d\'achat validée par le CSAF.');
            }
            $this->journal->enregistrer(ActionAudit::DecisionListeAchat, $agent, $liste->load('projet'), apres: ['decision' => $liste->statut->libelle(), 'total_valide' => $total]);
            $this->notifierEquipe($liste, 'Liste d\'achat validée', 'Montant accordé : '.number_format($total, 0, ',', ' ').' FCFA'.($ajustements ? ' (avec ajustements).' : '.'));

            return $liste;
        });
    }

    public function transmettre(ListeAchat $liste, ?string $commentaire, Utilisateur $agent): Transmission
    {
        return DB::transaction(function () use ($liste, $commentaire, $agent): Transmission {
            $liste = ListeAchat::query()->lockForUpdate()->findOrFail($liste->id);
            if (! in_array($liste->statut, [StatutListe::Validee, StatutListe::Ajustee], true)) {
                throw $this->conflit('Seule une liste validée peut être transmise au laboratoire.');
            }
            if (Transmission::where('liste_id', $liste->id)->exists()) {
                throw $this->conflit('Cette liste a déjà été transmise.');
            }
            $projet = Projet::with('laboratoire.responsables')->lockForUpdate()->findOrFail($liste->projet_id);
            if ($projet->laboratoire === null) {
                throw $this->conflit('Le projet doit être rattaché à un laboratoire avant la transmission.');
            }
            $transmission = Transmission::create(['liste_id' => $liste->id, 'laboratoire_id' => $projet->laboratoire->id, 'agent_id' => $agent->id, 'commentaire' => $commentaire]);
            foreach ($liste->lignes()->whereIn('statut', [StatutLigneAchat::Validee, StatutLigneAchat::Ajustee])->get() as $ligne) {
                LigneApprovisionnement::create(['transmission_id' => $transmission->id, 'ligne_achat_id' => $ligne->id, 'statut' => StatutApprovisionnement::ACommander]);
            }
            if ($liste->type === TypeListe::Principale) {
                $this->etat->changer($projet, StatutProjet::Approvisionnement, $agent, 'Liste transmise au '.$projet->laboratoire->nom.'.');
            }
            $this->journal->enregistrer(ActionAudit::TransmissionLaboratoire, $agent, $liste->load('projet'), apres: ['laboratoire' => $projet->laboratoire->nom]);
            Notification::send($projet->laboratoire->responsables, new Alerte('Achats à effectuer', 'La liste de « '.$projet->titre.' » vous est transmise.', '/approvisionnements', 'truck', 'action'));

            return $transmission;
        });
    }

    // ----- Laboratoire -----

    /**
     * Suivi d'une ligne : commandée, reçue (intégrée au stock et réservée pour le projet) ou indisponible.
     *
     * @param  array{statut: string, fournisseur?: string|null, commandee_le?: string|null, quantite_recue?: int|null, prix_reel_unitaire?: int|null, emplacement_id?: string|null, modele_id?: string|null, motif_indisponibilite?: string|null}  $donnees
     */
    public function mettreAJourLigne(LigneApprovisionnement $ligne, array $donnees, Utilisateur $responsable): LigneApprovisionnement
    {
        return DB::transaction(function () use ($ligne, $donnees, $responsable): LigneApprovisionnement {
            $ligne = LigneApprovisionnement::with('transmission.liste.projet', 'ligneAchat')->lockForUpdate()->findOrFail($ligne->id);
            if (! in_array($ligne->statut, [StatutApprovisionnement::ACommander, StatutApprovisionnement::Commandee], true)) {
                throw $this->conflit('Cette ligne a déjà été réceptionnée ou déclarée indisponible.');
            }
            $statut = StatutApprovisionnement::from($donnees['statut']);
            $achat = $ligne->ligneAchat;
            $projet = $ligne->transmission->liste->projet;
            if ($statut === StatutApprovisionnement::Commandee) {
                $ligne->fill(['statut' => $statut, 'fournisseur' => $donnees['fournisseur'] ?? null, 'commandee_le' => $donnees['commandee_le'] ?? now()->toDateString()]);
            } elseif ($statut === StatutApprovisionnement::Indisponible) {
                if (blank($donnees['motif_indisponibilite'] ?? null)) {
                    throw $this->invalide('Indiquez pourquoi l\'article est indisponible.');
                }
                $ligne->fill(['statut' => $statut, 'motif_indisponibilite' => $donnees['motif_indisponibilite']]);
            } elseif ($statut === StatutApprovisionnement::Recue) {
                $quantite = (int) ($donnees['quantite_recue'] ?? 0);
                if ($quantite < 1 || $quantite > (int) $achat->quantite_accordee) {
                    throw $this->invalide('La quantité reçue doit être comprise entre 1 et la quantité accordée ('.$achat->quantite_accordee.').');
                }
                if (! isset($donnees['prix_reel_unitaire'])) {
                    throw $this->invalide('Le prix unitaire réel est obligatoire.');
                }
                $modeleId = $achat->modele_id ?? ($donnees['modele_id'] ?? null);
                $emplacement = Emplacement::find($donnees['emplacement_id'] ?? '');
                if ($modeleId === null) {
                    throw $this->invalide('Associez un modèle du catalogue pour intégrer l\'article au stock.');
                }
                if ($emplacement === null || $emplacement->laboratoire_id !== $ligne->transmission->laboratoire_id) {
                    throw $this->invalide('Choisissez un emplacement de votre laboratoire.');
                }
                $this->integrerAuStock($achat, $modeleId, $emplacement, $quantite, $projet, $responsable);
                $ligne->fill(['statut' => $statut, 'quantite_recue' => $quantite, 'prix_reel_unitaire' => (int) $donnees['prix_reel_unitaire'],
                    'fournisseur' => $donnees['fournisseur'] ?? $ligne->fournisseur, 'recue_le' => now()->toDateString()]);
            } else {
                throw $this->invalide('Statut de ligne inconnu.');
            }
            $ligne->save();
            $this->journal->enregistrer(ActionAudit::ReceptionApprovisionnement, $responsable, $ligne->transmission, apres: ['article' => $achat->designation, 'statut' => $statut->libelle()]);
            if ($statut === StatutApprovisionnement::Recue) {
                $this->alerterDepassement($projet);
            }

            return $ligne;
        });
    }

    /** Le matériel reçu entre en stock et est aussitôt réservé pour le projet qui l'a commandé. */
    private function integrerAuStock(LigneAchat $achat, string $modeleId, Emplacement $emplacement, int $quantite, Projet $projet, Utilisateur $responsable): void
    {
        $modele = ModeleComposant::findOrFail($modeleId);
        $redacteur = $achat->liste->redacteur_id ?? $projet->equipe->chef?->etudiant_id;
        if ($redacteur === null) {
            throw $this->conflit('L\'équipe n\'a pas de chef pour recevoir le matériel.');
        }
        $base = ['projet_id' => $projet->id, 'etudiant_id' => $redacteur, 'ligne_achat_id' => $achat->id, 'expire_le' => now()->addYear(), 'statut' => StatutReservation::Active];
        if ($modele->mode_suivi === ModeSuivi::Unitaire) {
            for ($i = 0; $i < $quantite; $i++) {
                $composant = Composant::create([
                    'modele_id' => $modele->id, 'emplacement_id' => $emplacement->id, 'identifiant' => $this->stock->nouvelIdentifiant(),
                    'etat' => EtatComposant::Reserve, 'propriete' => ProprieteComposant::Ecole, 'origine' => OrigineComposant::AchatEcole, 'date_acquisition' => now()->toDateString(),
                ]);
                Reservation::create([...$base, 'composant_id' => $composant->id, 'quantite' => 1]);
            }

            return;
        }
        $lot = $this->stock->entreeLot($modele->id, $emplacement->id, $quantite, 'Achat pour « '.$projet->titre.' ».', $responsable, $projet->id);
        $lot = Lot::query()->lockForUpdate()->findOrFail($lot->id);
        $lot->forceFill(['quantite_reservee' => $lot->quantite_reservee + $quantite])->save();
        $this->stock->mouvement($lot, TypeMouvement::Reservation, $quantite, 'Réservé pour le projet acheteur.', $responsable, $projet->id);
        Reservation::create([...$base, 'lot_id' => $lot->id, 'quantite' => $quantite]);
    }

    public function rapport(Transmission $transmission, ?string $commentaire, Utilisateur $responsable): RapportApprovisionnement
    {
        return DB::transaction(function () use ($transmission, $commentaire, $responsable): RapportApprovisionnement {
            $transmission = Transmission::with('liste.projet.equipe')->lockForUpdate()->findOrFail($transmission->id);
            $lignes = LigneApprovisionnement::where('transmission_id', $transmission->id)->lockForUpdate()->get();
            if ($lignes->contains(fn (LigneApprovisionnement $l): bool => ! in_array($l->statut, [StatutApprovisionnement::Recue, StatutApprovisionnement::Indisponible], true))) {
                throw $this->conflit('Chaque ligne doit être reçue ou déclarée indisponible avant le rapport.');
            }
            if (RapportApprovisionnement::where('transmission_id', $transmission->id)->exists()) {
                throw $this->conflit('Le rapport de cet approvisionnement a déjà été remis.');
            }
            $total = (int) $lignes->sum(fn (LigneApprovisionnement $l): int => (int) $l->quantite_recue * (int) $l->prix_reel_unitaire);
            $rapport = RapportApprovisionnement::create(['transmission_id' => $transmission->id, 'responsable_id' => $responsable->id, 'commentaire' => $commentaire, 'total_reel' => $total]);
            $projet = Projet::query()->lockForUpdate()->findOrFail($transmission->liste->projet_id);
            if ($projet->statut === StatutProjet::Approvisionnement) {
                $this->etat->changer($projet, StatutProjet::MaterielPret, $responsable, 'Approvisionnement terminé : matériel prêt à être remis.');
            }
            $this->journal->enregistrer(ActionAudit::RapportApprovisionnement, $responsable, $transmission, apres: ['total_reel' => $total]);
            $this->notifierEquipe($transmission->liste, 'Matériel prêt', 'Les achats sont arrivés au laboratoire : présentez-vous pour la remise.');
            Notification::send(Utilisateur::where('type_profil', TypeProfil::Csaf)->get(),
                new Alerte('Rapport d\'approvisionnement', 'Dépense réelle pour « '.$projet->titre.' » : '.number_format($total, 0, ',', ' ').' FCFA.', '/rapports-approvisionnement', 'receipt-text'));

            return $rapport;
        });
    }

    // ----- Outils -----

    private function verifierBrouillon(ListeAchat $liste): void
    {
        if ($liste->statut !== StatutListe::Brouillon) {
            throw $this->conflit('Seule une liste en brouillon peut être modifiée.');
        }
    }

    private function recalculer(ListeAchat $liste): void
    {
        $total = (int) LigneAchat::where('liste_id', $liste->id)->sum(DB::raw('quantite_demandee * prix_unitaire'));
        $liste->forceFill(['total_estime' => $total])->save();
    }

    private function notifierEquipe(ListeAchat $liste, string $titre, string $message): void
    {
        $membres = Utilisateur::whereIn('id', $liste->projet->equipe->membres->pluck('etudiant_id'))->get();
        Notification::send($membres, new Alerte($titre, $message, '/projets/'.$liste->projet_id.'?onglet=achats', 'shopping-cart'));
    }

    private function alerterDepassement(Projet $projet): void
    {
        $budget = $projet->equipe->budget;
        if ($budget === null) {
            return;
        }
        $depense = $this->depenses->reelleEquipe($projet->equipe_id);
        if ($depense > $budget->montant) {
            Notification::send(Utilisateur::where('type_profil', TypeProfil::Csaf)->get(), new Alerte('Dépassement de budget',
                'L\'équipe « '.$projet->equipe->nom.' » a dépensé '.number_format($depense, 0, ',', ' ').' FCFA pour un budget de '.number_format($budget->montant, 0, ',', ' ').' FCFA.',
                '/budgets', 'triangle-alert', 'action'));
        }
    }
}

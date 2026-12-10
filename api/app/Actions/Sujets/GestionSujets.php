<?php

namespace App\Actions\Sujets;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Enums\ModeAffectation;
use App\Enums\NatureProjet;
use App\Enums\OrigineSujet;
use App\Enums\RoleEncadrement;
use App\Enums\SensAvis;
use App\Enums\StatutAnnee;
use App\Enums\StatutProjet;
use App\Enums\StatutSujet;
use App\Enums\TypeProfil;
use App\Enums\TypeProjet;
use App\Exceptions\ApiException;
use App\Models\AvisPertinence;
use App\Models\Encadrement;
use App\Models\Enseignant;
use App\Models\Equipe;
use App\Models\HistoriqueEtat;
use App\Models\Projet;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Models\VersionSujet;
use App\Notifications\SujetNotification;
use App\Services\Echeances;
use App\Services\JournalAuditService;
use App\Support\LibellesAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Cycle de vie des sujets (repris de la v1) :
 * brouillon → soumis → en évaluation → disponible (catalogue) ou refusé ; une idée d'étudiants acceptée
 * est attribuée directement à son équipe ; une équipe choisit un sujet disponible (attribution exclusive).
 */
class GestionSujets
{
    public function __construct(
        private readonly JournalAuditService $journal,
        private readonly Echeances $echeances,
    ) {}

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function creer(Utilisateur $auteur, array $donnees): Sujet
    {
        return DB::transaction(function () use ($auteur, $donnees): Sujet {
            $sujet = new Sujet;
            $sujet->fill($this->rubriques($donnees));
            $sujet->proposant_id = $auteur->id;
            $sujet->statut = StatutSujet::Brouillon;

            switch ($auteur->type_profil) {
                case TypeProfil::Enseignant:
                    $departementId = $auteur->enseignant?->departement_id;
                    if ($departementId === null) {
                        throw $this->conflit('Votre compte enseignant n\'est rattaché à aucun département.');
                    }
                    $sujet->forceFill(['origine' => OrigineSujet::Enseignant, 'departement_id' => $departementId, 'type_projet' => $donnees['type_projet'] ?? TypeProjet::Pfa->value]);
                    break;
                case TypeProfil::Etudiant:
                    $equipe = $this->equipeDuChef($auteur);
                    $source = isset($donnees['projet_source_id']) ? $this->projetRepris((string) $donnees['projet_source_id'], $equipe) : null;
                    $sujet->forceFill([
                        'origine' => OrigineSujet::Etudiants,
                        'departement_id' => $equipe->departement_id,
                        'equipe_id' => $equipe->id,
                        'type_projet' => $equipe->type_projet,
                        'projet_source_id' => $source?->id,
                    ]);
                    break;
                case TypeProfil::Entreprise:
                    $entrepriseId = $auteur->representant?->entreprise_id;
                    if ($entrepriseId === null || ! isset($donnees['departement_id'])) {
                        throw new ApiException('Choisissez le département destinataire du sujet.', CodeErreur::Validation, 422, ['errors' => ['departement_id' => ['Choisissez le département destinataire du sujet.']]]);
                    }
                    $sujet->forceFill([
                        'origine' => OrigineSujet::Entreprise,
                        'departement_id' => $donnees['departement_id'],
                        'entreprise_id' => $entrepriseId,
                        'type_projet' => $donnees['type_projet'] ?? TypeProjet::Pfa->value,
                        'nature' => NatureProjet::Entreprise,
                    ]);
                    break;
                default:
                    throw new ApiException('Votre profil ne permet pas de proposer un sujet.', CodeErreur::AccesRefuse, 403);
            }
            $sujet->save();

            $this->transition($sujet, null, StatutSujet::Brouillon, $auteur, 'Brouillon créé.');
            $this->journal->enregistrer(ActionAudit::CreationSujet, $auteur, $sujet);

            return $sujet;
        });
    }

    /**
     * Enregistrement d'un brouillon (sauvegarde automatique) ou modification d'une fiche déjà soumise.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function modifier(Sujet $sujet, array $donnees, Utilisateur $auteur): Sujet
    {
        if (! $sujet->statut->modifiable()) {
            throw $this->conflit('Ce sujet ne peut plus être modifié ('.mb_strtolower($sujet->statut->libelle()).').');
        }

        return DB::transaction(function () use ($sujet, $donnees, $auteur): Sujet {
            $sujet->fill($this->rubriques($donnees));
            if (isset($donnees['type_projet']) && $sujet->origine !== OrigineSujet::Etudiants && $sujet->statut === StatutSujet::Brouillon) {
                $sujet->type_projet = TypeProjet::from((string) $donnees['type_projet']);
            }
            if (! $sujet->isDirty()) {
                return $sujet;
            }
            $sujet->save();

            // Une fiche déjà publiée garde la trace de chaque modification.
            if ($sujet->statut !== StatutSujet::Brouillon) {
                $this->verifierComplet($sujet);
                $this->nouvelleVersion($sujet, $auteur);
                $this->journal->enregistrer(ActionAudit::ModificationSujet, $auteur, $sujet, apres: ['version' => $sujet->version]);
            }

            return $sujet;
        });
    }

    public function soumettre(Sujet $sujet, Utilisateur $auteur): Sujet
    {
        if (! in_array($sujet->statut, [StatutSujet::Brouillon, StatutSujet::Refuse], true)) {
            throw $this->conflit('Seul un brouillon ou un sujet refusé peut être soumis.');
        }
        $this->verifierComplet($sujet);
        if ($sujet->origine === OrigineSujet::Etudiants) {
            $equipe = $sujet->equipe;
            if ($equipe === null || ! $equipe->estActive() || $equipe->projet()->exists()) {
                throw $this->conflit('Votre équipe a déjà un projet : l\'idée ne peut plus être soumise.');
            }
            if (Sujet::where('equipe_id', $equipe->id)->whereKeyNot($sujet->id)->whereIn('statut', [StatutSujet::Soumis, StatutSujet::EnEvaluation])->exists()) {
                throw $this->conflit('Votre équipe a déjà une idée en cours d\'évaluation.');
            }
            $this->echeances->verifier($equipe->departement_id, $equipe->type_projet, $equipe->annee_id, 'SOUMISSION_IDEE');
        }

        DB::transaction(function () use ($sujet, $auteur): void {
            $avant = $sujet->statut;
            $sujet->forceFill(['statut' => StatutSujet::Soumis, 'soumis_le' => now(), 'motif_refus' => null])->save();
            $this->nouvelleVersion($sujet, $auteur);
            $this->transition($sujet, $avant, StatutSujet::Soumis, $auteur, 'Fiche soumise au département.');
            // L'enseignant qui propose un sujet en devient l'encadrant.
            if ($sujet->origine === OrigineSujet::Enseignant && ! $sujet->encadrements()->exists()) {
                Encadrement::create(['sujet_id' => $sujet->id, 'enseignant_id' => $auteur->id, 'role' => RoleEncadrement::Encadrant]);
            }
            $this->journal->enregistrer(ActionAudit::SoumissionSujet, $auteur, $sujet, apres: ['version' => $sujet->version]);
        });

        $this->notifierChef($sujet, 'Nouveau sujet à examiner', $sujet->libelleOrigine().' a soumis « '.$sujet->titre.' ».', '/validation-sujets');

        return $sujet;
    }

    /** Retrait par l'auteur ; un brouillon jamais soumis est simplement supprimé. */
    public function retirer(Sujet $sujet, Utilisateur $auteur): ?Sujet
    {
        if ($sujet->statut === StatutSujet::Attribue || $sujet->projets()->exists()) {
            throw $this->conflit('Un sujet attribué à une équipe ne peut plus être retiré.');
        }
        if ($sujet->statut === StatutSujet::Retire) {
            return $sujet;
        }
        if ($sujet->statut === StatutSujet::Brouillon && $sujet->version === 0) {
            $this->journal->enregistrer(ActionAudit::RetraitSujet, $auteur, $sujet, avant: ['statut' => 'BROUILLON']);
            // L'historique du brouillon disparaît avec lui (suppression en cascade).
            $sujet->delete();

            return null;
        }

        $avant = $sujet->statut;
        $sujet->forceFill(['statut' => StatutSujet::Retire])->save();
        $this->transition($sujet, $avant, StatutSujet::Retire, $auteur, 'Retiré par son auteur.');
        $this->journal->enregistrer(ActionAudit::RetraitSujet, $auteur, $sujet);

        return $sujet;
    }

    public function ouvrirEvaluation(Sujet $sujet, Utilisateur $chef): Sujet
    {
        if ($sujet->statut !== StatutSujet::Soumis) {
            throw $this->conflit('Seul un sujet soumis peut être ouvert en évaluation.');
        }
        $sujet->forceFill(['statut' => StatutSujet::EnEvaluation])->save();
        $this->transition($sujet, StatutSujet::Soumis, StatutSujet::EnEvaluation, $chef, 'Évaluation ouverte par le chef de département.');
        $this->journal->enregistrer(ActionAudit::OuvertureEvaluation, $chef, $sujet);

        $enseignants = Utilisateur::whereIn('id', Enseignant::where('departement_id', $sujet->departement_id)->pluck('utilisateur_id'))
            ->whereKeyNot($chef->id)->get();
        Notification::send($enseignants, new SujetNotification($sujet, 'Votre avis est attendu', 'Donnez votre avis de pertinence sur « '.$sujet->titre.' ».', '/sujets-departement', 'action'));

        return $sujet;
    }

    public function donnerAvis(Sujet $sujet, Utilisateur $enseignant, SensAvis $sens, ?string $commentaire): AvisPertinence
    {
        if ($sujet->statut !== StatutSujet::EnEvaluation) {
            throw $this->conflit('Ce sujet n\'est pas en cours d\'évaluation.');
        }
        $avis = AvisPertinence::updateOrCreate(
            ['sujet_id' => $sujet->id, 'enseignant_id' => $enseignant->id],
            ['sens' => $sens, 'commentaire' => $commentaire],
        );
        $this->journal->enregistrer(ActionAudit::AvisSujet, $enseignant, $sujet, apres: ['avis' => $sens->libelle()]);

        return $avis;
    }

    public function decider(Sujet $sujet, bool $accepter, ?string $motif, Utilisateur $chef): Sujet
    {
        if ($sujet->statut !== StatutSujet::EnEvaluation) {
            throw $this->conflit('Le sujet n\'est pas en cours d\'évaluation.');
        }

        DB::transaction(function () use ($sujet, $accepter, $motif, $chef): void {
            Sujet::whereKey($sujet->id)->lockForUpdate()->first();
            if (! $accepter) {
                $sujet->forceFill(['statut' => StatutSujet::Refuse, 'motif_refus' => $motif])->save();
                $this->transition($sujet, StatutSujet::EnEvaluation, StatutSujet::Refuse, $chef, $motif);
                $this->journal->enregistrer(ActionAudit::RefusSujet, $chef, $sujet, apres: ['motif_refus' => $motif]);

                return;
            }

            // Une idée d'étudiants acceptée revient à l'équipe qui l'a proposée.
            if ($sujet->origine === OrigineSujet::Etudiants && $sujet->equipe !== null) {
                $equipe = $sujet->equipe;
                $this->verifierEquipeSansProjet($equipe);
                $sujet->forceFill(['statut' => StatutSujet::Attribue])->save();
                $this->transition($sujet, StatutSujet::EnEvaluation, StatutSujet::Attribue, $chef, 'Idée acceptée et attribuée à son équipe.');
                $this->creerProjet($sujet, $equipe, ModeAffectation::Initiateurs, $chef);
            } else {
                $sujet->forceFill(['statut' => StatutSujet::Disponible])->save();
                $this->transition($sujet, StatutSujet::EnEvaluation, StatutSujet::Disponible, $chef, 'Sujet accepté dans le catalogue du département.');
            }
            $this->journal->enregistrer(ActionAudit::AcceptationSujet, $chef, $sujet);
        });

        $sujet->proposant->notify(new SujetNotification(
            $sujet,
            $accepter ? 'Sujet accepté' : 'Sujet refusé',
            $accepter ? '« '.$sujet->titre.' » a été accepté par le département.' : '« '.$sujet->titre.' » a été refusé : '.$motif,
            $sujet->origine === OrigineSujet::Etudiants ? '/idees' : '/mes-sujets',
        ));

        return $sujet;
    }

    /** Le chef d'une équipe choisit un sujet disponible du catalogue (attribution exclusive). */
    public function choisir(Sujet $sujet, Utilisateur $etudiant): Projet
    {
        $equipe = $this->equipeDuChef($etudiant);

        $projet = DB::transaction(function () use ($sujet, $equipe, $etudiant): Projet {
            $sujet = Sujet::whereKey($sujet->id)->lockForUpdate()->firstOrFail();
            Equipe::whereKey($equipe->id)->lockForUpdate()->first();
            if ($sujet->statut !== StatutSujet::Disponible) {
                throw $this->conflit('Ce sujet n\'est plus disponible.');
            }
            $this->verifierCompatibilite($sujet, $equipe);
            $this->echeances->verifier($equipe->departement_id, $equipe->type_projet, $equipe->annee_id, 'CHOIX_SUJET');

            $sujet->forceFill(['statut' => StatutSujet::Attribue])->save();
            $this->transition($sujet, StatutSujet::Disponible, StatutSujet::Attribue, $etudiant, 'Choisi par l\'équipe « '.$equipe->nom.' ».');
            $this->journal->enregistrer(ActionAudit::ChoixSujet, $etudiant, $sujet, apres: ['equipe' => $equipe->nom]);

            return $this->creerProjet($sujet, $equipe, ModeAffectation::ChoixCatalogue, $etudiant);
        });

        foreach ($sujet->encadrements()->with('enseignant')->get() as $encadrement) {
            $encadrement->enseignant->notify(new SujetNotification($sujet, 'Nouvelle équipe encadrée', 'L\'équipe « '.$equipe->nom.' » a choisi votre sujet « '.$sujet->titre.' ».', '/equipes-encadrees'));
        }

        return $projet;
    }

    public function affecterExceptionnellement(Sujet $sujet, Equipe $equipe, string $motif, Utilisateur $chef): Projet
    {
        if (! in_array($sujet->statut, [StatutSujet::Disponible, StatutSujet::Attribue], true)) {
            throw $this->conflit('Ce sujet n\'est pas disponible pour une affectation exceptionnelle.');
        }
        if ($sujet->origine === OrigineSujet::Etudiants) {
            throw $this->conflit('Une idée d\'étudiants reste réservée à son équipe.');
        }

        return DB::transaction(function () use ($sujet, $equipe, $motif, $chef): Projet {
            Equipe::whereKey($equipe->id)->lockForUpdate()->first();
            $this->verifierCompatibilite($sujet, $equipe);
            if ($sujet->statut === StatutSujet::Disponible) {
                $sujet->forceFill(['statut' => StatutSujet::Attribue])->save();
                $this->transition($sujet, StatutSujet::Disponible, StatutSujet::Attribue, $chef, 'Affectation exceptionnelle : '.$motif);
            }
            $this->journal->enregistrer(ActionAudit::AffectationExceptionnelle, $chef, $sujet, apres: ['equipe' => $equipe->nom, 'motif' => $motif]);

            return $this->creerProjet($sujet, $equipe, ModeAffectation::Exception, $chef, $motif);
        });
    }

    /** Un enseignant du département se propose comme encadrant ou co-encadrant si la place est libre. */
    public function encadrer(Sujet $sujet, Utilisateur $enseignant, RoleEncadrement $role): Encadrement
    {
        if (in_array($sujet->statut, [StatutSujet::Brouillon, StatutSujet::Refuse, StatutSujet::Retire], true)) {
            throw $this->conflit('Ce sujet ne peut pas être encadré dans son état actuel.');
        }

        return DB::transaction(function () use ($sujet, $enseignant, $role): Encadrement {
            Sujet::whereKey($sujet->id)->lockForUpdate()->first();
            if (Encadrement::where('sujet_id', $sujet->id)->where('enseignant_id', $enseignant->id)->exists()) {
                throw $this->conflit('Vous encadrez déjà ce sujet.');
            }
            if (Encadrement::where('sujet_id', $sujet->id)->where('role', $role)->exists()) {
                throw $this->conflit('La place de '.mb_strtolower($role->libelle()).' est déjà prise.');
            }
            $encadrement = Encadrement::create(['sujet_id' => $sujet->id, 'enseignant_id' => $enseignant->id, 'role' => $role]);
            $this->journal->enregistrer(ActionAudit::Encadrement, $enseignant, $sujet, apres: ['role' => $role->libelle()]);

            return $encadrement;
        });
    }

    public function retirerEncadrement(Sujet $sujet, Utilisateur $enseignant): void
    {
        $encadrement = Encadrement::where('sujet_id', $sujet->id)->where('enseignant_id', $enseignant->id)->first();
        if ($encadrement === null) {
            throw $this->conflit('Vous n\'encadrez pas ce sujet.');
        }
        $encadrement->delete();
        $this->journal->enregistrer(ActionAudit::RetraitEncadrement, $enseignant, $sujet, avant: ['role' => $encadrement->role->libelle()]);
    }

    /** Désignation par le chef de département (remplace la personne qui occupait la place). */
    public function designerEncadrant(Sujet $sujet, Utilisateur $enseignant, RoleEncadrement $role, Utilisateur $chef): Encadrement
    {
        if ($enseignant->type_profil !== TypeProfil::Enseignant || $enseignant->enseignant?->departement_id !== $sujet->departement_id) {
            throw new ApiException('L\'encadrant doit être un enseignant du département.', CodeErreur::Validation, 422);
        }

        return DB::transaction(function () use ($sujet, $enseignant, $role, $chef): Encadrement {
            $avant = Encadrement::with('enseignant')->where('sujet_id', $sujet->id)->where('role', $role)->first();
            Encadrement::where('sujet_id', $sujet->id)->where(fn ($q) => $q->where('role', $role)->orWhere('enseignant_id', $enseignant->id))->delete();
            $encadrement = Encadrement::create(['sujet_id' => $sujet->id, 'enseignant_id' => $enseignant->id, 'role' => $role]);
            $this->journal->enregistrer(ActionAudit::DesignationEncadrant, $chef, $sujet,
                avant: [$role->libelle() => $avant?->enseignant->nom_complet ?? LibellesAudit::AUCUN], apres: [$role->libelle() => $enseignant->nom_complet]);
            $enseignant->notify(new SujetNotification($sujet, 'Vous encadrez un sujet', 'Vous êtes '.mb_strtolower($role->libelle()).' de « '.$sujet->titre.' ».', '/equipes-encadrees'));

            return $encadrement;
        });
    }

    public function transition(Sujet $sujet, ?StatutSujet $avant, StatutSujet $apres, ?Utilisateur $auteur, ?string $commentaire): void
    {
        HistoriqueEtat::create([
            'sujet_id' => $sujet->id,
            'auteur_id' => $auteur?->id,
            'etat_avant' => $avant?->value,
            'etat_apres' => $apres->value,
            'commentaire' => $commentaire,
        ]);
    }

    private function creerProjet(Sujet $sujet, Equipe $equipe, ModeAffectation $mode, Utilisateur $auteur, ?string $motif = null): Projet
    {
        $projet = Projet::create([
            'equipe_id' => $equipe->id,
            'sujet_id' => $sujet->id,
            'annee_id' => $equipe->annee_id,
            'departement_id' => $equipe->departement_id,
            'projet_source_id' => $sujet->projet_source_id,
            'entreprise_parrain_id' => $sujet->entreprise_id,
            'titre' => $sujet->titre,
            'type_projet' => $sujet->type_projet,
            'statut' => StatutProjet::Affecte,
            'mode_affectation' => $mode,
            'motif_exception' => $motif,
            'date_affectation' => today(),
        ]);
        HistoriqueEtat::create(['projet_id' => $projet->id, 'auteur_id' => $auteur->id, 'etat_apres' => StatutProjet::Affecte->value, 'commentaire' => $mode->libelle()]);

        return $projet;
    }

    private function verifierCompatibilite(Sujet $sujet, Equipe $equipe): void
    {
        if (! $equipe->estActive() || $equipe->departement_id !== $sujet->departement_id) {
            throw new ApiException('L\'équipe doit appartenir au département du sujet.', CodeErreur::Validation, 422);
        }
        if ($equipe->type_projet !== $sujet->type_projet) {
            throw new ApiException('Le type de projet de l\'équipe ('.$equipe->type_projet->value.') ne correspond pas au sujet ('.$sujet->type_projet->value.').', CodeErreur::Validation, 422);
        }
        if ($equipe->annee->statut !== StatutAnnee::Ouverte) {
            throw $this->conflit('L\'année de cette équipe est clôturée.');
        }
        $this->verifierEquipeSansProjet($equipe);
        if (Projet::where('sujet_id', $sujet->id)->where('annee_id', $equipe->annee_id)->whereNull('motif_exception')->exists() && $sujet->statut !== StatutSujet::Attribue) {
            throw $this->conflit('Ce sujet a déjà été attribué cette année.');
        }
    }

    private function verifierEquipeSansProjet(Equipe $equipe): void
    {
        if (Projet::where('equipe_id', $equipe->id)->exists()) {
            throw $this->conflit('L\'équipe « '.$equipe->nom.' » a déjà un projet.');
        }
    }

    private function equipeDuChef(Utilisateur $etudiant): Equipe
    {
        $equipe = Equipe::actives()->whereHas('chef', fn ($q) => $q->where('etudiant_id', $etudiant->id))->latest()->first();
        if ($equipe === null) {
            throw $this->conflit('Seul le chef d\'une équipe peut proposer une idée ou choisir un sujet.');
        }

        return $equipe;
    }

    /** Seul un projet clôturé et publié du même département peut être repris. */
    private function projetRepris(string $projetId, Equipe $equipe): Projet
    {
        $projet = Projet::where('id', $projetId)->where('departement_id', $equipe->departement_id)
            ->where('statut', StatutProjet::Cloture)->where('publie_base_connaissances', true)->first();
        if ($projet === null) {
            throw new ApiException('Seul un projet clôturé et publié du même département peut être repris.', CodeErreur::Validation, 422);
        }

        return $projet;
    }

    private function verifierComplet(Sujet $sujet): void
    {
        $erreurs = [];
        foreach (['titre' => 'le titre du projet', 'description' => 'la description du projet', 'objectif_general' => 'l\'objectif général', 'niveau_etude' => 'le niveau d\'étude requis'] as $champ => $libelle) {
            if (blank($sujet->getAttribute($champ))) {
                $erreurs[$champ] = ['Renseignez '.$libelle.'.'];
            }
        }
        $listes = ['objectifs_specifiques' => 'objectifs spécifiques', 'taches' => 'tâches à réaliser', 'mots_cles' => 'mots clés', 'bibliographies' => 'références bibliographiques'];
        // Les entreprises ne sont pas tenues de fournir une bibliographie.
        if ($sujet->origine === OrigineSujet::Entreprise) {
            unset($listes['bibliographies']);
        }
        foreach ($listes as $champ => $libelle) {
            $elements = array_filter((array) $sujet->getAttribute($champ), fn ($e) => is_string($e) && trim($e) !== '');
            if (count($elements) < 2) {
                $erreurs[$champ] = ['Ajoutez au moins deux '.$libelle.'.'];
            }
        }
        if ($erreurs !== []) {
            throw new ApiException('La fiche est incomplète : complétez les rubriques signalées avant de la soumettre.', CodeErreur::Validation, 422, ['errors' => $erreurs]);
        }
    }

    private function nouvelleVersion(Sujet $sujet, Utilisateur $auteur): void
    {
        $sujet->forceFill(['version' => $sujet->version + 1])->save();
        VersionSujet::create(['sujet_id' => $sujet->id, 'numero' => $sujet->version, 'contenu' => $sujet->contenuFiche(), 'auteur_id' => $auteur->id]);
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function rubriques(array $donnees): array
    {
        $rubriques = array_intersect_key($donnees, array_flip(Sujet::RUBRIQUES));
        foreach (Sujet::LISTES as $liste) {
            if (array_key_exists($liste, $rubriques)) {
                $rubriques[$liste] = array_values(array_map(fn ($e): string => trim((string) $e), array_filter((array) $rubriques[$liste], fn ($e) => is_string($e) && trim($e) !== '')));
            }
        }

        return $rubriques;
    }

    private function notifierChef(Sujet $sujet, string $titre, string $message, string $lien): void
    {
        $chef = $sujet->departement->chefActuel?->enseignant;
        $chef?->notify(new SujetNotification($sujet, $titre, $message, $lien, 'action'));
    }

    private function conflit(string $message): ApiException
    {
        return new ApiException($message, CodeErreur::Conflit, 409);
    }
}

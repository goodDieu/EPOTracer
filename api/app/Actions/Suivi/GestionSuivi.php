<?php

namespace App\Actions\Suivi;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Enums\EtatPrototype;
use App\Enums\NatureEcheance;
use App\Enums\RoleJury;
use App\Enums\StatutAffectation;
use App\Enums\StatutPassation;
use App\Enums\StatutProjet;
use App\Enums\StatutSignalement;
use App\Enums\StatutSoutenance;
use App\Enums\TypeDocument;
use App\Enums\TypeProfil;
use App\Enums\TypeProjet;
use App\Exceptions\ApiException;
use App\Models\AnneeAcademique;
use App\Models\AvisDocument;
use App\Models\Document;
use App\Models\Echeance;
use App\Models\FichePassation;
use App\Models\MembreJury;
use App\Models\Projet;
use App\Models\Signalement;
use App\Models\Soutenance;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Services\EtatProjet;
use App\Services\JournalAuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Suivi des projets : échéances, soutenances, documents et lectures de rapport,
 * fiche de passation, publication dans la base de connaissances, signalements.
 */
class GestionSuivi
{
    /** Types MIME autorisés pour les livrables (vérifiés sur le contenu, pas sur l'extension). */
    public const MIMES = [
        'application/pdf', 'application/zip', 'application/x-zip-compressed', 'text/plain', 'text/markdown', 'image/png', 'image/jpeg',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.oasis.opendocument.text', 'application/vnd.oasis.opendocument.presentation',
    ];

    public const TAILLE_MAX_KO = 20480;

    public function __construct(
        private readonly JournalAuditService $journal,
        private readonly EtatProjet $etat,
    ) {}

    public function fixerEcheance(string $departementId, NatureEcheance $nature, TypeProjet $type, string $date, Utilisateur $chef): Echeance
    {
        $annee = AnneeAcademique::ouverte() ?? throw new ApiException('Aucune année universitaire n\'est ouverte.', CodeErreur::Conflit, 409);
        $echeance = Echeance::updateOrCreate(
            ['annee_id' => $annee->id, 'departement_id' => $departementId, 'nature' => $nature, 'type_projet' => $type],
            ['date_limite' => Carbon::parse($date)->toDateString()],
        );
        $this->journal->enregistrer(ActionAudit::FixationEcheance, $chef, $echeance->departement,
            apres: ['echeance' => $nature->libelle().' ('.$type->value.')', 'date' => Carbon::parse($date)->format('d/m/Y')]);

        return $echeance;
    }

    /**
     * @param  list<array{enseignant_id: string, role: string}>  $jury
     */
    public function planifierSoutenance(Projet $projet, string $date, string $lieu, array $jury, Utilisateur $chef): Soutenance
    {
        if (in_array($projet->statut, [StatutProjet::Soutenu, StatutProjet::Cloture], true)) {
            throw new ApiException('Ce projet a déjà été soutenu.', CodeErreur::Conflit, 409);
        }
        if (Soutenance::where('projet_id', $projet->id)->where('statut', StatutSoutenance::Planifiee)->exists()) {
            throw new ApiException('Une soutenance est déjà planifiée pour ce projet.', CodeErreur::Conflit, 409);
        }
        $roles = array_column($jury, 'role');
        if (count(array_keys($roles, RoleJury::President->value, true)) !== 1) {
            throw new ApiException('Le jury doit compter exactement un président.', CodeErreur::Validation, 422, ['errors' => ['jury' => ['Le jury doit compter exactement un président.']]]);
        }
        $enseignants = Utilisateur::whereIn('id', array_column($jury, 'enseignant_id'))->where('type_profil', TypeProfil::Enseignant)->pluck('id')->all();
        if (count($enseignants) !== count(array_unique(array_column($jury, 'enseignant_id')))) {
            throw new ApiException('Seuls des enseignants peuvent siéger au jury.', CodeErreur::Validation, 422, ['errors' => ['jury' => ['Seuls des enseignants peuvent siéger au jury.']]]);
        }

        $soutenance = DB::transaction(function () use ($projet, $date, $lieu, $jury, $chef): Soutenance {
            $soutenance = Soutenance::create(['projet_id' => $projet->id, 'date_soutenance' => Carbon::parse($date), 'lieu' => $lieu, 'statut' => StatutSoutenance::Planifiee]);
            foreach ($jury as $membre) {
                MembreJury::create(['soutenance_id' => $soutenance->id, 'enseignant_id' => $membre['enseignant_id'], 'role' => RoleJury::from($membre['role'])]);
            }
            $this->journal->enregistrer(ActionAudit::PlanificationSoutenance, $chef, $soutenance, apres: ['date' => Carbon::parse($date)->format('d/m/Y H:i'), 'lieu' => $lieu]);

            return $soutenance;
        });

        $message = 'Soutenance de « '.$projet->titre.' » le '.$soutenance->date_soutenance->format('d/m/Y à H:i').', '.$lieu.'.';
        $destinataires = Utilisateur::whereIn('id', [...array_column($jury, 'enseignant_id'), ...$projet->equipe->membres->pluck('etudiant_id')])->get();
        Notification::send($destinataires, new Alerte('Soutenance planifiée', $message, '/soutenances', 'presentation'));

        return $soutenance;
    }

    public function annulerSoutenance(Soutenance $soutenance, string $motif, Utilisateur $chef): Soutenance
    {
        if ($soutenance->statut !== StatutSoutenance::Planifiee) {
            throw new ApiException('Seule une soutenance planifiée peut être annulée.', CodeErreur::Conflit, 409);
        }
        $soutenance->forceFill(['statut' => StatutSoutenance::Annulee, 'motif_annulation' => $motif])->save();
        $this->journal->enregistrer(ActionAudit::AnnulationSoutenance, $chef, $soutenance, apres: ['motif' => $motif]);
        $destinataires = Utilisateur::whereIn('id', [...$soutenance->jury->pluck('enseignant_id'), ...$soutenance->projet->equipe->membres->pluck('etudiant_id')])->get();
        Notification::send($destinataires, new Alerte('Soutenance annulée', 'La soutenance de « '.$soutenance->projet->titre.' » est annulée : '.$motif, '/soutenances', 'presentation'));

        return $soutenance;
    }

    public function resultatSoutenance(Soutenance $soutenance, string $resultat, ?float $note, Utilisateur $chef): Soutenance
    {
        if ($soutenance->statut !== StatutSoutenance::Planifiee) {
            throw new ApiException('Cette soutenance n\'est pas planifiée.', CodeErreur::Conflit, 409);
        }
        DB::transaction(function () use ($soutenance, $resultat, $note, $chef): void {
            $soutenance->forceFill(['statut' => StatutSoutenance::Tenue, 'resultat' => $resultat, 'note' => $note])->save();
            $this->etat->changer($soutenance->projet, StatutProjet::Soutenu, $chef, $resultat);
            $this->journal->enregistrer(ActionAudit::ResultatSoutenance, $chef, $soutenance, apres: array_filter(['resultat' => $resultat, 'note' => $note]));
        });

        return $soutenance;
    }

    public function deposerDocument(Projet $projet, TypeDocument $type, UploadedFile $fichier, Utilisateur $auteur): Document
    {
        if ($projet->statut === StatutProjet::Cloture) {
            throw new ApiException('Ce projet est clôturé.', CodeErreur::Conflit, 409);
        }
        $mime = (string) $fichier->getMimeType();
        $chemin = $fichier->storeAs('projets/'.$projet->id, Str::random(40).'.'.($fichier->guessExtension() ?? 'bin'), 'local');
        $document = Document::create([
            'projet_id' => $projet->id,
            'depose_par_id' => $auteur->id,
            'type' => $type,
            'nom' => mb_substr($fichier->getClientOriginalName(), 0, 255),
            'chemin' => (string) $chemin,
            'format_mime' => $mime,
            'taille_octets' => (int) $fichier->getSize(),
        ]);
        $this->journal->enregistrer(ActionAudit::DepotDocument, $auteur, $document);

        // Un rapport déposé est signalé aux encadrants pour lecture.
        if ($type === TypeDocument::Rapport) {
            $encadrants = Utilisateur::whereIn('id', $projet->sujet->encadrements()->pluck('enseignant_id'))->get();
            Notification::send($encadrants, new Alerte('Rapport à lire', 'L\'équipe « '.$projet->equipe->nom.' » a déposé « '.$document->nom.' ».', '/rapports', 'file-text', 'action'));
        }

        return $document;
    }

    public function supprimerDocument(Document $document, Utilisateur $auteur): void
    {
        if ($document->avis()->exists()) {
            throw new ApiException('Ce document a déjà été lu par un encadrant : il ne peut plus être supprimé.', CodeErreur::Conflit, 409);
        }
        $this->journal->enregistrer(ActionAudit::SuppressionDocument, $auteur, $document);
        Storage::disk('local')->delete($document->chemin);
        $document->delete();
    }

    public function avisDocument(Document $document, string $critique, ?string $remarques, ?string $suggestions, Utilisateur $enseignant): AvisDocument
    {
        $avis = AvisDocument::updateOrCreate(
            ['document_id' => $document->id, 'enseignant_id' => $enseignant->id],
            ['critique' => $critique, 'remarques' => $remarques, 'suggestions' => $suggestions],
        );
        $this->journal->enregistrer(ActionAudit::AvisDocument, $enseignant, $document);
        $etudiants = Utilisateur::whereIn('id', $document->projet->equipe->membres->pluck('etudiant_id'))->get();
        Notification::send($etudiants, new Alerte('Lecture de votre rapport', $enseignant->nom_complet.' a lu « '.$document->nom.' ».', '/projets/'.$document->projet_id, 'file-text'));

        return $avis;
    }

    public function deposerPassation(Projet $projet, EtatPrototype $etatPrototype, ?string $difficultes, ?string $pistes, Utilisateur $auteur): FichePassation
    {
        if (! in_array($projet->statut, [StatutProjet::Realisation, StatutProjet::MaterielPret, StatutProjet::Soutenu], true)) {
            throw new ApiException('La fiche de passation se rédige en fin de réalisation.', CodeErreur::Conflit, 409);
        }
        $fiche = $projet->passation;
        if ($fiche?->statut === StatutPassation::Confirmee) {
            throw new ApiException('La fiche a déjà été confirmée par l\'encadrant.', CodeErreur::Conflit, 409);
        }
        $fiche = FichePassation::updateOrCreate(['projet_id' => $projet->id], [
            'redacteur_id' => $auteur->id, 'etat_prototype' => $etatPrototype, 'difficultes' => $difficultes,
            'pistes_amelioration' => $pistes, 'statut' => StatutPassation::Deposee,
        ]);
        $this->journal->enregistrer(ActionAudit::DepotPassation, $auteur, $projet, apres: ['etat_prototype' => $etatPrototype->libelle()]);
        $encadrants = Utilisateur::whereIn('id', $projet->sujet->encadrements()->pluck('enseignant_id'))->get();
        Notification::send($encadrants, new Alerte('Prototype à confirmer', 'L\'équipe « '.$projet->equipe->nom.' » a déposé sa fiche de passation.', '/projets/'.$projet->id, 'clipboard-check', 'action'));

        return $fiche;
    }

    public function confirmerPrototype(Projet $projet, EtatPrototype $etat, ?string $commentaire, Utilisateur $enseignant): FichePassation
    {
        $fiche = $projet->passation ?? throw new ApiException('Aucune fiche de passation n\'a été déposée.', CodeErreur::Conflit, 409);
        if ($fiche->statut !== StatutPassation::Deposee) {
            throw new ApiException('Cette fiche a déjà été confirmée.', CodeErreur::Conflit, 409);
        }
        $fiche->forceFill(['statut' => StatutPassation::Confirmee, 'etat_confirme' => $etat, 'commentaire_enseignant' => $commentaire, 'confirmeur_id' => $enseignant->id, 'confirme_le' => now()])->save();
        $this->journal->enregistrer(ActionAudit::ConfirmationPrototype, $enseignant, $projet, apres: ['etat_prototype' => $etat->libelle()]);

        return $fiche;
    }

    /** Publication dans la base de connaissances : projet soutenu et passation confirmée ; le projet est clôturé. */
    public function publier(Projet $projet, Utilisateur $auteur): Projet
    {
        if ($projet->statut !== StatutProjet::Soutenu) {
            throw new ApiException('Seul un projet soutenu peut être publié.', CodeErreur::Conflit, 409);
        }
        if ($projet->passation?->statut !== StatutPassation::Confirmee) {
            throw new ApiException('La fiche de passation doit d\'abord être confirmée par l\'encadrant.', CodeErreur::Conflit, 409);
        }
        if ($projet->affectations()->where('statut', StatutAffectation::EnCours)->exists()) {
            throw new ApiException('Le matériel remis doit d\'abord être restitué au laboratoire.', CodeErreur::Conflit, 409);
        }
        DB::transaction(function () use ($projet, $auteur): void {
            $projet->forceFill(['publie_base_connaissances' => true, 'publie_le' => now()])->save();
            $this->etat->changer($projet, StatutProjet::Cloture, $auteur, 'Publié dans la base de connaissances.');
            $this->journal->enregistrer(ActionAudit::PublicationProjet, $auteur, $projet);
        });

        return $projet;
    }

    public function signaler(Projet $projet, string $description, Utilisateur $auteur): Signalement
    {
        $signalement = Signalement::create(['projet_id' => $projet->id, 'utilisateur_id' => $auteur->id, 'description' => $description, 'statut' => StatutSignalement::Ouvert]);
        $this->journal->enregistrer(ActionAudit::Signalement, $auteur, $projet);
        $chef = $projet->departement->chefActuel?->enseignant;
        $chef?->notify(new Alerte('Signalement sur un projet publié', $auteur->nom_complet.' signale un souci sur « '.$projet->titre.' ».', '/signalements', 'flag', 'action'));

        return $signalement;
    }

    public function traiterSignalement(Signalement $signalement, string $reponse, Utilisateur $auteur): Signalement
    {
        $signalement->forceFill(['statut' => StatutSignalement::Traite, 'reponse' => $reponse])->save();
        $this->journal->enregistrer(ActionAudit::TraitementSignalement, $auteur, $signalement->projet, apres: ['reponse' => $reponse]);
        $signalement->utilisateur?->notify(new Alerte('Signalement traité', 'Votre signalement sur « '.$signalement->projet->titre.' » a été traité : '.$reponse, '/projets-anterieurs', 'flag'));

        return $signalement;
    }
}

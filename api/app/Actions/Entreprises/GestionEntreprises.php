<?php

namespace App\Actions\Entreprises;

use App\Actions\Concerns\Refus;
use App\Actions\Suivi\GestionSuivi;
use App\Enums\ActionAudit;
use App\Enums\OrigineSujet;
use App\Enums\StatutEvaluation;
use App\Enums\StatutParrainage;
use App\Enums\StatutProjet;
use App\Enums\TypeDocument;
use App\Models\AccesDocument;
use App\Models\CritereEvaluation;
use App\Models\DemandeParrainage;
use App\Models\Document;
use App\Models\Evaluation;
use App\Models\GrilleEvaluation;
use App\Models\NoteCritere;
use App\Models\Projet;
use App\Models\RepresentantEntreprise;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Policies\ProjetPolicy;
use App\Services\JournalAuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Relations avec les entreprises : cahier des charges des sujets proposés, parrainage de projets (demande, annulation,
 * décision du chef de département), accès accordé aux livrables, grilles et évaluations des projets parrainés.
 */
class GestionEntreprises
{
    use Refus;

    /** Projets ouverts au parrainage : en réalisation ou soutenus. */
    public const ETAPES_PARRAINAGE = [StatutProjet::MaterielPret, StatutProjet::Realisation, StatutProjet::Soutenu];

    public function __construct(private readonly JournalAuditService $journal) {}

    public function entrepriseDe(Utilisateur $utilisateur): string
    {
        $id = RepresentantEntreprise::where('utilisateur_id', $utilisateur->id)->value('entreprise_id');

        return is_string($id) ? $id : throw $this->interdit('Votre compte n\'est rattaché à aucune entreprise.');
    }

    public function deposerSpecification(Sujet $sujet, UploadedFile $fichier, Utilisateur $representant): Sujet
    {
        if ($sujet->origine !== OrigineSujet::Entreprise || $sujet->entreprise_id !== $this->entrepriseDe($representant)) {
            throw $this->interdit('Ce sujet n\'a pas été proposé par votre entreprise.');
        }
        if ($sujet->specification_chemin !== null) {
            Storage::disk('local')->delete($sujet->specification_chemin);
        }
        $chemin = $fichier->storeAs('sujets/'.$sujet->id, Str::random(40).'.'.($fichier->guessExtension() ?? 'pdf'), 'local');
        $sujet->forceFill(['specification_chemin' => $chemin, 'specification_nom' => Str::limit($fichier->getClientOriginalName(), 250, '')])->save();
        $this->journal->enregistrer(ActionAudit::CahierDesCharges, $representant, $sujet);

        return $sujet;
    }

    public function demanderParrainage(Projet $projet, ?string $message, Utilisateur $representant): DemandeParrainage
    {
        $entreprise = $this->entrepriseDe($representant);

        return DB::transaction(function () use ($projet, $message, $representant, $entreprise): DemandeParrainage {
            $projet = Projet::query()->lockForUpdate()->findOrFail($projet->id);
            if (! in_array($projet->statut, self::ETAPES_PARRAINAGE, true) || $projet->entreprise_parrain_id !== null) {
                throw $this->conflit('Ce projet n\'est pas ouvert au parrainage.');
            }
            if (DemandeParrainage::where('projet_id', $projet->id)->where('entreprise_id', $entreprise)->where('statut', StatutParrainage::EnAttente)->exists()) {
                throw $this->conflit('Votre entreprise a déjà une demande en attente pour ce projet.');
            }
            $demande = DemandeParrainage::create(['projet_id' => $projet->id, 'entreprise_id' => $entreprise, 'representant_id' => $representant->id,
                'message' => $message, 'statut' => StatutParrainage::EnAttente]);
            $this->journal->enregistrer(ActionAudit::DemandeParrainage, $representant, $projet);
            $chef = $projet->departement->chefActuel?->enseignant;
            $chef?->notify(new Alerte('Demande de parrainage', 'Une entreprise souhaite parrainer « '.$projet->titre.' ».', '/parrainages', 'handshake', 'action'));

            return $demande;
        });
    }

    public function annulerParrainage(DemandeParrainage $demande, Utilisateur $representant): DemandeParrainage
    {
        if ($demande->entreprise_id !== $this->entrepriseDe($representant)) {
            throw $this->interdit('Cette demande n\'est pas celle de votre entreprise.');
        }
        if ($demande->statut !== StatutParrainage::EnAttente) {
            throw $this->conflit('Seule une demande en attente peut être annulée.');
        }
        $demande->forceFill(['statut' => StatutParrainage::Annulee, 'decidee_le' => now()])->save();
        $this->journal->enregistrer(ActionAudit::AnnulationParrainage, $representant, $demande->projet);

        return $demande;
    }

    /** Acceptation : l'entreprise devient marraine du projet ; les autres demandes en attente sont refusées. */
    public function deciderParrainage(DemandeParrainage $demande, bool $accepte, ?string $motif, Utilisateur $chef): DemandeParrainage
    {
        return DB::transaction(function () use ($demande, $accepte, $motif, $chef): DemandeParrainage {
            $demande = DemandeParrainage::query()->lockForUpdate()->findOrFail($demande->id);
            $projet = Projet::query()->lockForUpdate()->findOrFail($demande->projet_id);
            if ($chef->departementDirigeId() !== $projet->departement_id) {
                throw $this->interdit('Ce projet ne relève pas de votre département.');
            }
            if ($demande->statut !== StatutParrainage::EnAttente) {
                throw $this->conflit('Cette demande a déjà été traitée.');
            }
            if ($accepte && $projet->entreprise_parrain_id !== null) {
                throw $this->conflit('Le projet a déjà une entreprise marraine.');
            }
            if (! $accepte && blank($motif)) {
                throw $this->invalide('Le refus doit être motivé.');
            }
            $demande->forceFill(['statut' => $accepte ? StatutParrainage::Acceptee : StatutParrainage::Refusee, 'motif_refus' => $accepte ? null : $motif,
                'decide_par_id' => $chef->id, 'decidee_le' => now()])->save();
            if ($accepte) {
                $projet->forceFill(['entreprise_parrain_id' => $demande->entreprise_id])->save();
                DemandeParrainage::where('projet_id', $projet->id)->where('statut', StatutParrainage::EnAttente)->whereKeyNot($demande->id)
                    ->update(['statut' => StatutParrainage::Refusee, 'motif_refus' => 'Une autre entreprise parraine déjà ce projet.', 'decide_par_id' => $chef->id, 'decidee_le' => now()]);
            }
            $this->journal->enregistrer(ActionAudit::DecisionParrainage, $chef, $projet, apres: ['decision' => $demande->statut->libelle()]);
            $representants = Utilisateur::whereIn('id', RepresentantEntreprise::where('entreprise_id', $demande->entreprise_id)->pluck('utilisateur_id'))->get();
            Notification::send($representants, new Alerte($accepte ? 'Parrainage accepté' : 'Parrainage refusé',
                '« '.$projet->titre.' » : '.($accepte ? 'votre entreprise est désormais marraine du projet.' : (string) $motif), '/projets-suivis', 'handshake'));

            return $demande;
        });
    }

    public function accorderAcces(Document $document, Utilisateur $chef): AccesDocument
    {
        $projet = $document->projet;
        if ($chef->departementDirigeId() !== $projet->departement_id) {
            throw $this->interdit('Ce projet ne relève pas de votre département.');
        }
        if ($projet->entreprise_parrain_id === null) {
            throw $this->conflit('Le projet n\'a pas d\'entreprise marraine.');
        }
        $acces = AccesDocument::firstOrCreate(['document_id' => $document->id, 'entreprise_id' => $projet->entreprise_parrain_id], ['accorde_par_id' => $chef->id]);
        $this->journal->enregistrer(ActionAudit::AccesDocumentEntreprise, $chef, $document);
        $representants = Utilisateur::whereIn('id', RepresentantEntreprise::where('entreprise_id', $projet->entreprise_parrain_id)->pluck('utilisateur_id'))->get();
        Notification::send($representants, new Alerte('Nouveau livrable accessible', '« '.$document->nom.' » ('.$projet->titre.') est consultable.', '/documents-partages', 'file-stack'));

        return $acces;
    }

    public function retirerAcces(Document $document, Utilisateur $chef): void
    {
        if ($chef->departementDirigeId() !== $document->projet->departement_id) {
            throw $this->interdit('Ce projet ne relève pas de votre département.');
        }
        AccesDocument::where('document_id', $document->id)->delete();
        $this->journal->enregistrer(ActionAudit::RetraitAccesDocument, $chef, $document);
    }

    /**
     * Grille d'évaluation : critères (barème, poids) dont les poids totalisent 100 %. Une grille déjà utilisée n'est plus modifiable.
     *
     * @param  list<array{intitule: string, description?: string|null, bareme: int, poids: float}>  $criteres
     */
    public function enregistrerGrille(?GrilleEvaluation $grille, string $intitule, array $criteres, bool $actif, Utilisateur $admin): GrilleEvaluation
    {
        if (abs(array_sum(array_column($criteres, 'poids')) - 100) > 0.01) {
            throw $this->invalide('La somme des poids des critères doit être égale à 100 %.');
        }

        return DB::transaction(function () use ($grille, $intitule, $criteres, $actif, $admin): GrilleEvaluation {
            if ($grille !== null && Evaluation::where('grille_id', $grille->id)->exists()) {
                throw $this->conflit('Cette grille a déjà servi : créez une nouvelle version.');
            }
            $grille ??= new GrilleEvaluation(['version' => '1']);
            $grille->fill(['intitule' => $intitule, 'actif' => $actif])->save();
            CritereEvaluation::where('grille_id', $grille->id)->delete();
            foreach ($criteres as $i => $c) {
                CritereEvaluation::create(['grille_id' => $grille->id, 'intitule' => $c['intitule'], 'description' => $c['description'] ?? null,
                    'bareme' => $c['bareme'], 'poids' => (string) $c['poids'], 'position' => $i]);
            }
            $this->journal->enregistrer(ActionAudit::EnregistrementGrille, $admin, $grille);

            return $grille;
        });
    }

    /**
     * Évaluation d'un projet parrainé, après la soutenance : notes par critère (≤ barème), note globale sur 20 pondérée.
     *
     * @param  list<array{critere_id: string, note: float, commentaire?: string|null}>  $notes
     */
    public function evaluer(Projet $projet, GrilleEvaluation $grille, array $notes, ?string $commentaire, bool $publier, Utilisateur $representant): Evaluation
    {
        $entreprise = $this->entrepriseDe($representant);
        if (! (new ProjetPolicy)->entrepriseDuProjet($representant, $projet)) {
            throw $this->interdit('Votre entreprise ne suit pas ce projet.');
        }
        if (! in_array($projet->statut, [StatutProjet::Soutenu, StatutProjet::Cloture], true)) {
            throw $this->conflit('Le projet s\'évalue après sa soutenance.');
        }

        return DB::transaction(function () use ($projet, $grille, $notes, $commentaire, $publier, $representant, $entreprise): Evaluation {
            $evaluation = Evaluation::query()->where('projet_id', $projet->id)->where('entreprise_id', $entreprise)->lockForUpdate()->first();
            if ($evaluation?->statut === StatutEvaluation::Publiee) {
                throw $this->conflit('L\'évaluation est déjà publiée.');
            }
            $criteres = $grille->criteres()->get()->keyBy('id');
            if ($criteres->isEmpty() || ! $grille->actif) {
                throw $this->conflit('Cette grille n\'est pas utilisable.');
            }
            $parCritere = collect($notes)->keyBy('critere_id');
            foreach ($parCritere as $id => $n) {
                $critere = $criteres->get((string) $id) ?? throw $this->invalide('Une note vise un critère d\'une autre grille.');
                if ((float) $n['note'] < 0 || (float) $n['note'] > $critere->bareme) {
                    throw $this->invalide('La note de « '.$critere->intitule.' » doit être comprise entre 0 et '.$critere->bareme.'.');
                }
            }
            if ($publier && $parCritere->count() !== $criteres->count()) {
                throw $this->invalide('Notez chaque critère avant de publier l\'évaluation.');
            }
            $evaluation ??= new Evaluation(['projet_id' => $projet->id, 'entreprise_id' => $entreprise]);
            $globale = $parCritere->count() === $criteres->count()
                ? round($criteres->sum(fn (CritereEvaluation $c): float => ((float) $parCritere->get($c->id)['note'] / $c->bareme) * (float) $c->poids) / 100 * 20, 2)
                : null;
            $evaluation->fill(['grille_id' => $grille->id, 'evaluateur_id' => $representant->id, 'commentaire' => $commentaire, 'note_globale' => $globale === null ? null : (string) $globale,
                'statut' => $publier ? StatutEvaluation::Publiee : StatutEvaluation::Brouillon, 'publiee_le' => $publier ? now() : null])->save();
            NoteCritere::where('evaluation_id', $evaluation->id)->delete();
            foreach ($parCritere as $id => $n) {
                NoteCritere::create(['evaluation_id' => $evaluation->id, 'critere_id' => (string) $id, 'note' => (string) $n['note'], 'commentaire' => $n['commentaire'] ?? null]);
            }
            $this->journal->enregistrer(ActionAudit::EvaluationProjet, $representant, $projet, apres: ['statut' => $evaluation->statut->libelle(), 'note' => $globale]);
            if ($publier) {
                $destinataires = Utilisateur::whereIn('id', $projet->equipe->membres->pluck('etudiant_id')->merge($projet->sujet->encadrements->pluck('enseignant_id')))->get();
                Notification::send($destinataires, new Alerte('Évaluation de l\'entreprise', 'L\'entreprise marraine a évalué « '.$projet->titre.' » : '.number_format($globale ?? 0, 2, ',', ' ').' / 20.', '/projets/'.$projet->id, 'award'));
            }

            return $evaluation;
        });
    }

    /** Document utile à l'exécution du projet (spécifications, jeux de données, guides) déposé par l'entreprise. */
    public function deposerRessource(Projet $projet, UploadedFile $fichier, Utilisateur $representant): Document
    {
        if (! (new ProjetPolicy)->entrepriseDuProjet($representant, $projet)) {
            throw $this->interdit('Votre entreprise ne suit pas ce projet.');
        }
        $document = app(GestionSuivi::class)->deposerDocument($projet, TypeDocument::RessourceEntreprise, $fichier, $representant);
        $destinataires = Utilisateur::whereIn('id', $projet->equipe->membres->pluck('etudiant_id')->merge($projet->sujet->encadrements->pluck('enseignant_id')))->get();
        Notification::send($destinataires, new Alerte('Document de l\'entreprise', 'L\'entreprise a partagé « '.$document->nom.' » pour « '.$projet->titre.' ».', '/projets/'.$projet->id, 'file-stack'));

        return $document;
    }

    /** Documents déposés par un représentant de l'entreprise. */
    public static function deposeParEntreprise(Document $document, string $entrepriseId): bool
    {
        return $document->depose_par_id !== null && RepresentantEntreprise::where('utilisateur_id', $document->depose_par_id)->where('entreprise_id', $entrepriseId)->exists();
    }

    /** L'entreprise lit un livrable seulement si le chef de département lui en a ouvert l'accès. */
    public static function peutLire(Utilisateur $utilisateur, Document $document): bool
    {
        $entreprise = RepresentantEntreprise::where('utilisateur_id', $utilisateur->id)->value('entreprise_id');

        return is_string($entreprise) && (AccesDocument::where('document_id', $document->id)->where('entreprise_id', $entreprise)->exists()
            || self::deposeParEntreprise($document, $entreprise));
    }
}

<?php

namespace App\Actions\Suivi;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Enums\FormeRencontre;
use App\Enums\Satisfaction;
use App\Enums\StatutCompteRendu;
use App\Enums\StatutRencontre;
use App\Enums\TypeProfil;
use App\Exceptions\ApiException;
use App\Models\CompteRendu;
use App\Models\Encadrement;
use App\Models\ParticipantRencontre;
use App\Models\Projet;
use App\Models\Rencontre;
use App\Models\Utilisateur;
use App\Models\VersionCompteRendu;
use App\Notifications\Alerte;
use App\Services\JournalAuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Rencontres équipe–encadrant et comptes rendus (cycle de la v1) :
 * planifiée → reportée/annulée → terminée ; le compte rendu est rédigé par l'équipe,
 * soumis, puis approuvé ou renvoyé pour modification par l'encadrant, chaque version étant conservée.
 */
class GestionRencontres
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * @param  array{enseignant_id?: string|null, objet: string, forme: string, lieu?: string|null, date_prevue: string}  $donnees
     */
    public function planifier(Projet $projet, array $donnees, Utilisateur $auteur): Rencontre
    {
        $enseignantId = $auteur->type_profil === TypeProfil::Enseignant ? $auteur->id : ($donnees['enseignant_id'] ?? null);
        $encadrants = Encadrement::where('sujet_id', $projet->sujet_id)->pluck('enseignant_id')->all();
        if ($enseignantId === null && count($encadrants) === 1) {
            $enseignantId = $encadrants[0];
        }
        if ($enseignantId === null || ! in_array($enseignantId, $encadrants, true)) {
            throw new ApiException('Choisissez un encadrant du projet.', CodeErreur::Validation, 422, ['errors' => ['enseignant_id' => ['Choisissez un encadrant du projet.']]]);
        }
        $date = Carbon::parse($donnees['date_prevue']);
        if ($date->isPast()) {
            throw new ApiException('La date de la rencontre doit être à venir.', CodeErreur::Validation, 422, ['errors' => ['date_prevue' => ['La date de la rencontre doit être à venir.']]]);
        }

        $rencontre = DB::transaction(function () use ($projet, $donnees, $auteur, $enseignantId, $date): Rencontre {
            $rencontre = Rencontre::create([
                'projet_id' => $projet->id,
                'enseignant_id' => $enseignantId,
                'demandee_par_id' => $auteur->id,
                'objet' => $donnees['objet'],
                'forme' => FormeRencontre::from($donnees['forme']),
                'lieu' => $donnees['lieu'] ?? null,
                'date_initiale' => $date,
                'date_prevue' => $date,
                'statut' => StatutRencontre::Planifiee,
            ]);
            foreach ($projet->equipe->membres as $membre) {
                ParticipantRencontre::create(['rencontre_id' => $rencontre->id, 'etudiant_id' => $membre->etudiant_id]);
            }
            $this->journal->enregistrer(ActionAudit::PlanificationRencontre, $auteur, $rencontre, apres: ['date' => $date->format('d/m/Y H:i')]);

            return $rencontre;
        });

        $this->prevenir($rencontre, $auteur, 'Rencontre planifiée', 'Rencontre « '.$rencontre->objet.' » prévue le '.$date->format('d/m/Y à H:i').'.');

        return $rencontre;
    }

    public function reporter(Rencontre $rencontre, string $date, string $motif, Utilisateur $auteur): Rencontre
    {
        $this->verifierOuverte($rencontre);
        $nouvelle = Carbon::parse($date);
        if ($nouvelle->isPast()) {
            throw new ApiException('La nouvelle date doit être à venir.', CodeErreur::Validation, 422);
        }
        $avant = $rencontre->date_prevue->format('d/m/Y H:i');
        $rencontre->forceFill(['date_prevue' => $nouvelle, 'statut' => StatutRencontre::Reportee, 'motif_report' => $motif])->save();
        $this->journal->enregistrer(ActionAudit::ReportRencontre, $auteur, $rencontre, avant: ['date' => $avant], apres: ['date' => $nouvelle->format('d/m/Y H:i'), 'motif' => $motif]);
        $this->prevenir($rencontre, $auteur, 'Rencontre reportée', 'La rencontre « '.$rencontre->objet.' » est reportée au '.$nouvelle->format('d/m/Y à H:i').' : '.$motif);

        return $rencontre;
    }

    public function annuler(Rencontre $rencontre, string $motif, Utilisateur $auteur): Rencontre
    {
        $this->verifierOuverte($rencontre);
        $rencontre->forceFill(['statut' => StatutRencontre::Annulee, 'motif_annulation' => $motif])->save();
        $this->journal->enregistrer(ActionAudit::AnnulationRencontre, $auteur, $rencontre, apres: ['motif' => $motif]);
        $this->prevenir($rencontre, $auteur, 'Rencontre annulée', 'La rencontre « '.$rencontre->objet.' » est annulée : '.$motif);

        return $rencontre;
    }

    /**
     * @param  array<string, bool>  $presences  identifiant de l'étudiant => présent
     */
    public function terminer(Rencontre $rencontre, array $presences, Utilisateur $enseignant): Rencontre
    {
        $this->verifierOuverte($rencontre);
        DB::transaction(function () use ($rencontre, $presences, $enseignant): void {
            foreach ($rencontre->participants as $participant) {
                $participant->forceFill(['present' => (bool) ($presences[$participant->etudiant_id] ?? false)])->save();
            }
            $rencontre->forceFill(['statut' => StatutRencontre::Terminee, 'date_effective' => now()])->save();
            $this->journal->enregistrer(ActionAudit::ClotureRencontre, $enseignant, $rencontre);
        });
        $this->prevenir($rencontre, $enseignant, 'Compte rendu attendu', 'La rencontre « '.$rencontre->objet.' » est terminée : rédigez son compte rendu.');

        return $rencontre;
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function enregistrerCompteRendu(Rencontre $rencontre, array $donnees, Utilisateur $etudiant): CompteRendu
    {
        if ($rencontre->statut !== StatutRencontre::Terminee) {
            throw $this->conflit('Le compte rendu se rédige une fois la rencontre terminée.');
        }
        $compteRendu = $rencontre->compteRendu;
        if ($compteRendu !== null && ! in_array($compteRendu->statut, [StatutCompteRendu::Brouillon, StatutCompteRendu::ModificationDemandee], true)) {
            throw $this->conflit('Ce compte rendu est '.mb_strtolower($compteRendu->statut->libelle()).' : il ne peut plus être modifié.');
        }
        $champs = array_intersect_key($donnees, array_flip(CompteRendu::CHAMPS));
        if (isset($champs['etat_satisfaction'])) {
            $champs['etat_satisfaction'] = Satisfaction::from((string) $champs['etat_satisfaction']);
        }

        if ($compteRendu === null) {
            return CompteRendu::create([...$champs, 'rencontre_id' => $rencontre->id, 'statut' => StatutCompteRendu::Brouillon, 'redacteur_id' => $etudiant->id, 'grandes_lignes' => $champs['grandes_lignes'] ?? '']);
        }
        $compteRendu->fill($champs);
        $compteRendu->redacteur_id = $etudiant->id;
        $compteRendu->save();

        return $compteRendu;
    }

    public function soumettreCompteRendu(Rencontre $rencontre, Utilisateur $etudiant): CompteRendu
    {
        $compteRendu = $rencontre->compteRendu ?? throw $this->conflit('Enregistrez le compte rendu avant de le soumettre.');
        if (! in_array($compteRendu->statut, [StatutCompteRendu::Brouillon, StatutCompteRendu::ModificationDemandee], true)) {
            throw $this->conflit('Ce compte rendu a déjà été soumis.');
        }
        if (trim($compteRendu->grandes_lignes) === '') {
            throw new ApiException('Les grandes lignes sont requises.', CodeErreur::Validation, 422, ['errors' => ['grandes_lignes' => ['Résumez les grandes lignes de la rencontre.']]]);
        }

        DB::transaction(function () use ($compteRendu, $etudiant, $rencontre): void {
            $version = (int) $compteRendu->versions()->max('version') + 1;
            VersionCompteRendu::create([
                'compte_rendu_id' => $compteRendu->id,
                'version' => $version,
                'contenu' => $compteRendu->only(CompteRendu::CHAMPS) + ['etat_satisfaction' => $compteRendu->etat_satisfaction?->value],
                'redacteur_id' => $etudiant->id,
                'soumis_le' => now(),
            ]);
            $compteRendu->forceFill(['statut' => StatutCompteRendu::Soumis, 'revision' => $version])->save();
            $this->journal->enregistrer(ActionAudit::SoumissionCompteRendu, $etudiant, $rencontre, apres: ['version' => $version]);
        });
        $rencontre->enseignant->notify(new Alerte('Compte rendu à examiner', 'L\'équipe « '.$rencontre->projet->equipe->nom.' » a soumis le compte rendu de « '.$rencontre->objet.' ».', '/reunions', 'calendar-check', 'action'));

        return $compteRendu;
    }

    public function examinerCompteRendu(Rencontre $rencontre, bool $approuve, ?string $commentaire, Utilisateur $enseignant): CompteRendu
    {
        $compteRendu = $rencontre->compteRendu ?? throw $this->conflit('Aucun compte rendu à examiner.');
        if ($compteRendu->statut !== StatutCompteRendu::Soumis) {
            throw $this->conflit('Seul un compte rendu soumis peut être examiné.');
        }
        $decision = $approuve ? StatutCompteRendu::Approuve : StatutCompteRendu::ModificationDemandee;

        DB::transaction(function () use ($compteRendu, $decision, $commentaire, $enseignant, $rencontre): void {
            $version = $compteRendu->versions()->first();
            $version?->forceFill(['decision' => $decision->value, 'commentaire_enseignant' => $commentaire, 'examinateur_id' => $enseignant->id, 'examine_le' => now()])->save();
            $compteRendu->forceFill(['statut' => $decision, 'commentaire_enseignant' => $commentaire])->save();
            $this->journal->enregistrer(ActionAudit::ExamenCompteRendu, $enseignant, $rencontre, apres: ['decision' => $decision->libelle()]);
        });
        $etudiants = Utilisateur::whereIn('id', $rencontre->participants->pluck('etudiant_id'))->get();
        Notification::send($etudiants, new Alerte(
            $approuve ? 'Compte rendu approuvé' : 'Compte rendu à reprendre',
            $approuve ? 'Le compte rendu de « '.$rencontre->objet.' » est approuvé.' : 'L\'encadrant demande des modifications : '.$commentaire,
            '/reunions', 'calendar-check', $approuve ? 'information' : 'action',
        ));

        return $compteRendu;
    }

    private function verifierOuverte(Rencontre $rencontre): void
    {
        if (! in_array($rencontre->statut, [StatutRencontre::Planifiee, StatutRencontre::Reportee], true)) {
            throw $this->conflit('Cette rencontre est '.mb_strtolower($rencontre->statut->libelle()).'.');
        }
    }

    /** Prévient l'autre partie : l'encadrant si l'équipe agit, l'équipe si l'encadrant agit. */
    private function prevenir(Rencontre $rencontre, Utilisateur $auteur, string $titre, string $message): void
    {
        $destinataires = $auteur->id === $rencontre->enseignant_id
            ? Utilisateur::whereIn('id', $rencontre->participants()->pluck('etudiant_id'))->get()
            : collect([$rencontre->enseignant]);
        Notification::send($destinataires, new Alerte($titre, $message, '/reunions', 'calendar-clock'));
    }

    private function conflit(string $message): ApiException
    {
        return new ApiException($message, CodeErreur::Conflit, 409);
    }
}

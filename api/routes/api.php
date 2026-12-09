<?php

use App\Http\Controllers\Api\V1\Admin\AnneeAcademiqueController;
use App\Http\Controllers\Api\V1\Admin\ClasseController;
use App\Http\Controllers\Api\V1\Admin\CompteController;
use App\Http\Controllers\Api\V1\Admin\DepartementController;
use App\Http\Controllers\Api\V1\Admin\EtablissementController;
use App\Http\Controllers\Api\V1\Admin\FiliereController;
use App\Http\Controllers\Api\V1\Admin\InstitutController;
use App\Http\Controllers\Api\V1\Admin\JournalAuditController;
use App\Http\Controllers\Api\V1\Admin\LaboratoireController;
use App\Http\Controllers\Api\V1\Admin\ListeOfficielleController;
use App\Http\Controllers\Api\V1\Admin\TableauDeBordController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DemandeEntrepriseController;
use App\Http\Controllers\Api\V1\EquipeController;
use App\Http\Controllers\Api\V1\InscriptionController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\MoiController;
use App\Http\Controllers\Api\V1\MotDePasseController;
use App\Http\Controllers\Api\V1\MotDePasseParDefautController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ProjetController;
use App\Http\Controllers\Api\V1\ReferenceController;
use App\Http\Controllers\Api\V1\RencontreController;
use App\Http\Controllers\Api\V1\SuiviController;
use App\Http\Controllers\Api\V1\SujetController;
use App\Http\Controllers\Api\V1\VerificationEmailController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->group(function (): void {
    // Routes publiques d'authentification et d'inscription (limitées en débit).
    Route::middleware('throttle:auth')->group(function (): void {
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
        Route::post('auth/forgot-password', [MotDePasseController::class, 'oublie'])->name('auth.forgot-password');
        Route::post('auth/reset-password', [MotDePasseController::class, 'reinitialiser'])->name('auth.reset-password');
        Route::post('auth/email/resend', [VerificationEmailController::class, 'renvoyer'])->name('auth.email.resend');
        Route::post('auth/register', [InscriptionController::class, 'etudiant'])->name('auth.register');
        Route::post('auth/register-company', [InscriptionController::class, 'entreprise'])->name('auth.register-company');
    });

    Route::get('auth/verify-email/{id}/{hash}', [VerificationEmailController::class, 'confirmer'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('auth.verify-email');

    // Informations publiques : identité de l'établissement, départements (formulaire entreprise).
    Route::get('etablissement', [EtablissementController::class, 'show'])->name('etablissement.show');
    Route::get('etablissement/logo', [EtablissementController::class, 'logo'])->name('etablissement.logo');
    Route::get('references/departements', [ReferenceController::class, 'departements'])->name('references.departements');

    // Routes authentifiées (cookie de session Sanctum).
    Route::middleware(['auth:sanctum', 'password.changed'])->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('me', [MoiController::class, 'show'])->name('me');
        Route::put('me/password', [MotDePasseController::class, 'changer'])->name('me.password');
        Route::get('me/mot-de-passe-par-defaut', [MotDePasseParDefautController::class, 'show'])->name('me.default-password.show');
        Route::put('me/mot-de-passe-par-defaut', [MotDePasseParDefautController::class, 'update'])->name('me.default-password.update');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('notifications/compteur', [NotificationController::class, 'compteur'])->name('notifications.compteur');
        Route::post('notifications/tout-lire', [NotificationController::class, 'toutMarquerLu'])->name('notifications.tout-lire');
        Route::patch('notifications/{notification}/lue', [NotificationController::class, 'marquerLue'])->whereUuid('notification')->name('notifications.lue');

        // Tableau de bord personnel.
        Route::get('me/tableau-de-bord', App\Http\Controllers\Api\V1\TableauDeBordController::class)->name('me.tableau-de-bord');

        // Équipes (étudiants) : le chef d'équipe agit au nom de l'équipe.
        Route::get('equipes', [EquipeController::class, 'mesEquipes'])->name('equipes.index');
        Route::post('equipes', [EquipeController::class, 'store'])->name('equipes.store');
        Route::get('equipes/departement', [EquipeController::class, 'departement'])->name('equipes.departement');
        Route::get('equipes/{equipe}', [EquipeController::class, 'show'])->whereUuid('equipe')->name('equipes.show');
        Route::patch('equipes/{equipe}', [EquipeController::class, 'update'])->whereUuid('equipe')->name('equipes.update');
        Route::delete('equipes/{equipe}', [EquipeController::class, 'destroy'])->whereUuid('equipe')->name('equipes.destroy');
        Route::put('equipes/{equipe}/chef', [EquipeController::class, 'designerChef'])->whereUuid('equipe')->name('equipes.chef');
        Route::get('equipes/{equipe}/invitables', [EquipeController::class, 'invitables'])->whereUuid('equipe')->name('equipes.invitables');
        Route::post('equipes/{equipe}/invitations', [EquipeController::class, 'inviter'])->whereUuid('equipe')->name('equipes.inviter');
        Route::delete('equipes/{equipe}/invitations/{membre}', [EquipeController::class, 'annulerInvitation'])->whereUuid(['equipe', 'membre'])->name('equipes.invitations.annuler');
        Route::delete('equipes/{equipe}/membres/{membre}', [EquipeController::class, 'retirer'])->whereUuid(['equipe', 'membre'])->name('equipes.membres.retirer');
        Route::post('equipes/{equipe}/quitter', [EquipeController::class, 'quitter'])->whereUuid('equipe')->name('equipes.quitter');
        Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index');
        Route::post('invitations/{membre}/reponse', [InvitationController::class, 'repondre'])->whereUuid('membre')->name('invitations.reponse');

        // Sujets : fiche au format officiel, évaluation par le département, choix par les équipes.
        Route::get('sujets', [SujetController::class, 'index'])->name('sujets.index');
        Route::post('sujets', [SujetController::class, 'store'])->name('sujets.store');
        Route::get('sujets/{sujet}', [SujetController::class, 'show'])->whereUuid('sujet')->name('sujets.show');
        Route::patch('sujets/{sujet}', [SujetController::class, 'update'])->whereUuid('sujet')->name('sujets.update');
        Route::delete('sujets/{sujet}', [SujetController::class, 'destroy'])->whereUuid('sujet')->name('sujets.destroy');
        Route::post('sujets/{sujet}/soumettre', [SujetController::class, 'soumettre'])->whereUuid('sujet')->name('sujets.soumettre');
        Route::get('sujets/{sujet}/historique', [SujetController::class, 'historique'])->whereUuid('sujet')->name('sujets.historique');
        Route::get('sujets/{sujet}/export/{format}', [SujetController::class, 'exporter'])->whereUuid('sujet')->whereIn('format', ['pdf', 'docx'])->name('sujets.export');
        Route::post('sujets/{sujet}/choisir', [SujetController::class, 'choisir'])->whereUuid('sujet')->name('sujets.choisir');
        Route::post('sujets/{sujet}/evaluation', [SujetController::class, 'ouvrirEvaluation'])->whereUuid('sujet')->name('sujets.evaluation');
        Route::post('sujets/{sujet}/avis', [SujetController::class, 'avis'])->whereUuid('sujet')->name('sujets.avis');
        Route::post('sujets/{sujet}/decision', [SujetController::class, 'decision'])->whereUuid('sujet')->name('sujets.decision');
        Route::post('sujets/{sujet}/affectation-exceptionnelle', [SujetController::class, 'affectationExceptionnelle'])->whereUuid('sujet')->name('sujets.affectation');
        Route::post('sujets/{sujet}/encadrement', [SujetController::class, 'encadrer'])->whereUuid('sujet')->name('sujets.encadrement');
        Route::delete('sujets/{sujet}/encadrement', [SujetController::class, 'retirerEncadrement'])->whereUuid('sujet')->name('sujets.encadrement.retirer');
        Route::put('sujets/{sujet}/encadrants', [SujetController::class, 'designerEncadrant'])->whereUuid('sujet')->name('sujets.encadrants');

        // Projets.
        Route::get('projets', [ProjetController::class, 'index'])->name('projets.index');
        Route::get('projets/anterieurs', [ProjetController::class, 'anterieurs'])->name('projets.anterieurs');
        Route::get('projets/{projet}', [ProjetController::class, 'show'])->whereUuid('projet')->name('projets.show');

        // Suivi de projet : échéances, soutenances, rencontres, documents, passation, base de connaissances.
        Route::get('echeances', [SuiviController::class, 'echeances'])->name('echeances.index');
        Route::put('echeances', [SuiviController::class, 'fixerEcheance'])->name('echeances.fixer');
        Route::delete('echeances/{echeance}', [SuiviController::class, 'supprimerEcheance'])->whereUuid('echeance')->name('echeances.supprimer');
        Route::get('soutenances', [SuiviController::class, 'soutenances'])->name('soutenances.index');
        Route::post('projets/{projet}/soutenance', [SuiviController::class, 'planifierSoutenance'])->whereUuid('projet')->name('soutenances.planifier');
        Route::post('soutenances/{soutenance}/annuler', [SuiviController::class, 'annulerSoutenance'])->whereUuid('soutenance')->name('soutenances.annuler');
        Route::post('soutenances/{soutenance}/resultat', [SuiviController::class, 'resultatSoutenance'])->whereUuid('soutenance')->name('soutenances.resultat');
        Route::get('rencontres', [RencontreController::class, 'index'])->name('rencontres.index');
        Route::post('rencontres', [RencontreController::class, 'store'])->name('rencontres.store');
        Route::patch('rencontres/{rencontre}/report', [RencontreController::class, 'reporter'])->whereUuid('rencontre')->name('rencontres.reporter');
        Route::post('rencontres/{rencontre}/annuler', [RencontreController::class, 'annuler'])->whereUuid('rencontre')->name('rencontres.annuler');
        Route::post('rencontres/{rencontre}/terminer', [RencontreController::class, 'terminer'])->whereUuid('rencontre')->name('rencontres.terminer');
        Route::put('rencontres/{rencontre}/compte-rendu', [RencontreController::class, 'enregistrerCompteRendu'])->whereUuid('rencontre')->name('rencontres.cr.enregistrer');
        Route::post('rencontres/{rencontre}/compte-rendu/soumettre', [RencontreController::class, 'soumettreCompteRendu'])->whereUuid('rencontre')->name('rencontres.cr.soumettre');
        Route::post('rencontres/{rencontre}/compte-rendu/examen', [RencontreController::class, 'examinerCompteRendu'])->whereUuid('rencontre')->name('rencontres.cr.examen');
        Route::get('projets/{projet}/documents', [SuiviController::class, 'documents'])->whereUuid('projet')->name('documents.index');
        Route::post('projets/{projet}/documents', [SuiviController::class, 'deposer'])->whereUuid('projet')->name('documents.deposer');
        Route::get('documents/{document}/telechargement', [SuiviController::class, 'telecharger'])->whereUuid('document')->name('documents.telecharger');
        Route::delete('documents/{document}', [SuiviController::class, 'supprimerDocument'])->whereUuid('document')->name('documents.supprimer');
        Route::post('documents/{document}/avis', [SuiviController::class, 'avisDocument'])->whereUuid('document')->name('documents.avis');
        Route::get('rapports', [SuiviController::class, 'rapportsAEncadrer'])->name('rapports.index');
        Route::get('projets/{projet}/passation', [SuiviController::class, 'passation'])->whereUuid('projet')->name('passation.show');
        Route::put('projets/{projet}/passation', [SuiviController::class, 'deposerPassation'])->whereUuid('projet')->name('passation.deposer');
        Route::post('projets/{projet}/passation/confirmation', [SuiviController::class, 'confirmerPrototype'])->whereUuid('projet')->name('passation.confirmer');
        Route::post('projets/{projet}/publication', [SuiviController::class, 'publier'])->whereUuid('projet')->name('projets.publier');
        Route::post('projets/{projet}/signalements', [SuiviController::class, 'signaler'])->whereUuid('projet')->name('signalements.creer');
        Route::get('signalements', [SuiviController::class, 'signalements'])->name('signalements.index');
        Route::post('signalements/{signalement}/traitement', [SuiviController::class, 'traiterSignalement'])->whereUuid('signalement')->name('signalements.traiter');

        Route::get('references/instituts', [ReferenceController::class, 'instituts'])->name('references.instituts');
        Route::get('references/filieres', [ReferenceController::class, 'filieres'])->name('references.filieres');
        Route::get('references/classes', [ReferenceController::class, 'classes'])->name('references.classes');
        Route::get('references/laboratoires', [ReferenceController::class, 'laboratoires'])->name('references.laboratoires');
        Route::get('references/enseignants', [ReferenceController::class, 'enseignants'])->name('references.enseignants');

        // Demandes de compte entreprise : chef du département concerné ou administration.
        Route::get('demandes-entreprises', [DemandeEntrepriseController::class, 'index'])->name('demandes-entreprises.index');
        Route::post('demandes-entreprises/{demande}/valider', [DemandeEntrepriseController::class, 'valider'])->whereUuid('demande')->name('demandes-entreprises.valider');
        Route::post('demandes-entreprises/{demande}/refuser', [DemandeEntrepriseController::class, 'refuser'])->whereUuid('demande')->name('demandes-entreprises.refuser');

        // Administration.
        Route::prefix('admin')->name('admin.')->middleware('can:administrer')->group(function (): void {
            Route::get('tableau-de-bord', TableauDeBordController::class)->name('tableau-de-bord');

            Route::put('etablissement', [EtablissementController::class, 'update'])->name('etablissement.update');
            Route::post('etablissement/logo', [EtablissementController::class, 'televerserLogo'])->name('etablissement.logo');

            Route::apiResource('instituts', InstitutController::class)->except('show');
            Route::apiResource('departements', DepartementController::class)->except('show');
            Route::put('departements/{departement}/regles', [DepartementController::class, 'regles'])->name('departements.regles');
            Route::put('departements/{departement}/chef', [DepartementController::class, 'designerChef'])->name('departements.chef');
            Route::apiResource('filieres', FiliereController::class)->except('show');
            Route::apiResource('classes', ClasseController::class)->except('show')->parameters(['classes' => 'classe']);
            Route::apiResource('laboratoires', LaboratoireController::class)->except('show');
            Route::put('laboratoires/{laboratoire}/responsables', [LaboratoireController::class, 'affecterResponsables'])->name('laboratoires.responsables');
            Route::apiResource('annees-academiques', AnneeAcademiqueController::class)->except('show')->parameters(['annees-academiques' => 'annee']);
            Route::post('annees-academiques/{annee}/ouvrir', [AnneeAcademiqueController::class, 'ouvrir'])->name('annees-academiques.ouvrir');
            Route::post('annees-academiques/{annee}/cloturer', [AnneeAcademiqueController::class, 'cloturer'])->name('annees-academiques.cloturer');

            Route::get('etudiants-autorises/modeles/{format}', [ListeOfficielleController::class, 'modele'])->name('etudiants-autorises.modele');
            Route::post('etudiants-autorises/imports', [ListeOfficielleController::class, 'analyser'])->name('etudiants-autorises.imports.analyser');
            Route::post('etudiants-autorises/imports/{import}/confirmer', [ListeOfficielleController::class, 'confirmer'])->name('etudiants-autorises.imports.confirmer');
            Route::delete('etudiants-autorises/imports/{import}', [ListeOfficielleController::class, 'annuler'])->name('etudiants-autorises.imports.annuler');
            Route::apiResource('etudiants-autorises', ListeOfficielleController::class)->except('show')->parameters(['etudiants-autorises' => 'etudiantAutorise']);

            Route::get('comptes/compteurs', [CompteController::class, 'compteurs'])->name('comptes.compteurs');
            Route::apiResource('comptes', CompteController::class)->parameters(['comptes' => 'compte']);
            Route::patch('comptes/{compte}/statut', [CompteController::class, 'statut'])->name('comptes.statut');
            Route::post('comptes/{compte}/invitation', [CompteController::class, 'renvoyerInvitation'])->name('comptes.invitation');

            Route::get('references/personnes', [ReferenceController::class, 'personnes'])->name('references.personnes');

            Route::get('journal-audit', [JournalAuditController::class, 'index'])->name('journal-audit.index');
            Route::get('journal-audit/filtres', [JournalAuditController::class, 'filtres'])->name('journal-audit.filtres');
            Route::get('journal-audit/export', [JournalAuditController::class, 'exporter'])->name('journal-audit.export');
        });
    });
});

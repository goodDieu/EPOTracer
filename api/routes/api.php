<?php

use App\Http\Controllers\Api\V1\AchatController;
use App\Http\Controllers\Api\V1\Admin\AnneeAcademiqueController;
use App\Http\Controllers\Api\V1\Admin\ClasseController;
use App\Http\Controllers\Api\V1\Admin\CompteController;
use App\Http\Controllers\Api\V1\Admin\CourrielController;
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
use App\Http\Controllers\Api\V1\DepartementChefController;
use App\Http\Controllers\Api\V1\EntrepriseController;
use App\Http\Controllers\Api\V1\EquipeController;
use App\Http\Controllers\Api\V1\InscriptionController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\MoiController;
use App\Http\Controllers\Api\V1\MotDePasseController;
use App\Http\Controllers\Api\V1\MotDePasseParDefautController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PreferencesController;
use App\Http\Controllers\Api\V1\ProjetArchiveController;
use App\Http\Controllers\Api\V1\ProjetController;
use App\Http\Controllers\Api\V1\RapportController;
use App\Http\Controllers\Api\V1\ReferenceController;
use App\Http\Controllers\Api\V1\RemiseController;
use App\Http\Controllers\Api\V1\RencontreController;
use App\Http\Controllers\Api\V1\ReservationController;
use App\Http\Controllers\Api\V1\SessionsController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Api\V1\SuiviController;
use App\Http\Controllers\Api\V1\SujetController;
use App\Http\Controllers\Api\V1\TravailLaboratoireController;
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
    // Filières et classes : listes en cascade du formulaire d'inscription étudiant.
    Route::get('references/filieres', [ReferenceController::class, 'filieres'])->name('references.filieres');
    Route::get('references/classes', [ReferenceController::class, 'classes'])->name('references.classes');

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
        Route::patch('me', [MoiController::class, 'update'])->name('me.update');
        Route::get('departement', [DepartementChefController::class, 'show'])->name('departement.show');
        Route::put('departement/regles', [DepartementChefController::class, 'regles'])->name('departement.regles');
        Route::get('departement/filieres', [DepartementChefController::class, 'filieres'])->name('departement.filieres');
        Route::post('departement/filieres', [DepartementChefController::class, 'enregistrerFiliere'])->name('departement.filieres.store');
        Route::patch('departement/filieres/{filiere}', [DepartementChefController::class, 'enregistrerFiliere'])->whereUuid('filiere')->name('departement.filieres.update');
        Route::delete('departement/filieres/{filiere}', [DepartementChefController::class, 'supprimerFiliere'])->whereUuid('filiere')->name('departement.filieres.destroy');
        Route::get('departement/classes', [DepartementChefController::class, 'classes'])->name('departement.classes');
        Route::post('departement/classes', [DepartementChefController::class, 'enregistrerClasse'])->name('departement.classes.store');
        Route::patch('departement/classes/{classe}', [DepartementChefController::class, 'enregistrerClasse'])->whereUuid('classe')->name('departement.classes.update');
        Route::delete('departement/classes/{classe}', [DepartementChefController::class, 'supprimerClasse'])->whereUuid('classe')->name('departement.classes.destroy');
        Route::get('me/preferences', [PreferencesController::class, 'show'])->name('me.preferences.show');
        Route::put('me/preferences', [PreferencesController::class, 'update'])->name('me.preferences.update');
        Route::get('me/sessions', [SessionsController::class, 'index'])->name('me.sessions.index');
        Route::delete('me/sessions', [SessionsController::class, 'destroyAutres'])->name('me.sessions.autres');
        Route::delete('me/sessions/{empreinte}', [SessionsController::class, 'destroy'])->where('empreinte', '[a-f0-9]{64}')->name('me.sessions.destroy');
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
        Route::get('sujets/similaires', [SujetController::class, 'similaires'])->middleware('throttle:60,1')->name('sujets.similaires');
        Route::get('sujets/{sujet}/similaires', [SujetController::class, 'similairesDuSujet'])->whereUuid('sujet')->name('sujets.similaires.sujet');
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

        // Projets antérieurs : base de connaissances commune, archives, import et ressources.
        Route::get('base-connaissances', [ProjetArchiveController::class, 'base'])->name('base-connaissances');
        Route::get('projets-archives/modeles/{format}', [ProjetArchiveController::class, 'modele'])->name('projets-archives.modele');
        Route::post('projets-archives/imports', [ProjetArchiveController::class, 'analyserImport'])->middleware('throttle:20,1')->name('projets-archives.imports.analyser');
        Route::post('projets-archives/imports/{jeton}/confirmer', [ProjetArchiveController::class, 'confirmerImport'])->whereUuid('jeton')->name('projets-archives.imports.confirmer');
        Route::post('projets-archives/{supprimee}/restaurer', [ProjetArchiveController::class, 'restaurer'])->whereUuid('supprimee')->name('projets-archives.restaurer');
        Route::post('projets-archives/{archive}/publication', [ProjetArchiveController::class, 'publication'])->whereUuid('archive')->name('projets-archives.publication');
        Route::post('projets-archives/{archive}/ressources', [ProjetArchiveController::class, 'ajouterRessource'])->whereUuid('archive')->name('projets-archives.ressources');
        Route::apiResource('projets-archives', ProjetArchiveController::class)->parameters(['projets-archives' => 'archive'])->whereUuid('archive');
        Route::get('projets/{projet}/ressources', [ProjetArchiveController::class, 'ressourcesProjet'])->whereUuid('projet')->name('projets.ressources');
        Route::post('projets/{projet}/ressources', [ProjetArchiveController::class, 'ajouterRessourceProjet'])->whereUuid('projet')->name('projets.ressources.store');
        Route::put('projets/{projet}/complement', [ProjetArchiveController::class, 'completerProjet'])->whereUuid('projet')->name('projets.complement');
        Route::delete('ressources-projets/{ressource}', [ProjetArchiveController::class, 'supprimerRessource'])->whereUuid('ressource')->name('ressources-projets.destroy');
        Route::get('ressources-projets/{ressource}/telechargement', [ProjetArchiveController::class, 'telechargerRessource'])->whereUuid('ressource')->name('ressources-projets.telechargement');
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
        Route::delete('rencontres/{rencontre}/compte-rendu', [RencontreController::class, 'supprimerCompteRendu'])->whereUuid('rencontre')->name('rencontres.cr.supprimer');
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

        // Stock et catalogue (lecture), laboratoire (écriture).
        Route::get('stock/categories', [StockController::class, 'categories'])->name('stock.categories');
        Route::get('stock/catalogue', [StockController::class, 'catalogue'])->name('stock.catalogue');
        Route::get('projets/{projet}/stock-disponible', [StockController::class, 'disponible'])->whereUuid('projet')->name('stock.disponible');
        Route::get('stock/composants/identifiant/{identifiant}', [StockController::class, 'parIdentifiant'])->where('identifiant', '[A-Za-z0-9._-]{1,50}')->name('stock.composants.identifiant');
        Route::get('projets/{projet}/materiel-similaire', [StockController::class, 'similaire'])->whereUuid('projet')->name('stock.similaire');
        Route::get('stock/composants/{composant}', [StockController::class, 'composant'])->whereUuid('composant')->name('stock.composants.show');
        Route::middleware('can:gerer-stock')->prefix('stock')->name('stock.')->group(function (): void {
            Route::get('emplacements', [StockController::class, 'emplacements'])->name('emplacements.index');
            Route::post('emplacements', [StockController::class, 'creerEmplacement'])->name('emplacements.store');
            Route::post('categories', [StockController::class, 'enregistrerCategorie'])->name('categories.store');
            Route::patch('categories/{categorie}', [StockController::class, 'enregistrerCategorie'])->whereUuid('categorie')->name('categories.update');
            Route::delete('categories/{categorie}', [StockController::class, 'desactiverCategorie'])->whereUuid('categorie')->name('categories.destroy');
            Route::post('modeles', [StockController::class, 'enregistrerModele'])->name('modeles.store');
            Route::patch('modeles/{modele}', [StockController::class, 'enregistrerModele'])->whereUuid('modele')->name('modeles.update');
            Route::delete('modeles/{modele}', [StockController::class, 'desactiverModele'])->whereUuid('modele')->name('modeles.destroy');
            Route::get('composants', [StockController::class, 'composants'])->name('composants.index');
            Route::post('composants', [StockController::class, 'enregistrerComposant'])->name('composants.store');
            Route::get('composants/modele-import', [StockController::class, 'modeleImport'])->name('composants.modele-import');
            Route::post('composants/import', [StockController::class, 'importer'])->name('composants.import');
            Route::patch('composants/{composant}', [StockController::class, 'deplacer'])->whereUuid('composant')->name('composants.deplacer');
            Route::post('composants/{composant}/retrait', [StockController::class, 'retirer'])->whereUuid('composant')->name('composants.retirer');
            Route::post('composants/{composant}/hors-service', [StockController::class, 'horsService'])->whereUuid('composant')->name('composants.hors-service');
            Route::post('etiquettes', [StockController::class, 'etiquettes'])->name('etiquettes');
            Route::get('lots', [StockController::class, 'lots'])->name('lots.index');
            Route::post('lots', [StockController::class, 'entreeLot'])->name('lots.store');
            Route::post('lots/{lot}/ajustement', [StockController::class, 'ajusterLot'])->whereUuid('lot')->name('lots.ajuster');
        });

        // Laboratoire : inventaires, défauts, approvisionnements.
        Route::middleware('can:gerer-stock')->group(function (): void {
            Route::get('inventaires', [TravailLaboratoireController::class, 'inventaires'])->name('inventaires.index');
            Route::post('inventaires', [TravailLaboratoireController::class, 'demarrerInventaire'])->name('inventaires.store');
            Route::get('inventaires/{inventaire}', [TravailLaboratoireController::class, 'inventaire'])->whereUuid('inventaire')->name('inventaires.show');
            Route::put('inventaires/{inventaire}/lignes/{ligneInventaire}', [TravailLaboratoireController::class, 'compter'])->whereUuid(['inventaire', 'ligneInventaire'])->name('inventaires.compter');
            Route::post('inventaires/{inventaire}/cloture', [TravailLaboratoireController::class, 'terminerInventaire'])->whereUuid('inventaire')->name('inventaires.cloture');
            Route::get('defauts', [TravailLaboratoireController::class, 'defauts'])->name('defauts.index');
            Route::post('defauts/{defaut}/decision', [TravailLaboratoireController::class, 'deciderDefaut'])->whereUuid('defaut')->name('defauts.decision');
            Route::get('approvisionnements', [TravailLaboratoireController::class, 'approvisionnements'])->name('approvisionnements.index');
            Route::patch('lignes-approvisionnement/{ligneAppro}', [TravailLaboratoireController::class, 'mettreAJourLigne'])->whereUuid('ligneAppro')->name('approvisionnements.ligne');
            Route::post('approvisionnements/{transmission}/rapport', [TravailLaboratoireController::class, 'rapport'])->whereUuid('transmission')->name('approvisionnements.rapport');
        });
        Route::post('stock/composants/{composant}/defauts', [TravailLaboratoireController::class, 'signalerDefaut'])->whereUuid('composant')->name('defauts.signaler');

        // Réservations et matériel du projet.
        Route::get('reservations', [ReservationController::class, 'index'])->name('reservations.index');
        Route::post('projets/{projet}/reservations', [ReservationController::class, 'store'])->whereUuid('projet')->name('reservations.store');
        Route::delete('reservations/{reservation}', [ReservationController::class, 'destroy'])->whereUuid('reservation')->name('reservations.destroy');
        Route::post('projets/{projet}/fin-exploration', [ReservationController::class, 'finExploration'])->whereUuid('projet')->name('projets.fin-exploration');
        Route::post('projets/{projet}/aucun-achat', [ReservationController::class, 'aucunAchat'])->whereUuid('projet')->name('projets.aucun-achat');
        Route::put('projets/{projet}/laboratoire', [ReservationController::class, 'affecterLaboratoire'])->whereUuid('projet')->name('projets.laboratoire');
        Route::get('projets/{projet}/materiel', [ReservationController::class, 'materiel'])->whereUuid('projet')->name('projets.materiel');

        // Listes d'achat (équipe) et traitement par le CSAF.
        Route::get('projets/{projet}/listes-achat', [AchatController::class, 'listesProjet'])->whereUuid('projet')->name('listes-achat.projet');
        Route::post('projets/{projet}/listes-achat', [AchatController::class, 'creer'])->whereUuid('projet')->name('listes-achat.store');
        Route::get('projets/{projet}/budget', [AchatController::class, 'budgetProjet'])->whereUuid('projet')->name('projets.budget');
        Route::get('listes-achat', [AchatController::class, 'file'])->name('listes-achat.index');
        Route::get('listes-achat/{liste}', [AchatController::class, 'show'])->whereUuid('liste')->name('listes-achat.show');
        Route::delete('listes-achat/{liste}', [AchatController::class, 'supprimer'])->whereUuid('liste')->name('listes-achat.destroy');
        Route::post('listes-achat/{liste}/lignes', [AchatController::class, 'ajouterLigne'])->whereUuid('liste')->name('listes-achat.lignes.store');
        Route::patch('lignes-achat/{ligneAchat}', [AchatController::class, 'modifierLigne'])->whereUuid('ligneAchat')->name('lignes-achat.update');
        Route::delete('lignes-achat/{ligneAchat}', [AchatController::class, 'supprimerLigne'])->whereUuid('ligneAchat')->name('lignes-achat.destroy');
        Route::post('listes-achat/{liste}/soumettre', [AchatController::class, 'soumettre'])->whereUuid('liste')->name('listes-achat.soumettre');
        Route::put('listes-achat/{liste}/amendement', [AchatController::class, 'amender'])->whereUuid('liste')->name('listes-achat.amender');
        Route::post('listes-achat/{liste}/decision', [AchatController::class, 'decider'])->whereUuid('liste')->name('listes-achat.decision');
        Route::post('listes-achat/{liste}/transmission', [AchatController::class, 'transmettre'])->whereUuid('liste')->name('listes-achat.transmission');
        Route::get('budgets', [AchatController::class, 'budgets'])->name('budgets.index');
        Route::get('departement/depenses', [AchatController::class, 'depensesDepartement'])->name('departement.depenses');
        Route::put('equipes/{equipe}/budget', [AchatController::class, 'definirBudget'])->whereUuid('equipe')->name('budgets.definir');
        Route::get('equipes/{equipe}/budget/historique', [AchatController::class, 'historiqueBudget'])->whereUuid('equipe')->name('budgets.historique');
        Route::get('rapports-approvisionnement', [AchatController::class, 'rapports'])->name('rapports-approvisionnement.index');

        // Remise et restitution du matériel.
        Route::get('remises', [RemiseController::class, 'index'])->name('remises.index');
        Route::get('remises/a-traiter', [RemiseController::class, 'aTraiter'])->name('remises.a-traiter');
        Route::get('remises/{bon}', [RemiseController::class, 'show'])->whereUuid('bon')->name('remises.show');
        Route::post('projets/{projet}/remise', [RemiseController::class, 'preparer'])->whereUuid('projet')->name('remises.preparer');
        Route::patch('lignes-remise/{ligneRemise}', [RemiseController::class, 'verifierLigne'])->whereUuid('ligneRemise')->name('remises.verifier');
        Route::post('lignes-remise/{ligneRemise}/alternatives', [RemiseController::class, 'proposerAlternative'])->whereUuid('ligneRemise')->name('remises.alternative');
        Route::post('alternatives/{alternative}/reponse', [RemiseController::class, 'repondreAlternative'])->whereUuid('alternative')->name('remises.alternative.reponse');
        Route::post('lignes-remise/{ligneRemise}/achat-personnel', [RemiseController::class, 'achatPersonnel'])->whereUuid('ligneRemise')->name('remises.achat-personnel');
        Route::post('remises/{bon}/accuse', [RemiseController::class, 'accuser'])->whereUuid('bon')->name('remises.accuse');
        Route::post('remises/{bon}/confirmation', [RemiseController::class, 'confirmer'])->whereUuid('bon')->name('remises.confirmer');
        Route::post('projets/{projet}/restitution', [RemiseController::class, 'restituer'])->whereUuid('projet')->name('remises.restituer');
        Route::get('materiel-emprunte', [RemiseController::class, 'materielEmprunte'])->name('materiel-emprunte');

        // Entreprises : parrainage, livrables partagés, évaluations ; décisions du chef de département.
        Route::post('sujets/{sujet}/cahier-des-charges', [EntrepriseController::class, 'deposerSpecification'])->whereUuid('sujet')->name('sujets.specification.deposer');
        Route::get('sujets/{sujet}/cahier-des-charges', [EntrepriseController::class, 'telechargerSpecification'])->whereUuid('sujet')->name('sujets.specification');
        Route::get('entreprise/projets-disponibles', [EntrepriseController::class, 'projetsDisponibles'])->name('entreprise.projets-disponibles');
        Route::get('entreprise/projets-parraines', [EntrepriseController::class, 'projetsParraines'])->name('entreprise.projets-parraines');
        Route::get('entreprise/documents', [EntrepriseController::class, 'documentsPartages'])->name('entreprise.documents');
        Route::post('projets/{projet}/parrainage', [EntrepriseController::class, 'demanderParrainage'])->whereUuid('projet')->name('parrainages.demander');
        Route::get('demandes-parrainage', [EntrepriseController::class, 'demandes'])->name('parrainages.index');
        Route::delete('demandes-parrainage/{demandeParrainage}', [EntrepriseController::class, 'annulerParrainage'])->whereUuid('demandeParrainage')->name('parrainages.annuler');
        Route::post('demandes-parrainage/{demandeParrainage}/decision', [EntrepriseController::class, 'deciderParrainage'])->whereUuid('demandeParrainage')->name('parrainages.decision');
        Route::put('documents/{document}/acces-entreprise', [EntrepriseController::class, 'accorderAcces'])->whereUuid('document')->name('documents.acces.accorder');
        Route::delete('documents/{document}/acces-entreprise', [EntrepriseController::class, 'retirerAcces'])->whereUuid('document')->name('documents.acces.retirer');
        Route::post('projets/{projet}/ressources-entreprise', [EntrepriseController::class, 'deposerRessource'])->whereUuid('projet')->name('entreprise.ressources');
        Route::get('grilles-evaluation', [EntrepriseController::class, 'grilles'])->name('grilles.index');
        Route::post('grilles-evaluation', [EntrepriseController::class, 'enregistrerGrille'])->name('grilles.store');
        Route::put('grilles-evaluation/{grille}', [EntrepriseController::class, 'enregistrerGrille'])->whereUuid('grille')->name('grilles.update');
        Route::get('projets/{projet}/evaluations', [EntrepriseController::class, 'evaluations'])->whereUuid('projet')->name('evaluations.index');
        Route::put('projets/{projet}/evaluation', [EntrepriseController::class, 'evaluer'])->whereUuid('projet')->name('evaluations.enregistrer');

        // Rapports et exports (périmètre de chaque profil).
        Route::get('rapports/types', [RapportController::class, 'types'])->name('rapports.types');
        Route::get('exports', [RapportController::class, 'index'])->name('exports.index');
        Route::post('exports', [RapportController::class, 'creer'])->middleware('throttle:30,1')->name('exports.store');
        Route::get('exports/{export}/telechargement', [RapportController::class, 'telecharger'])->whereUuid('export')->name('exports.telecharger');

        Route::get('references/instituts', [ReferenceController::class, 'instituts'])->name('references.instituts');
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
            Route::get('courriel', [CourrielController::class, 'show'])->name('courriel.show');
            Route::post('courriel/test', [CourrielController::class, 'tester'])->middleware('throttle:5,10')->name('courriel.test');
            Route::post('courriel/relancer', [CourrielController::class, 'relancer'])->middleware('throttle:5,10')->name('courriel.relancer');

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

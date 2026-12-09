<?php

namespace App\Enums;

enum ActionAudit: string
{
    case Connexion = 'CONNEXION';
    case ConnexionEchouee = 'CONNEXION_ECHOUEE';
    case CompteVerrouille = 'COMPTE_VERROUILLE';
    case Deconnexion = 'DECONNEXION';
    case ChangementMotDePasse = 'CHANGEMENT_MOT_DE_PASSE';
    case DemandeReinitialisation = 'DEMANDE_REINITIALISATION_MOT_DE_PASSE';
    case ReinitialisationMotDePasse = 'REINITIALISATION_MOT_DE_PASSE';
    case ConfirmationEmail = 'CONFIRMATION_EMAIL';
    case CreationCompte = 'CREATION_COMPTE';
    case InscriptionEtudiant = 'INSCRIPTION_ETUDIANT';
    case DemandeCompteEntreprise = 'DEMANDE_COMPTE_ENTREPRISE';
    case ActivationAutomatique = 'ACTIVATION_AUTOMATIQUE';
    case ActivationCompte = 'ACTIVATION_COMPTE';
    case DesactivationCompte = 'DESACTIVATION_COMPTE';
    case ModificationCompte = 'MODIFICATION_COMPTE';
    case SuppressionCompte = 'SUPPRESSION_COMPTE';
    case RenvoiInvitation = 'RENVOI_INVITATION';
    case DefinitionMotDePasseParDefaut = 'DEFINITION_MOT_DE_PASSE_PAR_DEFAUT';
    case Creation = 'CREATION';
    case Modification = 'MODIFICATION';
    case Suppression = 'SUPPRESSION';
    case ModificationEtablissement = 'MODIFICATION_ETABLISSEMENT';
    case DesignationChefDepartement = 'DESIGNATION_CHEF_DEPARTEMENT';
    case AffectationResponsablesLaboratoire = 'AFFECTATION_RESPONSABLES_LABORATOIRE';
    case OuvertureAnnee = 'OUVERTURE_ANNEE';
    case ClotureAnnee = 'CLOTURE_ANNEE';
    case ImportListeEtudiants = 'IMPORT_LISTE_ETUDIANTS';
    case ValidationCompteEntreprise = 'VALIDATION_COMPTE_ENTREPRISE';
    case RefusCompteEntreprise = 'REFUS_COMPTE_ENTREPRISE';
    case ExportJournal = 'EXPORT_JOURNAL';
    case CreationEquipe = 'CREATION_EQUIPE';
    case ModificationEquipe = 'MODIFICATION_EQUIPE';
    case DissolutionEquipe = 'DISSOLUTION_EQUIPE';
    case InvitationEquipe = 'INVITATION_EQUIPE';
    case AcceptationInvitation = 'ACCEPTATION_INVITATION';
    case RefusInvitation = 'REFUS_INVITATION';
    case AnnulationInvitation = 'ANNULATION_INVITATION';
    case RetraitMembre = 'RETRAIT_MEMBRE';
    case DepartEquipe = 'DEPART_EQUIPE';
    case DesignationChefEquipe = 'DESIGNATION_CHEF_EQUIPE';
    case ModificationReglesDepartement = 'MODIFICATION_REGLES_DEPARTEMENT';
    case CreationSujet = 'CREATION_SUJET';
    case ModificationSujet = 'MODIFICATION_SUJET';
    case SoumissionSujet = 'SOUMISSION_SUJET';
    case RetraitSujet = 'RETRAIT_SUJET';
    case OuvertureEvaluation = 'OUVERTURE_EVALUATION';
    case AvisSujet = 'AVIS_SUJET';
    case AcceptationSujet = 'ACCEPTATION_SUJET';
    case RefusSujet = 'REFUS_SUJET';
    case ChoixSujet = 'CHOIX_SUJET';
    case AffectationExceptionnelle = 'AFFECTATION_EXCEPTIONNELLE';
    case Encadrement = 'ENCADREMENT';
    case RetraitEncadrement = 'RETRAIT_ENCADREMENT';
    case DesignationEncadrant = 'DESIGNATION_ENCADRANT';
    case ChangementEtatProjet = 'CHANGEMENT_ETAT_PROJET';
    case FixationEcheance = 'FIXATION_ECHEANCE';
    case PlanificationSoutenance = 'PLANIFICATION_SOUTENANCE';
    case AnnulationSoutenance = 'ANNULATION_SOUTENANCE';
    case ResultatSoutenance = 'RESULTAT_SOUTENANCE';
    case PlanificationRencontre = 'PLANIFICATION_RENCONTRE';
    case ReportRencontre = 'REPORT_RENCONTRE';
    case AnnulationRencontre = 'ANNULATION_RENCONTRE';
    case ClotureRencontre = 'CLOTURE_RENCONTRE';
    case SoumissionCompteRendu = 'SOUMISSION_COMPTE_RENDU';
    case ExamenCompteRendu = 'EXAMEN_COMPTE_RENDU';
    case DepotDocument = 'DEPOT_DOCUMENT';
    case SuppressionDocument = 'SUPPRESSION_DOCUMENT';
    case AvisDocument = 'AVIS_DOCUMENT';
    case DepotPassation = 'DEPOT_PASSATION';
    case ConfirmationPrototype = 'CONFIRMATION_PROTOTYPE';
    case PublicationProjet = 'PUBLICATION_PROJET';
    case Signalement = 'SIGNALEMENT';
    case TraitementSignalement = 'TRAITEMENT_SIGNALEMENT';

    /** Nom court de l'action (filtres, exports). */
    public function libelle(): string
    {
        return match ($this) {
            self::Connexion => 'Connexion',
            self::ConnexionEchouee => 'Échec de connexion',
            self::CompteVerrouille => 'Verrouillage de compte',
            self::Deconnexion => 'Déconnexion',
            self::ChangementMotDePasse => 'Changement de mot de passe',
            self::DemandeReinitialisation => 'Demande de réinitialisation',
            self::ReinitialisationMotDePasse => 'Réinitialisation de mot de passe',
            self::ConfirmationEmail => 'Confirmation d\'e-mail',
            self::CreationCompte => 'Création de compte',
            self::InscriptionEtudiant => 'Inscription d\'un étudiant',
            self::DemandeCompteEntreprise => 'Demande de compte entreprise',
            self::ActivationAutomatique => 'Activation automatique',
            self::ActivationCompte => 'Activation de compte',
            self::DesactivationCompte => 'Désactivation de compte',
            self::ModificationCompte => 'Modification de compte',
            self::SuppressionCompte => 'Suppression de compte',
            self::RenvoiInvitation => 'Renvoi d\'invitation',
            self::DefinitionMotDePasseParDefaut => 'Mot de passe par défaut',
            self::Creation => 'Création',
            self::Modification => 'Modification',
            self::Suppression => 'Suppression',
            self::ModificationEtablissement => 'Réglages de l\'établissement',
            self::DesignationChefDepartement => 'Désignation d\'un chef de département',
            self::AffectationResponsablesLaboratoire => 'Responsables de laboratoire',
            self::OuvertureAnnee => 'Ouverture d\'année',
            self::ClotureAnnee => 'Clôture d\'année',
            self::ImportListeEtudiants => 'Import de la liste officielle',
            self::ValidationCompteEntreprise => 'Validation de compte entreprise',
            self::RefusCompteEntreprise => 'Refus de compte entreprise',
            self::ExportJournal => 'Export du journal',
            self::CreationEquipe => 'Création d\'équipe',
            self::ModificationEquipe => 'Modification d\'équipe',
            self::DissolutionEquipe => 'Dissolution d\'équipe',
            self::InvitationEquipe => 'Invitation dans une équipe',
            self::AcceptationInvitation => 'Invitation acceptée',
            self::RefusInvitation => 'Invitation refusée',
            self::AnnulationInvitation => 'Invitation annulée',
            self::RetraitMembre => 'Retrait d\'un membre',
            self::DepartEquipe => 'Départ d\'une équipe',
            self::DesignationChefEquipe => 'Nouveau chef d\'équipe',
            self::ModificationReglesDepartement => 'Règles des équipes',
            self::CreationSujet => 'Création de sujet',
            self::ModificationSujet => 'Modification de sujet',
            self::SoumissionSujet => 'Soumission de sujet',
            self::RetraitSujet => 'Retrait de sujet',
            self::OuvertureEvaluation => 'Ouverture d\'évaluation',
            self::AvisSujet => 'Avis de pertinence',
            self::AcceptationSujet => 'Sujet accepté',
            self::RefusSujet => 'Sujet refusé',
            self::ChoixSujet => 'Choix de sujet',
            self::AffectationExceptionnelle => 'Affectation exceptionnelle',
            self::Encadrement => 'Encadrement',
            self::RetraitEncadrement => 'Retrait d\'encadrement',
            self::DesignationEncadrant => 'Désignation d\'encadrant',
            self::ChangementEtatProjet => 'Avancement de projet',
            self::FixationEcheance => 'Échéance fixée',
            self::PlanificationSoutenance => 'Soutenance planifiée',
            self::AnnulationSoutenance => 'Soutenance annulée',
            self::ResultatSoutenance => 'Résultat de soutenance',
            self::PlanificationRencontre => 'Rencontre planifiée',
            self::ReportRencontre => 'Rencontre reportée',
            self::AnnulationRencontre => 'Rencontre annulée',
            self::ClotureRencontre => 'Rencontre terminée',
            self::SoumissionCompteRendu => 'Compte rendu soumis',
            self::ExamenCompteRendu => 'Compte rendu examiné',
            self::DepotDocument => 'Dépôt de document',
            self::SuppressionDocument => 'Suppression de document',
            self::AvisDocument => 'Lecture de rapport',
            self::DepotPassation => 'Fiche de passation',
            self::ConfirmationPrototype => 'Prototype confirmé',
            self::PublicationProjet => 'Publication dans la base',
            self::Signalement => 'Signalement',
            self::TraitementSignalement => 'Signalement traité',
        };
    }

    /** Verbe de la phrase du journal : « {acteur} {verbe} {objet} ». */
    public function verbe(): string
    {
        return match ($this) {
            self::Connexion => 's\'est connecté(e)',
            self::ConnexionEchouee => 'a échoué à se connecter au compte de',
            self::CompteVerrouille => 'a provoqué le verrouillage temporaire du compte de',
            self::Deconnexion => 's\'est déconnecté(e)',
            self::ChangementMotDePasse => 'a changé le mot de passe de',
            self::DemandeReinitialisation => 'a demandé la réinitialisation du mot de passe de',
            self::ReinitialisationMotDePasse => 'a réinitialisé le mot de passe de',
            self::ConfirmationEmail => 'a confirmé l\'adresse e-mail de',
            self::CreationCompte => 'a créé le compte de',
            self::InscriptionEtudiant => 'a créé son compte étudiant',
            self::DemandeCompteEntreprise => 'a demandé un compte pour',
            self::ActivationAutomatique => 'a activé automatiquement le compte de',
            self::ActivationCompte => 'a activé le compte de',
            self::DesactivationCompte => 'a désactivé le compte de',
            self::ModificationCompte => 'a modifié le compte de',
            self::SuppressionCompte => 'a supprimé le compte de',
            self::RenvoiInvitation => 'a renvoyé l\'invitation de',
            self::DefinitionMotDePasseParDefaut => 'a défini son mot de passe par défaut',
            self::Creation => 'a créé',
            self::Modification => 'a modifié',
            self::Suppression => 'a supprimé',
            self::ModificationEtablissement => 'a modifié les réglages de',
            self::DesignationChefDepartement => 'a désigné le chef de',
            self::AffectationResponsablesLaboratoire => 'a affecté les responsables de',
            self::OuvertureAnnee => 'a ouvert',
            self::ClotureAnnee => 'a clôturé',
            self::ImportListeEtudiants => 'a importé la liste officielle des étudiants',
            self::ValidationCompteEntreprise => 'a validé',
            self::RefusCompteEntreprise => 'a refusé',
            self::ExportJournal => 'a exporté le journal d\'audit',
            self::CreationEquipe => 'a créé',
            self::ModificationEquipe => 'a modifié',
            self::DissolutionEquipe => 'a dissous',
            self::InvitationEquipe => 'a invité un étudiant dans',
            self::AcceptationInvitation => 'a rejoint',
            self::RefusInvitation => 'a refusé l\'invitation de',
            self::AnnulationInvitation => 'a annulé une invitation de',
            self::RetraitMembre => 'a retiré un membre de',
            self::DepartEquipe => 'a quitté',
            self::DesignationChefEquipe => 'a désigné le nouveau chef de',
            self::ModificationReglesDepartement => 'a modifié les règles des équipes de',
            self::CreationSujet => 'a créé le brouillon',
            self::ModificationSujet => 'a modifié',
            self::SoumissionSujet => 'a soumis',
            self::RetraitSujet => 'a retiré',
            self::OuvertureEvaluation => 'a ouvert l\'évaluation de',
            self::AvisSujet => 'a donné son avis sur',
            self::AcceptationSujet => 'a accepté',
            self::RefusSujet => 'a refusé',
            self::ChoixSujet => 'a choisi',
            self::AffectationExceptionnelle => 'a affecté exceptionnellement',
            self::Encadrement => 's\'est proposé(e) pour encadrer',
            self::RetraitEncadrement => 's\'est retiré(e) de l\'encadrement de',
            self::DesignationEncadrant => 'a désigné un encadrant pour',
            self::ChangementEtatProjet => 'a fait avancer',
            self::FixationEcheance => 'a fixé une échéance pour',
            self::PlanificationSoutenance => 'a planifié',
            self::AnnulationSoutenance => 'a annulé',
            self::ResultatSoutenance => 'a enregistré le résultat de',
            self::PlanificationRencontre => 'a planifié',
            self::ReportRencontre => 'a reporté',
            self::AnnulationRencontre => 'a annulé',
            self::ClotureRencontre => 'a clôturé',
            self::SoumissionCompteRendu => 'a soumis le compte rendu de',
            self::ExamenCompteRendu => 'a examiné le compte rendu de',
            self::DepotDocument => 'a déposé',
            self::SuppressionDocument => 'a supprimé',
            self::AvisDocument => 'a donné son avis sur',
            self::DepotPassation => 'a déposé la fiche de passation de',
            self::ConfirmationPrototype => 'a confirmé l\'état du prototype de',
            self::PublicationProjet => 'a publié dans la base de connaissances',
            self::Signalement => 'a signalé un souci sur',
            self::TraitementSignalement => 'a traité un signalement sur',
        };
    }

    /** Actions dont l'acteur et l'objet sont la même personne (pas de répétition du nom). */
    public function sujetImplicite(): bool
    {
        return in_array($this, [self::Connexion, self::Deconnexion, self::InscriptionEtudiant, self::DefinitionMotDePasseParDefaut], true);
    }
}

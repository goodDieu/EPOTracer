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

    public function libelle(): string
    {
        return match ($this) {
            self::Connexion => 'Connexion réussie',
            self::ConnexionEchouee => 'Échec de connexion',
            self::CompteVerrouille => 'Compte verrouillé temporairement',
            self::Deconnexion => 'Déconnexion',
            self::ChangementMotDePasse => 'Changement du mot de passe',
            self::DemandeReinitialisation => 'Demande de réinitialisation du mot de passe',
            self::ReinitialisationMotDePasse => 'Réinitialisation du mot de passe',
            self::ConfirmationEmail => 'Confirmation de l\'adresse e-mail',
            self::CreationCompte => 'Création de compte',
        };
    }
}

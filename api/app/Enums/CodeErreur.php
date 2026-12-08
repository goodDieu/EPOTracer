<?php

namespace App\Enums;

/**
 * Codes d'erreur stables renvoyés par l'API (champ « code »), exploités par la SPA.
 */
enum CodeErreur: string
{
    case IdentifiantsInvalides = 'IDENTIFIANTS_INVALIDES';
    case CompteNonConfirme = 'COMPTE_NON_CONFIRME';
    case CompteEnAttenteActivation = 'COMPTE_EN_ATTENTE_ACTIVATION';
    case CompteDesactive = 'COMPTE_DESACTIVE';
    case CompteVerrouille = 'COMPTE_VERROUILLE';
    case ChangementMotDePasseRequis = 'CHANGEMENT_MOT_DE_PASSE_REQUIS';
    case JetonInvalide = 'JETON_INVALIDE';
    case LienInvalide = 'LIEN_INVALIDE';
    case NonAuthentifie = 'NON_AUTHENTIFIE';
    case AccesRefuse = 'ACCES_REFUSE';
    case Introuvable = 'INTROUVABLE';
    case Validation = 'VALIDATION';
    case TropDeTentatives = 'TROP_DE_TENTATIVES';
    case SessionExpiree = 'SESSION_EXPIREE';
    case ErreurServeur = 'ERREUR_SERVEUR';
}

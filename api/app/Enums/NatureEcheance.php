<?php

namespace App\Enums;

enum NatureEcheance: string
{
    case SoumissionIdee = 'SOUMISSION_IDEE';
    case ChoixSujet = 'CHOIX_SUJET';
    case ReservationStock = 'RESERVATION_STOCK';
    case ListeAchat = 'LISTE_ACHAT';
    case RetraitMateriel = 'RETRAIT_MATERIEL';
    case DepotRapport = 'DEPOT_RAPPORT';
    case Soutenance = 'SOUTENANCE';
    case Restitution = 'RESTITUTION';

    public function libelle(): string
    {
        return match ($this) {
            self::SoumissionIdee => 'Soumission des idées',
            self::ChoixSujet => 'Choix du sujet',
            self::ReservationStock => 'Réservation du stock',
            self::ListeAchat => 'Dépôt de la liste d\'achat',
            self::RetraitMateriel => 'Retrait du matériel',
            self::DepotRapport => 'Dépôt du rapport',
            self::Soutenance => 'Soutenances',
            self::Restitution => 'Restitution du matériel',
        };
    }
}

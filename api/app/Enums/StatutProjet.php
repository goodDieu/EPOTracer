<?php

namespace App\Enums;

/** Cycle de vie d'un projet (repris de la v1). */
enum StatutProjet: string
{
    case Affecte = 'AFFECTE';
    case ExplorationStock = 'EXPLORATION_STOCK';
    case RedactionAchats = 'REDACTION_ACHATS';
    case ListeSoumise = 'LISTE_SOUMISE';
    case ListeValidee = 'LISTE_VALIDEE';
    case ListeRejetee = 'LISTE_REJETEE';
    case Approvisionnement = 'APPROVISIONNEMENT';
    case MaterielPret = 'MATERIEL_PRET';
    case Realisation = 'REALISATION';
    case Soutenu = 'SOUTENU';
    case Cloture = 'CLOTURE';

    public function libelle(): string
    {
        return match ($this) {
            self::Affecte => 'Sujet attribué',
            self::ExplorationStock => 'Exploration du stock',
            self::RedactionAchats => 'Rédaction de la liste d\'achat',
            self::ListeSoumise => 'Liste d\'achat soumise',
            self::ListeValidee => 'Liste d\'achat validée',
            self::ListeRejetee => 'Liste d\'achat refusée',
            self::Approvisionnement => 'Approvisionnement en cours',
            self::MaterielPret => 'Matériel prêt',
            self::Realisation => 'En réalisation',
            self::Soutenu => 'Soutenu',
            self::Cloture => 'Clôturé',
        };
    }

    /** Avancement indicatif, pour les tableaux de bord. */
    public function avancement(): int
    {
        return match ($this) {
            self::Affecte => 10,
            self::ExplorationStock => 20,
            self::RedactionAchats => 30,
            self::ListeSoumise => 40,
            self::ListeRejetee => 35,
            self::ListeValidee => 50,
            self::Approvisionnement => 55,
            self::MaterielPret => 60,
            self::Realisation => 75,
            self::Soutenu => 90,
            self::Cloture => 100,
        };
    }
}

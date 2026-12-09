<?php

namespace App\Services;

use App\Enums\ActionAudit;
use App\Enums\StatutProjet;
use App\Models\HistoriqueEtat;
use App\Models\Projet;
use App\Models\Utilisateur;

/** Fait avancer un projet et garde la trace de chaque transition (historique + journal). */
class EtatProjet
{
    public function __construct(private readonly JournalAuditService $journal) {}

    public function changer(Projet $projet, StatutProjet $nouveau, ?Utilisateur $auteur, ?string $commentaire = null): void
    {
        $avant = $projet->statut;
        if ($avant === $nouveau) {
            return;
        }
        $projet->forceFill(['statut' => $nouveau])->save();
        HistoriqueEtat::create([
            'projet_id' => $projet->id,
            'auteur_id' => $auteur?->id,
            'etat_avant' => $avant->value,
            'etat_apres' => $nouveau->value,
            'commentaire' => $commentaire,
        ]);
        $this->journal->enregistrer(ActionAudit::ChangementEtatProjet, $auteur, $projet,
            avant: ['statut' => $avant->libelle()], apres: ['statut' => $nouveau->libelle()]);
    }
}

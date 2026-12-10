<?php

namespace App\Services\Fiches;

use App\Enums\NatureProjet;
use App\Enums\NiveauEtude;
use App\Enums\StatutSujet;
use App\Models\HistoriqueEtat;
use App\Models\Sujet;
use App\Models\VersionSujet;
use App\Support\LibellesAudit;

/**
 * Historique complet d'un sujet : changements d'état et versions de la fiche (avec les différences).
 * Il n'est jamais vide : la création du brouillon y figure toujours.
 */
final class HistoriqueSujet
{
    private const LIBELLES = [
        'titre' => 'Titre du projet', 'auteurs' => 'Auteur(s)', 'type_projet' => 'Type (PFA/PFE)', 'nature' => 'Type de projet',
        'description' => 'Description du projet', 'objectif_general' => 'Objectif général', 'objectifs_specifiques' => 'Objectifs spécifiques',
        'taches' => 'Tâches à réaliser', 'mots_cles' => 'Mots clés', 'niveau_etude' => 'Niveau d\'étude requis',
        'filiere' => 'Filière concernée', 'competences' => 'Compétences', 'bibliographies' => 'Bibliographies',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public static function pour(Sujet $sujet): array
    {
        $evenements = [];

        foreach ($sujet->historique()->with('auteur')->get() as $etat) {
            /** @var HistoriqueEtat $etat */
            $evenements[] = [
                'type' => 'etat',
                'date' => $etat->created_at->toIso8601String(),
                'auteur' => $etat->auteur?->nom_complet,
                'titre' => $etat->etat_avant === null
                    ? 'Création : '.mb_strtolower(StatutSujet::from($etat->etat_apres)->libelle())
                    : StatutSujet::from($etat->etat_avant)->libelle().' → '.StatutSujet::from($etat->etat_apres)->libelle(),
                'commentaire' => $etat->commentaire,
                'differences' => [],
            ];
        }

        $precedent = null;
        foreach ($sujet->versions()->with('auteur')->get() as $version) {
            /** @var VersionSujet $version */
            $evenements[] = [
                'type' => 'version',
                'date' => $version->created_at->toIso8601String(),
                'auteur' => $version->auteur?->nom_complet,
                'titre' => 'Version '.$version->numero.' de la fiche',
                'commentaire' => $precedent === null ? 'Première version soumise.' : null,
                'differences' => $precedent === null ? [] : self::differences($precedent, $version->contenu),
            ];
            $precedent = $version->contenu;
        }

        usort($evenements, fn (array $a, array $b): int => strcmp((string) $b['date'], (string) $a['date']));

        return $evenements;
    }

    /**
     * @param  array<string, mixed>  $avant
     * @param  array<string, mixed>  $apres
     * @return list<array{champ: string, avant: string, apres: string}>
     */
    public static function differences(array $avant, array $apres): array
    {
        $differences = [];
        foreach (self::LIBELLES as $cle => $libelle) {
            $a = self::texte($cle, $avant[$cle] ?? null);
            $b = self::texte($cle, $apres[$cle] ?? null);
            if ($a !== $b) {
                $differences[] = ['champ' => $libelle, 'avant' => $a, 'apres' => $b];
            }
        }

        return $differences;
    }

    private static function texte(string $cle, mixed $valeur): string
    {
        if (is_array($valeur)) {
            return $valeur === [] ? LibellesAudit::VIDE : implode($cle === 'mots_cles' ? ' ; ' : ' | ', array_map('strval', $valeur));
        }
        if ($valeur === null || $valeur === '') {
            return LibellesAudit::VIDE;
        }

        return match ($cle) {
            'nature' => NatureProjet::tryFrom((string) $valeur)?->libelle() ?? (string) $valeur,
            'niveau_etude' => NiveauEtude::tryFrom((string) $valeur)?->libelle() ?? (string) $valeur,
            default => (string) $valeur,
        };
    }
}

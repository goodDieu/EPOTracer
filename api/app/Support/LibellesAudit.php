<?php

namespace App\Support;

use App\Enums\StatutAnnee;
use App\Enums\StatutCompte;
use App\Enums\StatutDemandeEntreprise;
use App\Enums\TypeProfil;

/**
 * Traduit les champs et valeurs techniques du journal en français lisible.
 */
final class LibellesAudit
{
    /** Valeur absente dans le journal d'audit et l'historique des fiches. */
    public const VIDE = 'non renseigné';

    /** Aucune personne désignée (chef, responsables, encadrant). */
    public const AUCUN = 'aucun';

    private const CHAMPS = [
        'statut' => 'Statut', 'nom' => 'Nom', 'prenom' => 'Prénom', 'email' => 'E-mail', 'telephone' => 'Téléphone',
        'type_profil' => 'Profil', 'code' => 'Code', 'description' => 'Description', 'sigle' => 'Sigle',
        'ministere' => 'Ministère', 'direction' => 'Direction', 'pays' => 'Pays', 'devise' => 'Devise', 'ville' => 'Ville',
        'email_expediteur' => 'E-mail de réponse', 'nom_expediteur' => 'Nom de l\'expéditeur', 'logo' => 'Logo',
        'libelle' => 'Libellé', 'date_debut' => 'Date de début', 'date_fin' => 'Date de fin', 'chef' => 'Chef de département',
        'responsables' => 'Responsables', 'ine' => 'INE', 'departement_id' => 'Département', 'classe_id' => 'Classe',
        'institut_id' => 'Institut', 'filiere_id' => 'Filière', 'duree_reservation_jours' => 'Durée de réservation (jours)',
        'tentative' => 'Tentative n°', 'verrouille_jusqu_au' => 'Verrouillé jusqu\'au', 'motif_refus' => 'Motif du refus',
        'ajoutes' => 'Étudiants ajoutés', 'ignores' => 'Lignes ignorées', 'comptes_actives' => 'Comptes activés',
        'departements_crees' => 'Départements créés', 'filieres_creees' => 'Filières créées', 'classes_creees' => 'Classes créées', 'origine' => 'Origine',
        'format' => 'Format', 'membre' => 'Membre', 'invite' => 'Étudiant invité', 'type_projet' => 'Type de projet', 'taille_equipe_max' => 'Taille maximale', 'lignes' => 'Lignes exportées', 'grade' => 'Grade', 'specialite' => 'Spécialité',
    ];

    public static function champ(string $cle): string
    {
        return self::CHAMPS[$cle] ?? ucfirst(str_replace('_', ' ', $cle));
    }

    public static function valeur(string $cle, mixed $valeur): string
    {
        if ($valeur === null || $valeur === '') {
            return self::VIDE;
        }
        if (is_bool($valeur)) {
            return $valeur ? 'Oui' : 'Non';
        }
        if (is_array($valeur)) {
            return (string) json_encode($valeur, JSON_UNESCAPED_UNICODE);
        }

        $texte = (string) $valeur;

        return match ($cle) {
            'statut' => StatutCompte::tryFrom($texte)?->libelle()
                ?? StatutAnnee::tryFrom($texte)?->libelle()
                ?? StatutDemandeEntreprise::tryFrom($texte)?->libelle()
                ?? $texte,
            'type_profil' => TypeProfil::tryFrom($texte)?->libelle() ?? $texte,
            default => $texte,
        };
    }

    /**
     * Différences « champ : ancien → nouveau ».
     *
     * @param  array<string, mixed>|null  $avant
     * @param  array<string, mixed>|null  $apres
     * @return list<array{champ: string, avant: string|null, apres: string|null}>
     */
    public static function differences(?array $avant, ?array $apres): array
    {
        $cles = array_unique([...array_keys($avant ?? []), ...array_keys($apres ?? [])]);

        return array_values(array_map(fn (string $cle): array => [
            'champ' => self::champ($cle),
            'avant' => $avant !== null && array_key_exists($cle, $avant) ? self::valeur($cle, $avant[$cle]) : null,
            'apres' => $apres !== null && array_key_exists($cle, $apres) ? self::valeur($cle, $apres[$cle]) : null,
        ], $cles));
    }

    /** Navigateur lisible à partir de l'agent utilisateur. */
    public static function navigateur(?string $agent): string
    {
        if ($agent === null || $agent === '') {
            return 'Inconnu';
        }
        $navigateur = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            str_contains($agent, 'curl/') => 'curl',
            default => 'Autre navigateur',
        };
        $systeme = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $systeme ? "{$navigateur} sur {$systeme}" : $navigateur;
    }
}

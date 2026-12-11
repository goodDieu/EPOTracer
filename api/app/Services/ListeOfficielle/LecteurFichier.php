<?php

namespace App\Services\ListeOfficielle;

use App\Enums\CodeErreur;
use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Options as OptionsCsv;
use OpenSpout\Reader\CSV\Reader as ReaderCsv;
use OpenSpout\Reader\XLSX\Reader as ReaderXlsx;
use Throwable;

/**
 * Lit la liste officielle depuis un fichier JSON, CSV ou Excel et la ramène à des lignes plates :
 * [ligne, institut, departement, classe, ine, email].
 */
final class LecteurFichier
{
    public const LIGNES_MAX = 5000;

    /** En-têtes acceptés (sans accents, en minuscules) => colonne normalisée. */
    private const COLONNES = [
        'institut' => 'institut', 'etablissement' => 'institut',
        'departement' => 'departement',
        'filiere' => 'filiere',
        'classe' => 'classe',
        'ine' => 'ine',
        'email' => 'email', 'e-mail' => 'email', 'mail' => 'email', 'courriel' => 'email',
    ];

    /**
     * @return array{format: string, lignes: list<array{ligne: int, institut: string, departement: string, filiere: string, classe: string, ine: string, email: string}>}
     */
    public function lire(UploadedFile $fichier): array
    {
        $extension = Str::lower($fichier->getClientOriginalExtension());
        $format = match ($extension) {
            'json' => 'json',
            'csv', 'txt' => 'csv',
            'xlsx' => 'xlsx',
            default => throw $this->erreur('Format non reconnu. Utilisez un fichier .json, .csv ou .xlsx (modèles téléchargeables).'),
        };

        try {
            $lignes = match ($format) {
                'json' => $this->lireJson((string) file_get_contents($fichier->getRealPath())),
                'csv' => $this->lireTableur($this->lecteurCsv($fichier->getRealPath()), $fichier->getRealPath()),
                default => $this->lireTableur(new ReaderXlsx, $fichier->getRealPath()),
            };
        } catch (ApiException $e) {
            throw $e;
        } catch (Throwable) {
            throw $this->erreur('Le fichier n\'a pas pu être lu. Vérifiez qu\'il n\'est pas endommagé et qu\'il suit le modèle.');
        }

        if ($lignes === []) {
            throw $this->erreur('Le fichier ne contient aucun étudiant.');
        }
        if (count($lignes) > self::LIGNES_MAX) {
            throw $this->erreur('Le fichier contient plus de '.self::LIGNES_MAX.' étudiants : découpez-le en plusieurs fichiers.');
        }

        return ['format' => $format, 'lignes' => $lignes];
    }

    /**
     * Format : {"institut": {"nom", "departements": [{"nom", "filieres": [{"nom", "classes": [{"nom", "etudiants": [{"INE", "email"}]}]}]}]}}
     * (un tableau de plusieurs instituts est aussi accepté ; l'ancien format sans « filieres » reste lu).
     *
     * @return list<array{ligne: int, institut: string, departement: string, filiere: string, classe: string, ine: string, email: string}>
     */
    private function lireJson(string $contenu): array
    {
        $donnees = json_decode($contenu, true);
        if (! is_array($donnees)) {
            throw $this->erreur('Le fichier JSON est mal formé. Comparez-le au modèle téléchargeable.');
        }

        $instituts = $donnees['institut'] ?? $donnees['instituts'] ?? null;
        if (! is_array($instituts)) {
            throw $this->erreur('Le fichier JSON doit contenir une clé « institut ».');
        }
        if (array_key_exists('nom', $instituts)) {
            $instituts = [$instituts];
        }

        $lignes = [];
        $numero = 0;
        foreach ($instituts as $institut) {
            foreach ($this->liste($institut, 'departements') as $departement) {
                // Filières (format actuel) ou classes directement sous le département (ancien format).
                $filieres = array_key_exists('filieres', $departement) ? $this->liste($departement, 'filieres') : [['nom' => '', 'classes' => $departement['classes'] ?? []]];
                foreach ($filieres as $filiere) {
                    foreach ($this->liste($filiere, 'classes') as $classe) {
                        foreach ($this->liste($classe, 'etudiants') as $etudiant) {
                            $lignes[] = [
                                'ligne' => ++$numero,
                                'institut' => $this->texte($institut['nom'] ?? ''),
                                'departement' => $this->texte($departement['nom'] ?? ''),
                                'filiere' => $this->texte($filiere['nom'] ?? ''),
                                'classe' => $this->texte($classe['nom'] ?? ''),
                                'ine' => $this->texte($etudiant['INE'] ?? $etudiant['ine'] ?? ''),
                                'email' => $this->texte($etudiant['email'] ?? $etudiant['EMAIL'] ?? ''),
                            ];
                        }
                    }
                }
            }
        }

        return $lignes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function liste(mixed $parent, string $cle): array
    {
        $enfants = is_array($parent) ? ($parent[$cle] ?? []) : [];

        return is_array($enfants) ? array_values(array_filter($enfants, 'is_array')) : [];
    }

    private function lecteurCsv(string $chemin): ReaderCsv
    {
        $debut = (string) file_get_contents($chemin, false, null, 0, 4096);
        $premiereLigne = strtok(ltrim($debut, "\xEF\xBB\xBF"), "\r\n") ?: '';
        $separateur = substr_count($premiereLigne, ';') >= substr_count($premiereLigne, ',') ? ';' : ',';

        return new ReaderCsv(new OptionsCsv(FIELD_DELIMITER: $separateur));
    }

    /**
     * @return list<array{ligne: int, institut: string, departement: string, filiere: string, classe: string, ine: string, email: string}>
     */
    private function lireTableur(ReaderCsv|ReaderXlsx $lecteur, string $chemin): array
    {
        $lecteur->open($chemin);
        $lignes = [];
        $colonnes = null;

        try {
            foreach ($lecteur->getSheetIterator() as $feuille) {
                foreach ($feuille->getRowIterator() as $numero => $rangee) {
                    $valeurs = array_values(array_map(fn (mixed $v): string => $this->texte($v), $rangee->toArray()));
                    if (implode('', $valeurs) === '') {
                        continue;
                    }
                    if ($colonnes === null) {
                        $colonnes = $this->colonnes($valeurs);

                        continue;
                    }
                    $ligne = ['ligne' => (int) $numero];
                    foreach (['institut', 'departement', 'filiere', 'classe', 'ine', 'email'] as $cle) {
                        $ligne[$cle] = isset($colonnes[$cle]) ? ($valeurs[$colonnes[$cle]] ?? '') : '';
                    }
                    $lignes[] = $ligne;
                    if (count($lignes) > self::LIGNES_MAX) {
                        break 2;
                    }
                }
                break; // Seule la première feuille est lue.
            }
        } finally {
            $lecteur->close();
        }

        return $lignes;
    }

    /**
     * @param  list<string>  $entetes
     * @return array<string, int>
     */
    private function colonnes(array $entetes): array
    {
        $colonnes = [];
        foreach ($entetes as $index => $entete) {
            $cle = self::COLONNES[Str::lower(Str::ascii(trim(ltrim($entete, "\u{FEFF}"))))] ?? null;
            if ($cle !== null && ! isset($colonnes[$cle])) {
                $colonnes[$cle] = $index;
            }
        }

        $manquantes = array_diff(['departement', 'ine', 'email'], array_keys($colonnes));
        if ($manquantes !== []) {
            throw $this->erreur('Colonnes manquantes : '.implode(', ', $manquantes).'. La première ligne doit contenir : institut, departement, filiere, classe, INE, email.');
        }

        return $colonnes;
    }

    private function texte(mixed $valeur): string
    {
        return is_scalar($valeur) ? trim((string) $valeur) : '';
    }

    private function erreur(string $message): ApiException
    {
        return new ApiException($message, CodeErreur::FichierInvalide, 422);
    }
}

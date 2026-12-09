<?php

namespace App\Services;

use App\Enums\CodeErreur;
use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Options as OptionsCsv;
use OpenSpout\Reader\CSV\Reader as ReaderCsv;
use OpenSpout\Reader\XLSX\Reader as ReaderXlsx;
use Throwable;

/**
 * Lecture générique d'un fichier CSV (« ; » ou « , ») ou XLSX : la première ligne donne les en-têtes,
 * normalisés sans accents ni majuscules ; seule la première feuille est lue.
 */
final class LecteurTableur
{
    /** @return list<array<string, string>> lignes indexées par en-tête normalisé, plus « _ligne » */
    public function lire(UploadedFile $fichier, int $maximum = 1000): array
    {
        $extension = Str::lower($fichier->getClientOriginalExtension());
        $chemin = (string) $fichier->getRealPath();
        try {
            $lecteur = match ($extension) {
                'csv', 'txt' => $this->lecteurCsv($chemin),
                'xlsx' => new ReaderXlsx,
                default => throw $this->erreur('Format non reconnu : utilisez un fichier .csv ou .xlsx (modèle téléchargeable).'),
            };
            $lecteur->open($chemin);
            $lignes = [];
            $entetes = null;
            try {
                foreach ($lecteur->getSheetIterator() as $feuille) {
                    foreach ($feuille->getRowIterator() as $numero => $rangee) {
                        $valeurs = array_map(fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : ($v instanceof \DateTimeInterface ? $v->format('Y-m-d') : ''), $rangee->toArray());
                        if (implode('', $valeurs) === '') {
                            continue;
                        }
                        if ($entetes === null) {
                            $entetes = array_map(fn (string $e): string => Str::snake(Str::lower(Str::ascii(trim(ltrim($e, "\u{FEFF}"))))), $valeurs);

                            continue;
                        }
                        $ligne = ['_ligne' => (string) $numero];
                        foreach ($entetes as $i => $cle) {
                            $ligne[$cle] = $valeurs[$i] ?? '';
                        }
                        $lignes[] = $ligne;
                        if (count($lignes) > $maximum) {
                            throw $this->erreur('Le fichier dépasse '.$maximum.' lignes : découpez-le.');
                        }
                    }
                    break;
                }
            } finally {
                $lecteur->close();
            }
        } catch (ApiException $e) {
            throw $e;
        } catch (Throwable) {
            throw $this->erreur('Le fichier n\'a pas pu être lu : vérifiez qu\'il suit le modèle.');
        }
        if ($lignes === []) {
            throw $this->erreur('Le fichier ne contient aucune ligne de données.');
        }

        return $lignes;
    }

    private function lecteurCsv(string $chemin): ReaderCsv
    {
        $debut = (string) file_get_contents($chemin, false, null, 0, 4096);
        $premiere = strtok(ltrim($debut, "\xEF\xBB\xBF"), "\r\n") ?: '';

        return new ReaderCsv(new OptionsCsv(FIELD_DELIMITER: substr_count($premiere, ';') >= substr_count($premiere, ',') ? ';' : ','));
    }

    private function erreur(string $message): ApiException
    {
        return new ApiException($message, CodeErreur::FichierInvalide, 422);
    }
}

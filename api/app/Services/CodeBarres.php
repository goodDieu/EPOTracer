<?php

namespace App\Services;

/**
 * Code 128 (jeu B) sans dépendance : renvoie la suite des largeurs de barres et d'espaces,
 * rendue en HTML pour Dompdf (étiquettes de composants lisibles par une douchette).
 */
final class CodeBarres
{
    /** Motifs Code 128 (valeurs 0 à 106) : largeurs alternées barre / espace. */
    private const MOTIFS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213', '221312', '231212', '112232', '122132', '122231', '113222',
        '123122', '123221', '223211', '221132', '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321',
        '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313', '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121',
        '313121', '211331', '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111', '314111', '221411', '431111', '111224',
        '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141', '214121', '412121', '111143', '111341', '131141', '114113',
        '114311', '411113', '411311', '113141', '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    /** @return list<int> largeurs (modules), en commençant par une barre */
    public static function largeurs(string $texte): array
    {
        $texte = preg_replace('/[^\x20-\x7E]/', '?', $texte) ?? '';
        $valeurs = [104];
        foreach (str_split($texte) as $caractere) {
            $valeurs[] = ord($caractere) - 32;
        }
        $somme = 104;
        foreach (array_slice($valeurs, 1) as $position => $valeur) {
            $somme += $valeur * ($position + 1);
        }
        $valeurs[] = $somme % 103;
        $valeurs[] = 106;
        $largeurs = [];
        foreach ($valeurs as $valeur) {
            foreach (str_split(self::MOTIFS[$valeur]) as $chiffre) {
                $largeurs[] = (int) $chiffre;
            }
        }

        return $largeurs;
    }

    /** Barres en cellules de tableau (Dompdf), largeur d'un module en points. */
    public static function html(string $texte, float $module = 1.1, int $hauteur = 34): string
    {
        $cellules = '';
        foreach (self::largeurs($texte) as $i => $largeur) {
            $couleur = $i % 2 === 0 ? '#000' : '#fff';
            $cellules .= '<td style="width:'.round($largeur * $module, 2).'pt;background:'.$couleur.';height:'.$hauteur.'pt;padding:0"></td>';
        }

        return '<table style="border-collapse:collapse;margin:0 auto"><tr>'.$cellules.'</tr></table>';
    }
}

<?php

namespace App\Services\Fiches;

use App\Enums\NatureProjet;
use App\Enums\NiveauEtude;
use App\Enums\TypeProjet;
use App\Models\AnneeAcademique;
use App\Models\Etablissement;
use App\Models\Sujet;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;

/**
 * Fiche de projet au format du modèle officiel (IGIT) : en-tête ministère / logo / Burkina Faso,
 * puis les rubriques dans le même ordre et avec les mêmes titres. Exportée en PDF et en Word.
 */
final class FicheProjet
{
    /**
     * @return array<string, mixed>
     */
    public static function donnees(Sujet $sujet): array
    {
        $etablissement = Etablissement::courant();
        $institut = $sujet->departement->institut;
        $annee = AnneeAcademique::ouverte();
        $type = $sujet->type_projet;
        $contenu = $sujet->contenuFiche();

        $gauche = array_values(array_filter([
            $etablissement->ministere ? mb_strtoupper($etablissement->ministere) : null,
            $etablissement->secretariat,
            $etablissement->nom,
            $etablissement->direction,
            $etablissement->direction_adjointe,
            $institut ? $institut->nom.' ('.$institut->code.')' : $sujet->departement->nom,
        ]));

        return [
            'entete_gauche' => $gauche,
            'entete_droite' => [mb_strtoupper($etablissement->pays), $etablissement->devise ?? ''],
            'annee' => $annee ? 'Année universitaire '.str_replace('-', ' – ', $annee->libelle) : null,
            'intitule' => $type === TypeProjet::Pfe ? 'PROJET DE FIN D’ÉTUDES (PFE)' : 'PROJET DE FIN D’ANNÉE (PFA)',
            'titre' => $contenu['titre'],
            'auteurs' => implode(', ', $contenu['auteurs']),
            'nature' => NatureProjet::from((string) $contenu['nature'])->libelle(),
            'description' => (string) $contenu['description'],
            'objectif_general' => (string) $contenu['objectif_general'],
            'objectifs_specifiques' => $contenu['objectifs_specifiques'],
            'taches' => $contenu['taches'],
            'mots_cles' => implode(' ; ', $contenu['mots_cles']),
            'niveau_etude' => $contenu['niveau_etude'] ? NiveauEtude::from((string) $contenu['niveau_etude'])->libelle() : '',
            'profil' => $contenu['filiere'].($contenu['competences'] ? ' ('.$contenu['competences'].')' : ''),
            'bibliographies' => $contenu['bibliographies'],
            'logo' => self::logo($etablissement),
        ];
    }

    public static function pdf(Sujet $sujet): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('fiches.sujet', ['f' => self::donnees($sujet)])->render(), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** Fiche Word ; renvoie le chemin d'un fichier temporaire. */
    public static function docx(Sujet $sujet): string
    {
        $f = self::donnees($sujet);
        $word = new PhpWord;
        $word->setDefaultFontName('Times New Roman');
        $word->setDefaultFontSize(12);
        $section = $word->addSection(['marginTop' => 900, 'marginBottom' => 900, 'marginLeft' => 1000, 'marginRight' => 1000]);

        // En-tête : trois colonnes, comme le modèle.
        $table = $section->addTable(['width' => 100 * 50, 'unit' => 'pct']);
        $table->addRow();
        $centre = ['alignment' => Jc::CENTER, 'spaceAfter' => 0];
        $gras = ['bold' => true, 'size' => 10];
        $cellule = $table->addCell(4600);
        foreach ($f['entete_gauche'] as $i => $ligne) {
            if ($i > 0) {
                $cellule->addText('------------', $gras, $centre);
            }
            $cellule->addText((string) $ligne, $gras, $centre);
        }
        $logo = $table->addCell(1800);
        if ($f['logo'] !== null) {
            $logo->addImage($f['logo'], ['width' => 75, 'height' => 75, 'alignment' => Jc::CENTER]);
        }
        $droite = $table->addCell(3200);
        $droite->addText((string) $f['entete_droite'][0], $gras, $centre);
        $droite->addText('…………', ['size' => 10], $centre);
        $droite->addText((string) $f['entete_droite'][1], $gras, $centre);
        if ($f['annee']) {
            $droite->addTextBreak();
            $droite->addText((string) $f['annee'], ['bold' => true, 'size' => 11], $centre);
        }

        $section->addTextBreak();
        $section->addText((string) $f['intitule'], ['bold' => true, 'size' => 14], ['alignment' => Jc::CENTER, 'spaceAfter' => 240]);

        $justifie = ['alignment' => Jc::BOTH, 'spaceAfter' => 120];
        foreach (['Titre du projet' => $f['titre'], 'Auteur (s)' => $f['auteurs'], 'Type de projet' => $f['nature']] as $libelle => $valeur) {
            $run = $section->addTextRun($justifie);
            $run->addText($libelle.' : ', ['bold' => true, 'size' => 14]);
            $run->addText((string) $valeur, ['bold' => true, 'size' => 14]);
        }

        $section->addText('Résumé succinct', ['bold' => true, 'size' => 14], ['spaceBefore' => 120]);
        $sousTitre = ['bold' => true, 'size' => 14];
        $centreTitre = ['alignment' => Jc::CENTER, 'spaceBefore' => 160, 'spaceAfter' => 80];
        $section->addText('Description du projet', $sousTitre, $centreTitre);
        $section->addText((string) $f['description'], ['size' => 12], $justifie);
        $section->addText('Objectif général', $sousTitre, $centreTitre);
        $section->addText((string) $f['objectif_general'], ['size' => 12], $justifie);
        foreach (['Objectifs spécifiques' => $f['objectifs_specifiques'], 'Tâches à réaliser' => $f['taches']] as $titre => $elements) {
            $section->addText($titre, $sousTitre, $centreTitre);
            foreach ($elements as $element) {
                $section->addListItem((string) $element, 0, ['size' => 12], null, ['alignment' => Jc::BOTH]);
            }
        }
        foreach (['Mots clés :' => $f['mots_cles'], 'Niveau d’étude requis :' => $f['niveau_etude'], 'Profil cherché (ou Filière concernée) :' => $f['profil']] as $titre => $valeur) {
            $section->addText($titre, ['bold' => true, 'size' => 14], ['spaceBefore' => 160]);
            $section->addText((string) $valeur, ['size' => 12], $justifie);
        }
        $section->addText('Bibliographies :', ['bold' => true, 'size' => 14], ['spaceBefore' => 160]);
        foreach ($f['bibliographies'] as $i => $reference) {
            $section->addText('['.($i + 1).'] '.$reference, ['size' => 12], $justifie);
        }

        $chemin = tempnam(sys_get_temp_dir(), 'fiche').'.docx';
        IOFactory::createWriter($word, 'Word2007')->save($chemin);

        return $chemin;
    }

    /** Logo de l'établissement (ou celui de l'EPO par défaut). */
    private static function logo(Etablissement $etablissement): ?string
    {
        if ($etablissement->logo_chemin && Storage::disk('local')->exists($etablissement->logo_chemin)) {
            return Storage::disk('local')->path($etablissement->logo_chemin);
        }
        $defaut = resource_path('modeles/logo-par-defaut.jpeg');

        return is_file($defaut) ? $defaut : null;
    }
}

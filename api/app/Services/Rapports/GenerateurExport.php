<?php

namespace App\Services\Rapports;

use App\Enums\StatutExport;
use App\Models\Etablissement;
use App\Models\Export;
use App\Support\Fichiers;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Options as OptionsCsv;
use OpenSpout\Writer\CSV\Writer as WriterCsv;
use OpenSpout\Writer\XLSX\Writer as WriterXlsx;
use Throwable;

/** Produit le fichier d'un export (XLSX, CSV « ; » ou PDF à l'en-tête de l'établissement) dans le stockage privé. */
class GenerateurExport
{
    public const PDF_LIGNES_MAX = 3000;

    public function __construct(private readonly CatalogueRapports $catalogue) {}

    public function generer(Export $export): Export
    {
        try {
            $rapport = $this->catalogue->construire($export->utilisateur, $export->type);
            $nom = Str::slug($rapport['titre']).'-'.now()->format('Y-m-d-His').'.'.$export->format;
            $chemin = 'exports/'.$export->id.'.'.$export->format;
            // Production locale dans un fichier temporaire, puis dépôt sur le disque des fichiers (local ou S3).
            $absolu = tempnam(sys_get_temp_dir(), 'export').'.'.$export->format;
            try {
                $lignes = match ($export->format) {
                    'pdf' => $this->pdf($absolu, $rapport['titre'], $rapport['entetes'], $rapport['lignes']()),
                    default => $this->tableur($absolu, $export->format === 'xlsx', $rapport['entetes'], $rapport['lignes']()),
                };
                Fichiers::deposer($chemin, $absolu);
            } finally {
                @unlink($absolu);
            }
            $export->forceFill(['statut' => StatutExport::Pret, 'nom' => $nom, 'chemin' => $chemin, 'lignes' => $lignes, 'termine_le' => now()])->save();
        } catch (Throwable $e) {
            report($e);
            $export->forceFill(['statut' => StatutExport::Echec, 'erreur' => 'La génération a échoué. Réessayez ou contactez l\'administration.', 'termine_le' => now()])->save();
        }

        return $export;
    }

    /**
     * @param  list<string>  $entetes
     * @param  iterable<list<string|int|float|null>>  $lignes
     */
    private function tableur(string $chemin, bool $xlsx, array $entetes, iterable $lignes): int
    {
        $writer = $xlsx ? new WriterXlsx : new WriterCsv(new OptionsCsv(FIELD_DELIMITER: ';'));
        $writer->openToFile($chemin);
        $writer->addRow(Row::fromValuesWithStyle($entetes, (new Style)->withFontBold(true)));
        $n = 0;
        foreach ($lignes as $ligne) {
            $writer->addRow(Row::fromValues($ligne));
            $n++;
        }
        $writer->close();

        return $n;
    }

    /**
     * @param  list<string>  $entetes
     * @param  iterable<list<string|int|float|null>>  $lignes
     */
    private function pdf(string $chemin, string $titre, array $entetes, iterable $lignes): int
    {
        $tableau = [];
        foreach ($lignes as $ligne) {
            $tableau[] = $ligne;
            if (count($tableau) >= self::PDF_LIGNES_MAX) {
                break;
            }
        }
        $etablissement = Etablissement::query()->first();
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('rapports.tableau', [
            'titre' => $titre, 'entetes' => $entetes, 'lignes' => $tableau, 'tronque' => count($tableau) >= self::PDF_LIGNES_MAX,
            'etablissement' => $etablissement->nom ?? 'EPOTracer', 'pays' => $etablissement->pays ?? '', 'logo' => $this->logo($etablissement),
            'date' => now()->format('d/m/Y à H:i'),
        ])->render(), 'UTF-8');
        $pdf->setPaper('A4', count($entetes) > 6 ? 'landscape' : 'portrait');
        $pdf->render();
        $pdf->addInfo('Title', $titre);
        $canvas = $pdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 90, $canvas->get_height() - 28, 'Page {PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans') ?? 'DejaVu Sans', 7, [0.4, 0.4, 0.4]);
        file_put_contents($chemin, (string) $pdf->output());

        return count($tableau);
    }

    private function logo(?Etablissement $etablissement): ?string
    {
        $fichier = Fichiers::copieLocale($etablissement?->logo_chemin) ?? resource_path('modeles/logo-par-defaut.jpeg');
        if (! is_file($fichier)) {
            return null;
        }
        $type = mime_content_type($fichier) ?: 'image/jpeg';

        return 'data:'.$type.';base64,'.base64_encode((string) file_get_contents($fichier));
    }
}

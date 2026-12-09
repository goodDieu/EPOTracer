<?php

namespace App\Services;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Options as OptionsCsv;
use OpenSpout\Writer\CSV\Writer as WriterCsv;
use OpenSpout\Writer\XLSX\Writer as WriterXlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports CSV (séparateur « ; », compatible Excel français) et XLSX, envoyés en flux.
 */
final class Tableur
{
    /**
     * @param  list<string>  $entetes
     * @param  iterable<list<string|int|float|null>>  $lignes
     */
    public static function telecharger(string $format, string $nomFichier, array $entetes, iterable $lignes): StreamedResponse
    {
        $xlsx = $format === 'xlsx';
        $nom = $nomFichier.'.'.($xlsx ? 'xlsx' : 'csv');

        return response()->streamDownload(function () use ($xlsx, $entetes, $lignes): void {
            $writer = $xlsx ? new WriterXlsx : new WriterCsv(new OptionsCsv(FIELD_DELIMITER: ';'));
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValuesWithStyle($entetes, (new Style)->withFontBold(true)));
            foreach ($lignes as $ligne) {
                $writer->addRow(Row::fromValues($ligne));
            }
            $writer->close();
        }, $nom, [
            'Content-Type' => $xlsx
                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                : 'text/csv; charset=UTF-8',
        ]);
    }
}

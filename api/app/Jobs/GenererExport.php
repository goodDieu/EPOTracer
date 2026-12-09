<?php

namespace App\Jobs;

use App\Enums\StatutExport;
use App\Models\Export;
use App\Notifications\Alerte;
use App\Services\Rapports\GenerateurExport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Génère un export volumineux en tâche de fond, puis prévient son auteur. */
class GenererExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public readonly string $exportId) {}

    public function handle(GenerateurExport $generateur): void
    {
        $export = Export::with('utilisateur')->find($this->exportId);
        if ($export === null || $export->statut !== StatutExport::EnAttente) {
            return;
        }
        $export = $generateur->generer($export);
        $pret = $export->statut === StatutExport::Pret;
        $export->utilisateur->notify(new Alerte($pret ? 'Export prêt' : 'Export en échec',
            $pret ? '« '.$export->nom.' » ('.$export->lignes.' lignes) est prêt à être téléchargé.' : 'La génération de votre export a échoué.', '/exports', $pret ? 'file-down' : 'circle-x'));
    }
}

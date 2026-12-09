<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ActionAudit;
use App\Enums\StatutExport;
use App\Http\Controllers\Controller;
use App\Jobs\GenererExport;
use App\Models\Export;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use App\Services\Rapports\CatalogueRapports;
use App\Services\Rapports\GenerateurExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module de rapports : chaque profil exporte les listes de son périmètre en Excel, CSV ou PDF.
 * Au-delà de SEUIL_FILE lignes, l'export part en file d'attente et l'auteur est notifié quand il est prêt.
 */
class RapportController extends Controller
{
    public const SEUIL_FILE = 500;

    public function __construct(private readonly CatalogueRapports $catalogue) {}

    public function types(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->catalogue->disponibles($this->moi($request))]);
    }

    public function creer(Request $request, GenerateurExport $generateur, JournalAuditService $journal): JsonResponse
    {
        $moi = $this->moi($request);
        $donnees = $request->validate(['type' => ['required', 'string', Rule::in(array_keys(CatalogueRapports::RAPPORTS))], 'format' => ['required', 'in:xlsx,csv,pdf']]);
        abort_unless($this->catalogue->autorise($moi, (string) $donnees['type']), 403);
        $export = Export::create(['utilisateur_id' => $moi->id, 'type' => $donnees['type'], 'format' => $donnees['format'], 'statut' => StatutExport::EnAttente]);
        $export->setRelation('utilisateur', $moi);
        $journal->enregistrer(ActionAudit::ExportRapport, $moi, null, CatalogueRapports::RAPPORTS[(string) $donnees['type']]['libelle'].' ('.strtoupper((string) $donnees['format']).')');
        $volume = $this->catalogue->construire($moi, (string) $donnees['type'])['compte']();
        if ($volume > (int) config('securite.seuil_export_file', self::SEUIL_FILE)) {
            GenererExport::dispatch($export->id);

            return response()->json(['message' => 'Export volumineux ('.$volume.' lignes) : vous serez prévenu dès qu\'il sera prêt.', 'data' => $this->format($export)], 202);
        }
        $export = $generateur->generer($export);
        abort_if($export->statut === StatutExport::Echec, 500, (string) $export->erreur);

        return response()->json(['message' => 'Export prêt.', 'data' => $this->format($export)], 201);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => Export::where('utilisateur_id', $this->moi($request)->id)->latest()->limit(50)->get()->map(fn (Export $e): array => $this->format($e))->values()]);
    }

    public function telecharger(Request $request, Export $export): StreamedResponse
    {
        abort_unless($export->utilisateur_id === $this->moi($request)->id, 403);
        abort_unless($export->statut === StatutExport::Pret && $export->chemin !== null && Storage::disk('local')->exists($export->chemin), 404);
        $types = ['xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'csv' => 'text/csv; charset=UTF-8', 'pdf' => 'application/pdf'];

        return Storage::disk('local')->download($export->chemin, $export->nom ?? 'export.'.$export->format, ['Content-Type' => $types[$export->format] ?? 'application/octet-stream']);
    }

    /** @return array<string, mixed> */
    private function format(Export $e): array
    {
        return [
            'id' => $e->id, 'type' => ['code' => $e->type, 'libelle' => CatalogueRapports::RAPPORTS[$e->type]['libelle'] ?? $e->type], 'format' => $e->format,
            'statut' => ['code' => $e->statut->value, 'libelle' => $e->statut->libelle()], 'nom' => $e->nom, 'lignes' => $e->lignes, 'erreur' => $e->erreur,
            'date' => $e->created_at->toIso8601String(), 'termine_le' => $e->termine_le?->toIso8601String(),
        ];
    }

    private function moi(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

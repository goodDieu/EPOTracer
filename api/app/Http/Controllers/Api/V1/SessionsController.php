<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ActionAudit;
use App\Http\Controllers\Controller;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sessions ouvertes de l'utilisateur (pilote « database ») : appareil, adresse IP, dernière activité.
 * L'identifiant de session n'est jamais exposé : on manipule son empreinte SHA-256.
 */
class SessionsController extends Controller
{
    public function __construct(private readonly JournalAuditService $journal) {}

    public function index(Request $request): JsonResponse
    {
        $actuelle = $request->session()->getId();
        $sessions = DB::table('sessions')->where('user_id', $this->moi($request)->id)->orderByDesc('last_activity')->get();

        return response()->json(['data' => $sessions->map(fn (object $s): array => [
            'id' => hash('sha256', (string) $s->id),
            'appareil' => self::appareil((string) ($s->user_agent ?? '')),
            'adresse_ip' => $s->ip_address,
            'derniere_activite' => Carbon::createFromTimestamp((int) $s->last_activity)->toIso8601String(),
            'actuelle' => $s->id === $actuelle,
        ])->values()]);
    }

    public function destroy(Request $request, string $empreinte): JsonResponse
    {
        $moi = $this->moi($request);
        $cible = DB::table('sessions')->where('user_id', $moi->id)->pluck('id')->first(fn (string $id): bool => hash_equals(hash('sha256', $id), $empreinte));
        abort_if($cible === null, 404);
        abort_if($cible === $request->session()->getId(), 409, 'Pour fermer la session en cours, utilisez « Se déconnecter ».');
        DB::table('sessions')->where('id', $cible)->delete();
        $this->journal->enregistrer(ActionAudit::RevocationSession, $moi, $moi);

        return response()->json(['message' => 'Session fermée.']);
    }

    public function destroyAutres(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $nombre = DB::table('sessions')->where('user_id', $moi->id)->where('id', '!=', $request->session()->getId())->delete();
        if ($nombre > 0) {
            $this->journal->enregistrer(ActionAudit::RevocationSession, $moi, $moi, apres: ['sessions' => $nombre]);
        }

        return response()->json(['message' => $nombre > 0 ? $nombre.' autre(s) session(s) fermée(s).' : 'Aucune autre session ouverte.']);
    }

    /** « Chrome sur Windows » à partir de l'agent utilisateur. */
    public static function appareil(string $agent): string
    {
        $navigateur = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'Chromium/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Navigateur',
        };
        $systeme = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'système inconnu',
        };

        return $navigateur.' sur '.$systeme;
    }

    private function moi(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

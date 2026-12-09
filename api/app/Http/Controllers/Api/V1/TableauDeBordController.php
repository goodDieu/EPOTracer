<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StatutMembre;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\JournalAuditResource;
use App\Models\Equipe;
use App\Models\JournalAudit;
use App\Models\MembreEquipe;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tableau de bord personnel, construit à partir des données de l'utilisateur.
 * Les indicateurs des phases suivantes (dépenses, rencontres, échéances) valent null tant qu'ils n'existent pas.
 */
class TableauDeBordController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $request->user();

        $equipe = null;
        $invitations = 0;
        $equipeIds = [];
        if ($moi->type_profil === TypeProfil::Etudiant) {
            $equipe = Equipe::actives()->whereHas('membres', fn (Builder $q) => $q->where('etudiant_id', $moi->id))
                ->with(['membres.etudiant', 'chef.etudiant'])->latest()->first();
            $invitations = MembreEquipe::where('etudiant_id', $moi->id)->where('statut', StatutMembre::EnAttente)->count();
            $equipeIds = MembreEquipe::where('etudiant_id', $moi->id)->pluck('equipe_id')->all();
        }

        $activite = JournalAudit::query()
            ->where(fn (Builder $q) => $q->where('utilisateur_id', $moi->id)
                ->orWhere(fn (Builder $s) => $s->where('sujet_type', 'Equipe')->whereIn('sujet_id', $equipeIds)))
            ->whereNotIn('action', ['CONNEXION', 'DECONNEXION'])
            ->latest('id')->limit(8)->get();

        return response()->json(['data' => [
            'etat_projets' => [
                'statut' => $equipe ? 'EQUIPE_FORMEE' : ($invitations > 0 ? 'INVITATION' : 'SANS_EQUIPE'),
                'equipe' => $equipe ? [
                    'id' => $equipe->id,
                    'nom' => $equipe->nom,
                    'membres' => $equipe->membres->count(),
                    'chef' => $equipe->chef?->etudiant->nom_complet,
                    'type_projet' => $equipe->type_projet->libelle(),
                ] : null,
                'invitations_en_attente' => $invitations,
                'projet' => null,
            ],
            'taux_reemploi' => null,
            'depense_reelle' => null,
            'rencontres' => null,
            'activite_recente' => $activite->map(fn (JournalAudit $e): array => [
                'id' => $e->id,
                'phrase' => JournalAuditResource::phrase($e),
                'date' => $e->created_at->toIso8601String(),
            ])->values(),
            'prochaines_echeances' => [],
        ]]);
    }
}

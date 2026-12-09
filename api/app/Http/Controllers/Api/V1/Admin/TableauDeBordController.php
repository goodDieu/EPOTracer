<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\JournalAuditResource;
use App\Models\AnneeAcademique;
use App\Models\Departement;
use App\Models\EtudiantAutorise;
use App\Models\JournalAudit;
use App\Models\Laboratoire;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Tableau de bord de l'administration. */
class TableauDeBordController extends Controller
{
    public function __invoke(): JsonResponse
    {
        Gate::authorize('administrer');

        $parStatut = Utilisateur::toBase()->selectRaw('statut, count(*) as total')->whereNull('deleted_at')->groupBy('statut')->pluck('total', 'statut');
        $parProfil = Utilisateur::toBase()->selectRaw('type_profil, count(*) as total')->whereNull('deleted_at')->groupBy('type_profil')->pluck('total', 'type_profil');
        $annee = AnneeAcademique::ouverte();

        $enAttente = Utilisateur::where('statut', StatutCompte::EnAttenteActivation)->latest()->limit(5)->get();
        $invitationsExpirees = Utilisateur::where('doit_changer_mot_de_passe', true)->where('mot_de_passe_expire_le', '<', now())->count();

        return response()->json(['data' => [
            'comptes' => [
                'total' => (int) $parStatut->sum(),
                'par_statut' => collect(StatutCompte::cases())->map(fn (StatutCompte $s): array => [
                    'code' => $s->value, 'libelle' => $s->libelle(), 'total' => (int) ($parStatut[$s->value] ?? 0),
                ])->values(),
                'par_profil' => collect(TypeProfil::cases())->map(fn (TypeProfil $p): array => [
                    'code' => $p->value, 'libelle' => $p->libelle(), 'total' => (int) ($parProfil[$p->value] ?? 0),
                ])->values(),
                'invitations_expirees' => $invitationsExpirees,
            ],
            'en_attente' => $enAttente->map(fn (Utilisateur $u): array => [
                'id' => $u->id, 'nom_complet' => $u->nom_complet, 'profil' => $u->type_profil->libelle(), 'depuis' => $u->created_at->toIso8601String(),
            ])->values(),
            'liste_officielle' => [
                'total' => EtudiantAutorise::count(),
                'inscrits' => EtudiantAutorise::whereNotNull('utilisateur_id')->count(),
            ],
            'organisation' => [
                'departements' => Departement::count(),
                'departements_sans_chef' => Departement::doesntHave('chefActuel')->count(),
                'laboratoires' => Laboratoire::count(),
                'annee_ouverte' => $annee?->libelle,
            ],
            'activite_recente' => JournalAudit::query()->latest('id')->limit(8)->get()
                ->map(fn (JournalAudit $e): array => ['id' => $e->id, 'phrase' => JournalAuditResource::phrase($e), 'date' => $e->created_at->toIso8601String()])
                ->values(),
            'prochaines_echeances' => [],
        ]]);
    }
}

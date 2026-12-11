<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StatutProjet;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProjetResource;
use App\Models\HistoriqueEtat;
use App\Models\Projet;
use App\Models\Utilisateur;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProjetController extends Controller
{
    /**
     * Projets visibles selon le rôle : les siens (étudiant), encadrés (enseignant), du département (chef),
     * du laboratoire (responsable), parrainés (entreprise), tous (administration).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['statut' => ['nullable', Rule::enum(StatutProjet::class)], 'portee' => ['nullable', 'in:encadres,departement']]);
        $moi = $this->utilisateur($request);
        $requete = Projet::with(ProjetResource::relations());

        $requete->where(function (Builder $q) use ($moi, $request): void {
            match (true) {
                $moi->estAdministrateur() => $q->whereRaw('true'),
                $moi->type_profil === TypeProfil::Etudiant => $q->whereHas('equipe.membres', fn (Builder $m) => $m->where('etudiant_id', $moi->id)),
                $moi->type_profil === TypeProfil::Enseignant && $request->query('portee') === 'departement' && $moi->departementDirigeId() !== null => $q->where('departement_id', $moi->departementDirigeId()),
                $moi->type_profil === TypeProfil::Enseignant => $q->whereHas('sujet.encadrements', fn (Builder $e) => $e->where('enseignant_id', $moi->id)),
                $moi->type_profil === TypeProfil::ResponsableLaboratoire => $q->whereIn('laboratoire_id', $moi->laboratoires()->pluck('laboratoires.id')),
                $moi->type_profil === TypeProfil::Entreprise => $q->where('entreprise_parrain_id', $moi->representant?->entreprise_id),
                default => $q->whereRaw('false'),
            };
        });
        if ($request->filled('statut')) {
            $requete->where('statut', $request->query('statut'));
        }
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->where(fn (Builder $q) => $q->where('titre', 'ilike', $motif)->orWhereHas('equipe', fn (Builder $e) => $e->where('nom', 'ilike', $motif)));
        }

        return ProjetResource::collection(Listes::trier($requete, $request, ['titre', 'date_affectation', 'created_at'], '-created_at')->paginate(Listes::parPage($request)));
    }

    public function show(Projet $projet): JsonResponse
    {
        Gate::authorize('view', $projet);
        $projet->load(ProjetResource::relations());

        return response()->json(['data' => [
            ...(new ProjetResource($projet))->resolve(),
            'historique' => $projet->historique()->with('auteur')->get()->map(fn (HistoriqueEtat $h): array => [
                'date' => $h->created_at->toIso8601String(),
                'auteur' => $h->auteur?->nom_complet,
                'etat' => StatutProjet::tryFrom($h->etat_apres)?->libelle() ?? $h->etat_apres,
                'commentaire' => $h->commentaire,
            ])->values(),
            'permissions' => [
                'piloter' => Gate::allows('piloter', $projet),
                'contribuer' => Gate::allows('contribuer', $projet),
                'encadrer' => Gate::allows('encadrer', $projet),
                'diriger' => Gate::allows('diriger', $projet),
            ],
        ]]);
    }

    /** Projets clôturés et publiés du département : consultables, et repris par une équipe (idée de continuation). */
    public function anterieurs(Request $request): AnonymousResourceCollection
    {
        $moi = $this->utilisateur($request);
        abort_if($moi->type_profil === TypeProfil::Entreprise, 403);
        // Base de connaissances commune : projets publiés de tous les départements.
        $requete = Projet::with(ProjetResource::relations())->where('statut', StatutProjet::Cloture)->where('publie_base_connaissances', true)
            ->when($request->filled('departement_id'), fn (Builder $q) => $q->where('departement_id', $request->query('departement_id')));
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->where(fn (Builder $q) => $q->where('titre', 'ilike', $motif)->orWhereHas('sujet', fn (Builder $s) => $s->whereRaw('mots_cles::text ilike ?', [$motif])));
        }

        return ProjetResource::collection(Listes::trier($requete, $request, ['titre', 'publie_le'], '-publie_le')->paginate(Listes::parPage($request)));
    }

    private function utilisateur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

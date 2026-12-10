<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Comptes\CreerCompte;
use App\Actions\Comptes\GererCompte;
use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CompteRequest;
use App\Http\Resources\Admin\CompteResource;
use App\Models\Utilisateur;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CompteController extends Controller
{
    public function __construct(private readonly GererCompte $gestion) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Utilisateur::class);
        $request->validate([
            'profil' => ['nullable', Rule::enum(TypeProfil::class)],
            'statut' => ['nullable', Rule::enum(StatutCompte::class)],
            'departement_id' => ['nullable', 'uuid'],
        ]);

        $requete = Utilisateur::with(CompteResource::relations());
        if ($request->filled('profil')) {
            $requete->where('type_profil', $request->query('profil'));
        }
        if ($request->filled('statut')) {
            $requete->where('statut', $request->query('statut'));
        }
        if ($request->filled('departement_id')) {
            $departementId = $request->query('departement_id');
            $requete->where(fn (Builder $q) => $q
                ->whereHas('etudiant', fn (Builder $e) => $e->where('departement_id', $departementId))
                ->orWhereHas('enseignant', fn (Builder $e) => $e->where('departement_id', $departementId)));
        }
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->where(fn (Builder $q) => $q
                ->whereAny(['nom', 'prenom', 'email'], 'ilike', $motif)
                ->orWhereRaw("concat(prenom, ' ', nom) ilike ?", [$motif])
                ->orWhereHas('etudiant', fn (Builder $e) => $e->where('ine', 'ilike', $motif)));
        }

        return CompteResource::collection(
            Listes::trier($requete, $request, ['nom', 'prenom', 'email', 'created_at', 'derniere_connexion'], 'nom')->paginate(Listes::parPage($request)),
        );
    }

    /** Nombre de comptes par statut (badges de l'écran et du menu). */
    public function compteurs(): JsonResponse
    {
        Gate::authorize('viewAny', Utilisateur::class);
        $parStatut = Utilisateur::toBase()->selectRaw('statut, count(*) as total')->groupBy('statut')->pluck('total', 'statut');

        return response()->json(['data' => collect(StatutCompte::cases())->mapWithKeys(
            fn (StatutCompte $s): array => [$s->value => (int) ($parStatut[$s->value] ?? 0)],
        )]);
    }

    public function store(CompteRequest $request, CreerCompte $creer): JsonResponse
    {
        Gate::authorize('create', Utilisateur::class);
        $compte = $creer($request->validated(), $this->acteur($request));

        return (new CompteResource($compte->load(CompteResource::relations())))
            ->additional(['message' => 'Compte créé. L\'invitation part dans quelques instants vers '.$compte->email.'.'])
            ->response()->setStatusCode(201);
    }

    public function show(Utilisateur $compte): CompteResource
    {
        Gate::authorize('view', $compte);

        return new CompteResource($compte->load(CompteResource::relations()));
    }

    public function update(CompteRequest $request, Utilisateur $compte): CompteResource
    {
        Gate::authorize('update', $compte);

        return new CompteResource($this->gestion->modifier($compte, $request->validated(), $this->acteur($request))->load(CompteResource::relations()));
    }

    public function statut(Request $request, Utilisateur $compte): CompteResource
    {
        Gate::authorize('changerStatut', $compte);
        $donnees = $request->validate(['statut' => ['required', Rule::in([StatutCompte::Actif->value, StatutCompte::Desactive->value])]]);

        return new CompteResource($this->gestion->changerStatut($compte, StatutCompte::from($donnees['statut']), $this->acteur($request))->load(CompteResource::relations()));
    }

    public function renvoyerInvitation(Request $request, Utilisateur $compte): CompteResource
    {
        Gate::authorize('update', $compte);

        return (new CompteResource($this->gestion->renvoyerInvitation($compte, $this->acteur($request))->load(CompteResource::relations())))
            ->additional(['message' => 'Invitation renvoyée. Le mot de passe provisoire est de nouveau valable 7 jours.']);
    }

    public function destroy(Request $request, Utilisateur $compte): Response
    {
        Gate::authorize('delete', $compte);
        $this->gestion->supprimer($compte, $this->acteur($request));

        return response()->noContent();
    }

    private function acteur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

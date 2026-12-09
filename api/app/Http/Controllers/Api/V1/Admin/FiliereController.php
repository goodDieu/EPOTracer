<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FiliereRequest;
use App\Http\Resources\Admin\FiliereResource;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Utilisateur;
use App\Services\GestionOrganisation;
use App\Support\Listes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class FiliereController extends Controller
{
    public function __construct(private readonly GestionOrganisation $organisation) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Filiere::class);
        $requete = Filiere::with('departement')->withCount('classes');
        if ($request->filled('departement_id')) {
            $requete->where('departement_id', $request->query('departement_id'));
        }
        if ($request->filled('q')) {
            $requete->where('nom', 'ilike', Listes::motif((string) $request->query('q')));
        }

        return FiliereResource::collection(Listes::trier($requete, $request, ['nom'], 'nom')->paginate(Listes::parPage($request)));
    }

    public function store(FiliereRequest $request): FiliereResource
    {
        Gate::authorize('create', Filiere::class);

        return new FiliereResource($this->organisation->creer(new Filiere, $request->validated(), $this->acteur($request))->load('departement'));
    }

    public function update(FiliereRequest $request, Filiere $filiere): FiliereResource
    {
        Gate::authorize('update', $filiere);

        return new FiliereResource($this->organisation->modifier($filiere, $request->validated(), $this->acteur($request))->load('departement'));
    }

    public function destroy(Request $request, Filiere $filiere): Response
    {
        Gate::authorize('delete', $filiere);
        $this->organisation->supprimer($filiere, $this->acteur($request), [
            'classe(s)' => $filiere->classes()->count(),
            'étudiant(s)' => Etudiant::where('filiere_id', $filiere->id)->count(),
        ]);

        return response()->noContent();
    }

    private function acteur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

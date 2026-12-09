<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ClasseRequest;
use App\Http\Resources\Admin\ClasseResource;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\EtudiantAutorise;
use App\Models\Utilisateur;
use App\Services\GestionOrganisation;
use App\Support\Listes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ClasseController extends Controller
{
    public function __construct(private readonly GestionOrganisation $organisation) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Classe::class);
        $requete = Classe::with(['departement', 'filiere']);
        foreach (['departement_id', 'filiere_id'] as $filtre) {
            if ($request->filled($filtre)) {
                $requete->where($filtre, $request->query($filtre));
            }
        }
        if ($request->filled('q')) {
            $requete->where('nom', 'ilike', Listes::motif((string) $request->query('q')));
        }

        return ClasseResource::collection(Listes::trier($requete, $request, ['nom'], 'nom')->paginate(Listes::parPage($request)));
    }

    public function store(ClasseRequest $request): ClasseResource
    {
        Gate::authorize('create', Classe::class);

        return new ClasseResource($this->organisation->creer(new Classe, $request->validated(), $this->acteur($request))->load(['departement', 'filiere']));
    }

    public function update(ClasseRequest $request, Classe $classe): ClasseResource
    {
        Gate::authorize('update', $classe);

        return new ClasseResource($this->organisation->modifier($classe, $request->validated(), $this->acteur($request))->load(['departement', 'filiere']));
    }

    public function destroy(Request $request, Classe $classe): Response
    {
        Gate::authorize('delete', $classe);
        $this->organisation->supprimer($classe, $this->acteur($request), [
            'étudiant(s)' => Etudiant::where('classe_id', $classe->id)->count(),
            'ligne(s) de la liste officielle' => EtudiantAutorise::where('classe_id', $classe->id)->count(),
        ]);

        return response()->noContent();
    }

    private function acteur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

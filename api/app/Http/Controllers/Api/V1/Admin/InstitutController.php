<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InstitutRequest;
use App\Http\Resources\Admin\InstitutResource;
use App\Models\Institut;
use App\Models\Utilisateur;
use App\Services\GestionOrganisation;
use App\Support\Listes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class InstitutController extends Controller
{
    public function __construct(private readonly GestionOrganisation $organisation) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Institut::class);
        $requete = Institut::withCount('departements');
        if ($request->filled('q')) {
            $requete->whereAny(['nom', 'code'], 'ilike', Listes::motif((string) $request->query('q')));
        }

        return InstitutResource::collection(Listes::trier($requete, $request, ['nom', 'code'], 'nom')->paginate(Listes::parPage($request)));
    }

    public function store(InstitutRequest $request): InstitutResource
    {
        Gate::authorize('create', Institut::class);

        return new InstitutResource($this->organisation->creer(new Institut, $request->validated(), $this->acteur($request)));
    }

    public function update(InstitutRequest $request, Institut $institut): InstitutResource
    {
        Gate::authorize('update', $institut);

        return new InstitutResource($this->organisation->modifier($institut, $request->validated(), $this->acteur($request)));
    }

    public function destroy(Request $request, Institut $institut): Response
    {
        Gate::authorize('delete', $institut);
        $this->organisation->supprimer($institut, $this->acteur($request), ['département(s)' => $institut->departements()->count()]);

        return response()->noContent();
    }

    private function acteur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

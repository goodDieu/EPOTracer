<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Admin\DepartementController;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\ClasseResource;
use App\Http\Resources\Admin\DepartementResource;
use App\Http\Resources\Admin\FiliereResource;
use App\Models\Classe;
use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\EtudiantAutorise;
use App\Models\Filiere;
use App\Models\Utilisateur;
use App\Services\GestionOrganisation;
use App\Services\JournalAuditService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Le chef de département administre son département : règles des équipes, filières et classes. */
class DepartementChefController extends Controller
{
    public function __construct(private readonly GestionOrganisation $organisation) {}

    public function show(Request $request): DepartementResource
    {
        return new DepartementResource($this->departement($request)->load(['institut', 'chefActuel.enseignant', 'regles']));
    }

    public function regles(Request $request, DepartementController $admin, JournalAuditService $journal): DepartementResource
    {
        return $admin->regles($request, $this->departement($request), $journal);
    }

    public function filieres(Request $request): AnonymousResourceCollection
    {
        return FiliereResource::collection(Filiere::with('departement')->withCount('classes')->where('departement_id', $this->departement($request)->id)->orderBy('nom')->get());
    }

    public function enregistrerFiliere(Request $request, ?Filiere $filiere = null): FiliereResource
    {
        $departement = $this->departement($request);
        if ($filiere !== null) {
            Gate::authorize('update', $filiere);
        }
        $donnees = $request->validate([
            'nom' => [$filiere ? 'sometimes' : 'required', 'string', 'max:150', Rule::unique('filieres', 'nom')->where('departement_id', $departement->id)->ignore($filiere?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $filiere = $filiere === null
            ? $this->organisation->creer(new Filiere, [...$donnees, 'departement_id' => $departement->id], $this->moi($request))
            : $this->organisation->modifier($filiere, $donnees, $this->moi($request));

        return new FiliereResource($filiere->load('departement'));
    }

    public function supprimerFiliere(Request $request, Filiere $filiere): Response
    {
        Gate::authorize('delete', $filiere);
        $this->organisation->supprimer($filiere, $this->moi($request), ['classe(s)' => $filiere->classes()->count(), 'étudiant(s)' => Etudiant::where('filiere_id', $filiere->id)->count()]);

        return response()->noContent();
    }

    public function classes(Request $request): AnonymousResourceCollection
    {
        return ClasseResource::collection(Classe::with('departement', 'filiere')->where('departement_id', $this->departement($request)->id)->orderBy('filiere_id')->orderBy('nom')->get());
    }

    public function enregistrerClasse(Request $request, ?Classe $classe = null): ClasseResource
    {
        $departement = $this->departement($request);
        if ($classe !== null) {
            Gate::authorize('update', $classe);
        }
        // Une classe appartient à une filière du département ; son nom n'est unique que dans cette filière.
        $filiereId = $request->input('filiere_id', $classe?->filiere_id);
        $donnees = $request->validate([
            'filiere_id' => [$classe ? 'sometimes' : 'required', 'uuid', Rule::exists('filieres', 'id')->where('departement_id', $departement->id)],
            'nom' => [$classe ? 'sometimes' : 'required', 'string', 'max:100', Rule::unique('classes', 'nom')->where('filiere_id', $filiereId)->ignore($classe?->id)],
        ], [
            'filiere_id.required' => 'Choisissez la filière de la classe.',
            'nom.unique' => 'Cette filière a déjà une classe de ce nom.',
        ]);
        $classe = $classe === null
            ? $this->organisation->creer(new Classe, [...$donnees, 'departement_id' => $departement->id], $this->moi($request))
            : $this->organisation->modifier($classe, $donnees, $this->moi($request));

        return new ClasseResource($classe->load('departement', 'filiere'));
    }

    public function supprimerClasse(Request $request, Classe $classe): Response
    {
        Gate::authorize('delete', $classe);
        $this->organisation->supprimer($classe, $this->moi($request), [
            'étudiant(s)' => Etudiant::where('classe_id', $classe->id)->count(),
            'ligne(s) de la liste officielle' => EtudiantAutorise::where('classe_id', $classe->id)->count(),
        ]);

        return response()->noContent();
    }

    private function departement(Request $request): Departement
    {
        $id = $this->moi($request)->departementDirigeId();
        abort_if($id === null, 403);

        return Departement::query()->findOrFail($id);
    }

    private function moi(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

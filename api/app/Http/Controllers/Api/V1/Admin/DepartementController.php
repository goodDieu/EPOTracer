<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Organisation\DesignerChefDepartement;
use App\Enums\ActionAudit;
use App\Enums\TypeProjet;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DepartementRequest;
use App\Http\Resources\Admin\DepartementResource;
use App\Models\Departement;
use App\Models\Enseignant;
use App\Models\EtudiantAutorise;
use App\Models\RegleDepartement;
use App\Models\Utilisateur;
use App\Services\GestionOrganisation;
use App\Services\JournalAuditService;
use App\Support\Listes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DepartementController extends Controller
{
    public function __construct(private readonly GestionOrganisation $organisation) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Departement::class);
        $requete = Departement::with(['institut', 'chefActuel.enseignant', 'regles'])->withCount(['filieres', 'classes']);
        if ($request->filled('institut_id')) {
            $requete->where('institut_id', $request->query('institut_id'));
        }
        if ($request->filled('q')) {
            $requete->whereAny(['nom', 'code'], 'ilike', Listes::motif((string) $request->query('q')));
        }

        return DepartementResource::collection(Listes::trier($requete, $request, ['nom', 'code'], 'nom')->paginate(Listes::parPage($request)));
    }

    public function store(DepartementRequest $request): DepartementResource
    {
        Gate::authorize('create', Departement::class);
        $departement = $this->organisation->creer(new Departement, $request->validated(), $this->acteur($request));

        return new DepartementResource($departement->load(['institut', 'chefActuel.enseignant']));
    }

    public function update(DepartementRequest $request, Departement $departement): DepartementResource
    {
        Gate::authorize('update', $departement);
        $this->organisation->modifier($departement, $request->validated(), $this->acteur($request));

        return new DepartementResource($departement->load(['institut', 'chefActuel.enseignant']));
    }

    public function destroy(Request $request, Departement $departement): Response
    {
        Gate::authorize('delete', $departement);
        $this->organisation->supprimer($departement, $this->acteur($request), [
            'filière(s)' => $departement->filieres()->count(),
            'classe(s)' => $departement->classes()->count(),
            'enseignant(s)' => Enseignant::where('departement_id', $departement->id)->count(),
            'étudiant(s) de la liste officielle' => EtudiantAutorise::where('departement_id', $departement->id)->count(),
        ]);

        return response()->noContent();
    }

    public function designerChef(Request $request, Departement $departement, DesignerChefDepartement $designer): DepartementResource
    {
        Gate::authorize('update', $departement);
        $donnees = $request->validate([
            'enseignant_id' => ['required', 'uuid'],
            'date_debut' => ['nullable', 'date'],
        ]);

        $designer($departement, (string) $donnees['enseignant_id'], $donnees['date_debut'] ?? null, $this->acteur($request));

        return new DepartementResource($departement->load(['institut', 'chefActuel.enseignant']));
    }

    /** Taille maximale des équipes par type de projet (PFA, PFE). */
    public function regles(Request $request, Departement $departement, JournalAuditService $journal): DepartementResource
    {
        Gate::authorize('update', $departement);
        $donnees = $request->validate([
            'regles' => ['required', 'array', 'min:1'],
            'regles.*.type_projet' => ['required', 'distinct', Rule::enum(TypeProjet::class)],
            'regles.*.taille_equipe_max' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        DB::transaction(function () use ($departement, $donnees, $request, $journal): void {
            $avant = $departement->regles()->get()->mapWithKeys(fn (RegleDepartement $r): array => [$r->type_projet->value => $r->taille_equipe_max])->all();
            foreach ($donnees['regles'] as $regle) {
                RegleDepartement::updateOrCreate(
                    ['departement_id' => $departement->id, 'type_projet' => $regle['type_projet']],
                    ['taille_equipe_max' => (int) $regle['taille_equipe_max']],
                );
            }
            $apres = $departement->regles()->get()->mapWithKeys(fn (RegleDepartement $r): array => [$r->type_projet->value => $r->taille_equipe_max])->all();
            $journal->enregistrer(ActionAudit::ModificationReglesDepartement, $this->acteur($request), $departement, avant: $avant, apres: $apres);
        });

        return new DepartementResource($departement->load(['institut', 'chefActuel.enseignant', 'regles']));
    }

    private function acteur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

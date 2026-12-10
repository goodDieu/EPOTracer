<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ActionAudit;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LaboratoireRequest;
use App\Http\Resources\Admin\LaboratoireResource;
use App\Models\Laboratoire;
use App\Models\Utilisateur;
use App\Services\GestionOrganisation;
use App\Services\JournalAuditService;
use App\Support\LibellesAudit;
use App\Support\Listes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class LaboratoireController extends Controller
{
    public function __construct(private readonly GestionOrganisation $organisation) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Laboratoire::class);
        $requete = Laboratoire::with('responsables');
        if ($request->filled('q')) {
            $requete->whereAny(['nom', 'code'], 'ilike', Listes::motif((string) $request->query('q')));
        }

        return LaboratoireResource::collection(Listes::trier($requete, $request, ['nom', 'code'], 'nom')->paginate(Listes::parPage($request)));
    }

    public function store(LaboratoireRequest $request): LaboratoireResource
    {
        Gate::authorize('create', Laboratoire::class);

        return new LaboratoireResource($this->organisation->creer(new Laboratoire, $request->validated(), $this->acteur($request))->load('responsables'));
    }

    public function update(LaboratoireRequest $request, Laboratoire $laboratoire): LaboratoireResource
    {
        Gate::authorize('update', $laboratoire);

        return new LaboratoireResource($this->organisation->modifier($laboratoire, $request->validated(), $this->acteur($request))->load('responsables'));
    }

    public function destroy(Request $request, Laboratoire $laboratoire): Response
    {
        Gate::authorize('delete', $laboratoire);
        $this->organisation->supprimer($laboratoire, $this->acteur($request));

        return response()->noContent();
    }

    public function affecterResponsables(Request $request, Laboratoire $laboratoire, JournalAuditService $journal): LaboratoireResource
    {
        Gate::authorize('update', $laboratoire);
        $donnees = $request->validate([
            'responsable_ids' => ['present', 'array', 'max:20'],
            'responsable_ids.*' => ['uuid', 'distinct', Rule::exists('utilisateurs', 'id')
                ->where('type_profil', TypeProfil::ResponsableLaboratoire->value)
                ->whereNull('deleted_at')],
        ], ['responsable_ids.*.exists' => 'Seul un compte « Responsable de laboratoire » peut être affecté.']);

        DB::transaction(function () use ($laboratoire, $donnees, $request, $journal): void {
            $avant = $laboratoire->responsables()->get()->map(fn (Utilisateur $u): string => $u->nom_complet)->implode(', ');
            $laboratoire->responsables()->sync($donnees['responsable_ids']);
            $apres = $laboratoire->responsables()->get()->map(fn (Utilisateur $u): string => $u->nom_complet)->implode(', ');
            $journal->enregistrer(ActionAudit::AffectationResponsablesLaboratoire, $this->acteur($request), $laboratoire,
                avant: ['responsables' => $avant ?: LibellesAudit::AUCUN], apres: ['responsables' => $apres ?: LibellesAudit::AUCUN]);
        });

        return new LaboratoireResource($laboratoire->load('responsables'));
    }

    private function acteur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

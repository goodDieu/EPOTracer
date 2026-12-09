<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Enums\StatutAnnee;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AnneeAcademiqueRequest;
use App\Http\Resources\Admin\AnneeAcademiqueResource;
use App\Models\AnneeAcademique;
use App\Models\Utilisateur;
use App\Services\GestionOrganisation;
use App\Services\JournalAuditService;
use App\Support\Listes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AnneeAcademiqueController extends Controller
{
    public function __construct(
        private readonly GestionOrganisation $organisation,
        private readonly JournalAuditService $journal,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', AnneeAcademique::class);

        return AnneeAcademiqueResource::collection(
            Listes::trier(AnneeAcademique::query(), $request, ['libelle', 'date_debut'], '-date_debut')->paginate(Listes::parPage($request)),
        );
    }

    public function store(AnneeAcademiqueRequest $request): AnneeAcademiqueResource
    {
        Gate::authorize('create', AnneeAcademique::class);
        $donnees = [...$request->validated(), 'statut' => StatutAnnee::Preparation];

        return new AnneeAcademiqueResource($this->organisation->creer(new AnneeAcademique, $donnees, $this->acteur($request)));
    }

    public function update(AnneeAcademiqueRequest $request, AnneeAcademique $annee): AnneeAcademiqueResource
    {
        Gate::authorize('update', $annee);
        $this->verifierModifiable($annee);

        return new AnneeAcademiqueResource($this->organisation->modifier($annee, $request->validated(), $this->acteur($request)));
    }

    public function destroy(Request $request, AnneeAcademique $annee): Response
    {
        Gate::authorize('delete', $annee);
        if ($annee->statut !== StatutAnnee::Preparation) {
            throw new ApiException('Seule une année en préparation peut être supprimée.', CodeErreur::Conflit, 409);
        }
        $this->organisation->supprimer($annee, $this->acteur($request));

        return response()->noContent();
    }

    /** Ouvre l'année : l'année précédemment ouverte est clôturée. */
    public function ouvrir(Request $request, AnneeAcademique $annee): AnneeAcademiqueResource
    {
        Gate::authorize('update', $annee);
        if ($annee->statut !== StatutAnnee::Preparation) {
            throw new ApiException('Seule une année en préparation peut être ouverte.', CodeErreur::Conflit, 409);
        }

        DB::transaction(function () use ($annee, $request): void {
            $precedente = AnneeAcademique::where('statut', StatutAnnee::Ouverte)->lockForUpdate()->first();
            if ($precedente !== null) {
                $precedente->forceFill(['statut' => StatutAnnee::Cloturee])->save();
                $this->journal->enregistrer(ActionAudit::ClotureAnnee, $this->acteur($request), $precedente,
                    avant: ['statut' => StatutAnnee::Ouverte->value], apres: ['statut' => StatutAnnee::Cloturee->value]);
            }
            $annee->forceFill(['statut' => StatutAnnee::Ouverte])->save();
            $this->journal->enregistrer(ActionAudit::OuvertureAnnee, $this->acteur($request), $annee,
                avant: ['statut' => StatutAnnee::Preparation->value], apres: ['statut' => StatutAnnee::Ouverte->value]);
        });

        return new AnneeAcademiqueResource($annee);
    }

    public function cloturer(Request $request, AnneeAcademique $annee): AnneeAcademiqueResource
    {
        Gate::authorize('update', $annee);
        if ($annee->statut !== StatutAnnee::Ouverte) {
            throw new ApiException('Seule l\'année ouverte peut être clôturée.', CodeErreur::Conflit, 409);
        }

        $annee->forceFill(['statut' => StatutAnnee::Cloturee])->save();
        $this->journal->enregistrer(ActionAudit::ClotureAnnee, $this->acteur($request), $annee,
            avant: ['statut' => StatutAnnee::Ouverte->value], apres: ['statut' => StatutAnnee::Cloturee->value]);

        return new AnneeAcademiqueResource($annee);
    }

    private function verifierModifiable(AnneeAcademique $annee): void
    {
        if ($annee->statut === StatutAnnee::Cloturee) {
            throw new ApiException('Une année clôturée ne peut plus être modifiée.', CodeErreur::Conflit, 409);
        }
    }

    private function acteur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

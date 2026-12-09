<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ActionAudit;
use App\Enums\StatutCompte;
use App\Enums\StatutDemandeEntreprise;
use App\Http\Controllers\Controller;
use App\Models\DemandeCompteEntreprise;
use App\Models\Utilisateur;
use App\Notifications\DecisionCompteEntreprise;
use App\Services\JournalAuditService;
use App\Support\Listes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Demandes de compte entreprise, traitées par le chef du département (ou l'administration). */
class DemandeEntrepriseController extends Controller
{
    public function __construct(private readonly JournalAuditService $journal) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', DemandeCompteEntreprise::class);
        $utilisateur = $this->utilisateur($request);

        $requete = DemandeCompteEntreprise::with(['entreprise', 'representant', 'departement', 'decidePar'])->latest();
        if (! $utilisateur->estAdministrateur()) {
            $requete->where('departement_id', $utilisateur->departementDirigeId());
        }
        if ($request->filled('statut')) {
            $requete->where('statut', $request->query('statut'));
        }
        $page = $requete->paginate(Listes::parPage($request));

        return response()->json([
            'data' => collect($page->items())->map(fn (DemandeCompteEntreprise $d): array => $this->formater($d))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function valider(Request $request, DemandeCompteEntreprise $demande): JsonResponse
    {
        Gate::authorize('decider', $demande);

        return $this->decider($request, $demande, StatutDemandeEntreprise::Validee, null);
    }

    public function refuser(Request $request, DemandeCompteEntreprise $demande): JsonResponse
    {
        Gate::authorize('decider', $demande);
        $donnees = $request->validate(['motif' => ['required', 'string', 'min:5', 'max:1000']]);

        return $this->decider($request, $demande, StatutDemandeEntreprise::Refusee, (string) $donnees['motif']);
    }

    private function decider(Request $request, DemandeCompteEntreprise $demande, StatutDemandeEntreprise $statut, ?string $motif): JsonResponse
    {
        $acteur = $this->utilisateur($request);

        DB::transaction(function () use ($demande, $statut, $motif, $acteur): void {
            $demande->forceFill([
                'statut' => $statut,
                'motif_refus' => $motif,
                'decide_par_id' => $acteur->id,
                'decide_le' => now(),
            ])->save();

            $demande->representant->forceFill([
                'statut' => $statut === StatutDemandeEntreprise::Validee ? StatutCompte::Actif : StatutCompte::Desactive,
            ])->save();

            $this->journal->enregistrer(
                $statut === StatutDemandeEntreprise::Validee ? ActionAudit::ValidationCompteEntreprise : ActionAudit::RefusCompteEntreprise,
                $acteur, $demande, avant: ['statut' => StatutDemandeEntreprise::EnAttente->value],
                apres: array_filter(['statut' => $statut->value, 'motif_refus' => $motif]),
            );
        });

        $demande->representant->notify(new DecisionCompteEntreprise($demande));

        return response()->json([
            'message' => $statut === StatutDemandeEntreprise::Validee ? 'Compte entreprise validé.' : 'Demande refusée.',
            'data' => $this->formater($demande->load(['entreprise', 'representant', 'departement', 'decidePar'])),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formater(DemandeCompteEntreprise $demande): array
    {
        return [
            'id' => $demande->id,
            'entreprise' => [
                'raison_sociale' => $demande->entreprise->raison_sociale,
                'secteur_activite' => $demande->entreprise->secteur_activite,
                'ville' => $demande->entreprise->ville,
                'site_web' => $demande->entreprise->site_web,
            ],
            'representant' => [
                'nom_complet' => $demande->representant->nom_complet,
                'email' => $demande->representant->email,
                'email_confirme' => $demande->representant->email_verified_at !== null,
            ],
            'departement' => $demande->departement ? ['id' => $demande->departement->id, 'nom' => $demande->departement->nom] : null,
            'statut' => ['code' => $demande->statut->value, 'libelle' => $demande->statut->libelle()],
            'motif_refus' => $demande->motif_refus,
            'decide_par' => $demande->decidePar?->nom_complet,
            'decide_le' => $demande->decide_le?->toIso8601String(),
            'date' => $demande->created_at->toIso8601String(),
        ];
    }

    private function utilisateur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

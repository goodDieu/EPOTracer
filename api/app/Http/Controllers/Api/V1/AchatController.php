<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Achats\GestionAchats;
use App\Enums\StatutAnnee;
use App\Enums\StatutListe;
use App\Enums\TypeListe;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Http\Resources\ListeAchatResource;
use App\Http\Resources\TransmissionResource;
use App\Models\BudgetEquipe;
use App\Models\Equipe;
use App\Models\LigneAchat;
use App\Models\ListeAchat;
use App\Models\ModificationBudget;
use App\Models\Projet;
use App\Models\Transmission;
use App\Models\Utilisateur;
use App\Services\Depenses;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Listes d'achat de l'équipe et traitement par le CSAF (budgets, décisions, transmissions, dépenses). */
class AchatController extends Controller
{
    public function __construct(private readonly GestionAchats $achats, private readonly Depenses $depenses) {}

    // ----- Équipe -----

    public function listesProjet(Request $request, Projet $projet): AnonymousResourceCollection
    {
        Gate::authorize('view', $projet);

        return ListeAchatResource::collection($projet->listesAchat()->with(ListeAchatResource::relations())->orderByDesc('version')->get());
    }

    public function budgetProjet(Request $request, Projet $projet): JsonResponse
    {
        abort_unless((Gate::allows('view', $projet) && $this->moi($request)->type_profil !== TypeProfil::Entreprise) || Gate::allows('csaf'), 403);
        $budget = $projet->equipe->budget;
        $engage = $this->depenses->engageEquipe($projet->equipe_id);
        $reel = $this->depenses->reelleEquipe($projet->equipe_id);
        $ecole = $this->depenses->ecoleEquipe($projet->equipe_id);
        $enAttente = (int) ListeAchat::where('projet_id', $projet->id)->where('statut', StatutListe::Soumise)->sum('total_estime');

        return response()->json(['data' => [
            'budget' => $budget?->montant, 'engage' => $engage, 'depense_reelle' => $reel, 'depense_ecole' => $ecole,
            'achats_personnels' => $reel - $ecole, 'en_attente' => $enAttente,
            'restant' => $budget === null ? null : $budget->montant - $engage,
            'depassement' => $budget !== null && $ecole > $budget->montant ? $ecole - $budget->montant : 0,
        ]]);
    }

    public function creer(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('piloter', $projet);
        $donnees = $request->validate(['type' => ['required', Rule::enum(TypeListe::class)]]);
        $liste = $this->achats->creerListe($projet, TypeListe::from((string) $donnees['type']), $this->moi($request));

        return response()->json(['message' => 'Liste créée : ajoutez les articles nécessaires.', 'data' => $this->resolue($request, $liste)], 201);
    }

    public function show(Request $request, ListeAchat $liste): JsonResponse
    {
        abort_unless(Gate::allows('view', $liste->projet) || Gate::allows('csaf'), 403);

        return response()->json(['data' => $this->resolue($request, $liste)]);
    }

    public function supprimer(Request $request, ListeAchat $liste): JsonResponse
    {
        Gate::authorize('piloter', $liste->projet);
        $this->achats->supprimerBrouillon($liste);

        return response()->json(['message' => 'Brouillon supprimé.']);
    }

    public function ajouterLigne(Request $request, ListeAchat $liste): JsonResponse
    {
        Gate::authorize('piloter', $liste->projet);
        $this->achats->enregistrerLigne($liste, null, $this->validerLigne($request, true));

        return response()->json(['message' => 'Article ajouté.', 'data' => $this->resolue($request, $liste)], 201);
    }

    public function modifierLigne(Request $request, LigneAchat $ligne): JsonResponse
    {
        Gate::authorize('piloter', $ligne->liste->projet);
        $this->achats->enregistrerLigne($ligne->liste, $ligne, $this->validerLigne($request, false));

        return response()->json(['message' => 'Article modifié.', 'data' => $this->resolue($request, $ligne->liste)]);
    }

    public function supprimerLigne(Request $request, LigneAchat $ligne): JsonResponse
    {
        Gate::authorize('piloter', $ligne->liste->projet);
        $liste = $ligne->liste;
        $this->achats->supprimerLigne($ligne);

        return response()->json(['message' => 'Article retiré.', 'data' => $this->resolue($request, $liste)]);
    }

    public function soumettre(Request $request, ListeAchat $liste): JsonResponse
    {
        Gate::authorize('piloter', $liste->projet);
        $liste = $this->achats->soumettre($liste, $this->moi($request));

        return response()->json(['message' => 'Liste soumise au CSAF.', 'data' => $this->resolue($request, $liste)]);
    }

    // ----- CSAF -----

    public function file(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('csaf');
        $request->validate(['statut' => ['nullable', Rule::enum(StatutListe::class)], 'a_transmettre' => ['nullable', 'boolean']]);
        $requete = ListeAchat::with(ListeAchatResource::relations())->whereNot('statut', StatutListe::Brouillon);
        if ($request->filled('statut')) {
            $requete->where('statut', $request->query('statut'));
        }
        if ($request->boolean('a_transmettre')) {
            $requete->whereIn('statut', [StatutListe::Validee, StatutListe::Ajustee])->whereDoesntHave('transmission');
        }
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->whereHas('projet', fn (Builder $q) => $q->where('titre', 'ilike', $motif)->orWhereHas('equipe', fn (Builder $e) => $e->where('nom', 'ilike', $motif)));
        }
        $requete->orderByRaw("CASE statut WHEN 'SOUMISE' THEN 0 ELSE 1 END")->orderByDesc('soumise_le');

        return ListeAchatResource::collection($requete->paginate(Listes::parPage($request)));
    }

    public function amender(Request $request, ListeAchat $liste): JsonResponse
    {
        Gate::authorize('csaf');
        $donnees = $request->validate([
            'motif' => ['required', 'string', 'min:5', 'max:2000'],
            'lignes' => ['required', 'array', 'min:1'], 'lignes.*.id' => ['required', 'uuid', 'distinct'],
            'lignes.*.designation' => ['sometimes', 'string', 'min:2', 'max:255'], 'lignes.*.quantite_demandee' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'lignes.*.prix_unitaire' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
        ]);
        /** @var list<array{id: string, designation?: string, quantite_demandee?: int, prix_unitaire?: int}> $lignes */
        $lignes = $donnees['lignes'];
        $liste = $this->achats->amender($liste, $lignes, (string) $donnees['motif'], $this->moi($request));

        return response()->json(['message' => 'Liste amendée : l\'équipe est prévenue.', 'data' => $this->resolue($request, $liste)]);
    }

    public function decider(Request $request, ListeAchat $liste): JsonResponse
    {
        Gate::authorize('csaf');
        $donnees = $request->validate([
            'decision' => ['required', 'in:VALIDER,REJETER'],
            'motif_rejet' => ['required_if:decision,REJETER', 'nullable', 'string', 'min:5', 'max:2000'],
            'commentaire' => ['nullable', 'string', 'max:2000'],
            'lignes' => ['required_if:decision,VALIDER', 'array'], 'lignes.*.id' => ['required', 'uuid', 'distinct'],
            'lignes.*.quantite_accordee' => ['required', 'integer', 'min:0', 'max:100000'], 'lignes.*.motif_refus' => ['nullable', 'string', 'max:1000'],
        ], ['motif_rejet.required_if' => 'Le rejet d\'une liste doit être motivé.']);
        $moi = $this->moi($request);
        if ($donnees['decision'] === 'REJETER') {
            $liste = $this->achats->rejeter($liste, (string) $donnees['motif_rejet'], $moi);
        } else {
            /** @var list<array{id: string, quantite_accordee: int, motif_refus?: string|null}> $lignes */
            $lignes = $donnees['lignes'];
            $liste = $this->achats->valider($liste, $lignes, $donnees['commentaire'] ?? null, $moi);
        }

        return response()->json(['message' => $donnees['decision'] === 'REJETER' ? 'Liste rejetée.' : 'Liste validée.', 'data' => $this->resolue($request, $liste)]);
    }

    public function transmettre(Request $request, ListeAchat $liste): JsonResponse
    {
        Gate::authorize('csaf');
        $donnees = $request->validate(['commentaire' => ['nullable', 'string', 'max:2000']]);
        $this->achats->transmettre($liste, $donnees['commentaire'] ?? null, $this->moi($request));

        return response()->json(['message' => 'Liste transmise au laboratoire.', 'data' => $this->resolue($request, $liste)]);
    }

    /** Budgets des équipes de l'année ouverte : alloué, engagé, dépensé, restant. */
    public function budgets(Request $request): JsonResponse
    {
        Gate::authorize('csaf');

        return $this->tableauBudgets($request, null);
    }

    /** Chef de département : budgets et dépenses des équipes de son département. */
    public function depensesDepartement(Request $request): JsonResponse
    {
        $departement = $this->moi($request)->departementDirigeId();
        abort_if($departement === null, 403);

        return $this->tableauBudgets($request, $departement);
    }

    private function tableauBudgets(Request $request, ?string $departement): JsonResponse
    {
        $requete = Equipe::with('budget', 'departement', 'projet')->whereHas('annee', fn (Builder $q) => $q->where('statut', StatutAnnee::Ouverte))->whereHas('projet')->orderBy('nom');
        if ($departement !== null) {
            $requete->where('departement_id', $departement);
        }
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->where(fn (Builder $q) => $q->where('nom', 'ilike', $motif)->orWhereHas('projet', fn (Builder $p) => $p->where('titre', 'ilike', $motif)));
        }

        return response()->json(['data' => $requete->limit(500)->get()->map(function (Equipe $e): array {
            $engage = $this->depenses->engageEquipe($e->id);
            $reel = $this->depenses->reelleEquipe($e->id);
            $ecole = $this->depenses->ecoleEquipe($e->id);
            $budget = $e->budget?->montant;

            return [
                'equipe' => ['id' => $e->id, 'nom' => $e->nom, 'departement' => $e->departement->nom, 'type_projet' => $e->type_projet->value],
                'projet' => $e->projet ? ['id' => $e->projet->id, 'titre' => $e->projet->titre, 'statut' => $e->projet->statut->libelle()] : null,
                'budget' => $budget, 'engage' => $engage, 'depense_reelle' => $reel, 'depense_ecole' => $ecole,
                'restant' => $budget === null ? null : $budget - $engage, 'depassement' => $budget !== null && $ecole > $budget,
            ];
        })->values()]);
    }

    public function definirBudget(Request $request, Equipe $equipe): JsonResponse
    {
        Gate::authorize('csaf');
        $donnees = $request->validate(['montant' => ['required', 'integer', 'min:0', 'max:1000000000'], 'motif' => ['required', 'string', 'min:3', 'max:1000']]);
        $this->achats->definirBudget($equipe, (int) $donnees['montant'], (string) $donnees['motif'], $this->moi($request));

        return response()->json(['message' => 'Budget de l\'équipe enregistré.']);
    }

    public function historiqueBudget(Equipe $equipe): JsonResponse
    {
        Gate::authorize('csaf');
        $budget = BudgetEquipe::where('equipe_id', $equipe->id)->first();

        return response()->json(['data' => $budget === null ? [] : ModificationBudget::with('agent')->where('budget_id', $budget->id)->latest()->get()->map(fn (ModificationBudget $m): array => [
            'ancien' => $m->ancien_montant, 'nouveau' => $m->nouveau_montant, 'motif' => $m->motif, 'agent' => $m->agent?->nom_complet, 'date' => $m->created_at->toIso8601String(),
        ])->values()]);
    }

    /** Rapports d'approvisionnement remis par les laboratoires : estimé, accordé, réel. */
    public function rapports(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('csaf');

        return TransmissionResource::collection(Transmission::with(TransmissionResource::relations())->whereHas('rapport')->latest()->paginate(Listes::parPage($request)));
    }

    /** @return array{designation: string, modele_id?: string|null, quantite_demandee: int, prix_unitaire: int, justification?: string|null} */
    private function validerLigne(Request $request, bool $creation): array
    {
        $obligatoire = $creation ? 'required' : 'sometimes';

        /** @var array{designation: string, modele_id?: string|null, quantite_demandee: int, prix_unitaire: int, justification?: string|null} */
        return $request->validate([
            'designation' => [$obligatoire, 'string', 'min:2', 'max:255'], 'modele_id' => ['nullable', 'uuid'],
            'quantite_demandee' => [$obligatoire, 'integer', 'min:1', 'max:100000'], 'prix_unitaire' => [$obligatoire, 'integer', 'min:0', 'max:100000000'],
            'justification' => ['nullable', 'string', 'max:2000'],
        ], ['prix_unitaire.required' => 'Le prix unitaire est obligatoire.']);
    }

    /** @return array<string, mixed> */
    private function resolue(Request $request, ListeAchat $liste): array
    {
        return (new ListeAchatResource($liste->fresh(ListeAchatResource::relations()) ?? $liste))->resolve($request);
    }

    private function moi(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

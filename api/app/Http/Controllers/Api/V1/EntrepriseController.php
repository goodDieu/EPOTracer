<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Entreprises\GestionEntreprises;
use App\Actions\Suivi\GestionSuivi;
use App\Enums\StatutEvaluation;
use App\Enums\StatutParrainage;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Models\CritereEvaluation;
use App\Models\DemandeParrainage;
use App\Models\Document;
use App\Models\Evaluation;
use App\Models\GrilleEvaluation;
use App\Models\NoteCritere;
use App\Models\Projet;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Espace entreprise (projets disponibles, parrainage, livrables, évaluations) et décisions du chef de département. */
class EntrepriseController extends Controller
{
    public function __construct(private readonly GestionEntreprises $gestion) {}

    // ----- Cahier des charges des sujets proposés -----

    public function deposerSpecification(Request $request, Sujet $sujet): JsonResponse
    {
        $request->validate(['fichier' => ['required', 'file', 'max:'.GestionSuivi::TAILLE_MAX_KO, 'mimetypes:'.implode(',', GestionSuivi::MIMES)]]);
        $this->gestion->deposerSpecification($sujet, $request->file('fichier'), $this->moi($request));

        return response()->json(['message' => 'Cahier des charges déposé.']);
    }

    public function telechargerSpecification(Sujet $sujet): StreamedResponse
    {
        Gate::authorize('view', $sujet);
        abort_if($sujet->specification_chemin === null || ! Storage::disk('local')->exists($sujet->specification_chemin), 404);

        return Storage::disk('local')->download($sujet->specification_chemin, $sujet->specification_nom ?? 'cahier-des-charges');
    }

    // ----- Entreprise -----

    public function projetsDisponibles(Request $request): JsonResponse
    {
        $entreprise = $this->gestion->entrepriseDe($this->moi($request));
        $requete = Projet::with('departement', 'sujet', 'equipe')->whereNull('entreprise_parrain_id')->whereIn('statut', GestionEntreprises::ETAPES_PARRAINAGE);
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->where(fn (Builder $q) => $q->where('titre', 'ilike', $motif)->orWhereHas('sujet', fn (Builder $s) => $s->whereRaw('mots_cles::text ilike ?', [$motif])));
        }
        $page = $requete->orderBy('titre')->paginate(Listes::parPage($request));
        $enAttente = DemandeParrainage::where('entreprise_id', $entreprise)->where('statut', StatutParrainage::EnAttente)->pluck('projet_id')->all();

        return response()->json([
            'data' => collect($page->items())->map(fn (Projet $p): array => [
                'id' => $p->id, 'titre' => $p->titre, 'type_projet' => $p->type_projet->value, 'departement' => $p->departement->nom,
                'description' => $p->sujet->description, 'mots_cles' => $p->sujet->mots_cles ?? [], 'statut' => $p->statut->libelle(),
                'demande_en_attente' => in_array($p->id, $enAttente, true),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function demanderParrainage(Request $request, Projet $projet): JsonResponse
    {
        $donnees = $request->validate(['message' => ['nullable', 'string', 'max:2000']]);
        $this->gestion->demanderParrainage($projet, $donnees['message'] ?? null, $this->moi($request));

        return response()->json(['message' => 'Demande envoyée au chef de département.'], 201);
    }

    public function annulerParrainage(Request $request, DemandeParrainage $demande): JsonResponse
    {
        $this->gestion->annulerParrainage($demande, $this->moi($request));

        return response()->json(['message' => 'Demande annulée.']);
    }

    /** Demandes de l'entreprise, ou file du département pour son chef. */
    public function demandes(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $requete = DemandeParrainage::with('projet.departement', 'projet.equipe', 'entreprise', 'representant', 'decidePar')->latest();
        if ($moi->departementDirigeId() !== null) {
            $requete->whereHas('projet', fn (Builder $q) => $q->where('departement_id', $moi->departementDirigeId()));
        } elseif ($moi->estAdministrateur()) {
            // Tout l'établissement.
        } else {
            $requete->where('entreprise_id', $this->gestion->entrepriseDe($moi));
        }
        if ($request->filled('statut')) {
            $request->validate(['statut' => [Rule::enum(StatutParrainage::class)]]);
            $requete->where('statut', $request->query('statut'));
        }

        return response()->json(['data' => $requete->limit(200)->get()->map(fn (DemandeParrainage $d): array => [
            'id' => $d->id, 'projet' => ['id' => $d->projet->id, 'titre' => $d->projet->titre, 'equipe' => $d->projet->equipe->nom, 'departement' => $d->projet->departement->nom],
            'entreprise' => $d->entreprise->raison_sociale, 'representant' => $d->representant?->nom_complet, 'message' => $d->message,
            'statut' => ['code' => $d->statut->value, 'libelle' => $d->statut->libelle()], 'motif_refus' => $d->motif_refus,
            'date' => $d->created_at->toIso8601String(), 'decidee_le' => $d->decidee_le?->toIso8601String(), 'decide_par' => $d->decidePar?->nom_complet,
        ])->values()]);
    }

    public function deciderParrainage(Request $request, DemandeParrainage $demande): JsonResponse
    {
        $donnees = $request->validate(['decision' => ['required', 'in:ACCEPTEE,REFUSEE'], 'motif' => ['required_if:decision,REFUSEE', 'nullable', 'string', 'min:3', 'max:2000']],
            ['motif.required_if' => 'Le refus doit être motivé.']);
        $this->gestion->deciderParrainage($demande, $donnees['decision'] === 'ACCEPTEE', $donnees['motif'] ?? null, $this->moi($request));

        return response()->json(['message' => $donnees['decision'] === 'ACCEPTEE' ? 'Parrainage accepté.' : 'Parrainage refusé.']);
    }

    public function projetsParraines(Request $request): JsonResponse
    {
        $entreprise = $this->gestion->entrepriseDe($this->moi($request));
        $projets = Projet::with('departement', 'equipe', 'sujet.encadrements.enseignant', 'soutenances')
            ->where(fn (Builder $q) => $q->where('entreprise_parrain_id', $entreprise)->orWhereHas('sujet', fn (Builder $s) => $s->where('entreprise_id', $entreprise)))
            ->orderBy('titre')->get();
        $evaluations = Evaluation::where('entreprise_id', $entreprise)->get()->keyBy('projet_id');

        return response()->json(['data' => $projets->map(fn (Projet $p): array => [
            'id' => $p->id, 'titre' => $p->titre, 'type_projet' => $p->type_projet->value, 'departement' => $p->departement->nom, 'equipe' => $p->equipe->nom,
            'relation' => $p->entreprise_parrain_id === $entreprise ? 'Entreprise marraine' : 'Sujet proposé par votre entreprise',
            'mes_documents' => Document::where('projet_id', $p->id)->where('type', 'RESSOURCE_ENTREPRISE')->count(),
            'statut' => ['code' => $p->statut->value, 'libelle' => $p->statut->libelle(), 'avancement' => $p->statut->avancement()],
            'encadrants' => $p->sujet->encadrements->map(fn ($e): string => $e->enseignant->nom_complet)->values(),
            'livrables' => Document::where('projet_id', $p->id)->whereHas('acces', fn (Builder $q) => $q->where('entreprise_id', $entreprise))->count(),
            'evaluation' => ($e = $evaluations->get($p->id)) ? ['statut' => $e->statut->libelle(), 'note' => $e->note_globale !== null ? (float) $e->note_globale : null] : null,
            'evaluable' => in_array($p->statut->value, ['SOUTENU', 'CLOTURE'], true) && $evaluations->get($p->id)?->statut !== StatutEvaluation::Publiee,
        ])->values()]);
    }

    /** Livrables ouverts à l'entreprise sur l'ensemble de ses projets parrainés. */
    public function documentsPartages(Request $request): AnonymousResourceCollection
    {
        $entreprise = $this->gestion->entrepriseDe($this->moi($request));

        return DocumentResource::collection(Document::with(DocumentResource::relations())->whereHas('acces', fn (Builder $q) => $q->where('entreprise_id', $entreprise))
            ->whereHas('projet', fn (Builder $q) => $q->where('entreprise_parrain_id', $entreprise))->latest()->paginate(Listes::parPage($request)));
    }

    public function deposerRessource(Request $request, Projet $projet): JsonResponse
    {
        $request->validate(['fichier' => ['required', 'file', 'max:'.GestionSuivi::TAILLE_MAX_KO, 'mimetypes:'.implode(',', GestionSuivi::MIMES)]], [
            'fichier.mimetypes' => 'Format non accepté : PDF, Word, PowerPoint, Excel, OpenDocument, image, texte ou archive ZIP.',
            'fichier.max' => 'Le fichier ne doit pas dépasser 20 Mo.',
        ]);
        $document = $this->gestion->deposerRessource($projet, $request->file('fichier'), $this->moi($request));

        return response()->json(['message' => 'Document partagé avec l\'équipe et son encadrement.', 'data' => (new DocumentResource($document->load(DocumentResource::relations())))->resolve($request)], 201);
    }

    public function accorderAcces(Request $request, Document $document): JsonResponse
    {
        $this->gestion->accorderAcces($document, $this->moi($request));

        return response()->json(['message' => 'Document partagé avec l\'entreprise marraine.']);
    }

    public function retirerAcces(Request $request, Document $document): JsonResponse
    {
        $this->gestion->retirerAcces($document, $this->moi($request));

        return response()->json(['message' => 'Accès de l\'entreprise retiré.']);
    }

    // ----- Grilles et évaluations -----

    public function grilles(Request $request): JsonResponse
    {
        abort_unless($this->moi($request)->aLeProfil(TypeProfil::Entreprise, TypeProfil::Administrateur, TypeProfil::Enseignant), 403);
        $requete = GrilleEvaluation::with(['criteres' => fn ($q) => $q->orderBy('position')])->withCount('evaluations')->orderBy('intitule');
        if (! $this->moi($request)->estAdministrateur()) {
            $requete->where('actif', true);
        }

        return response()->json(['data' => $requete->get()->map(fn (GrilleEvaluation $g): array => [
            'id' => $g->id, 'intitule' => $g->intitule, 'version' => $g->version, 'actif' => $g->actif, 'utilisee' => (int) $g->getAttribute('evaluations_count') > 0,
            'criteres' => $g->criteres->map(fn (CritereEvaluation $c): array => ['id' => $c->id, 'intitule' => $c->intitule, 'description' => $c->description, 'bareme' => $c->bareme, 'poids' => (float) $c->poids])->values(),
        ])->values()]);
    }

    public function enregistrerGrille(Request $request, ?GrilleEvaluation $grille = null): JsonResponse
    {
        Gate::authorize('administrer');
        $donnees = $request->validate([
            'intitule' => ['required', 'string', 'min:3', 'max:150'], 'actif' => ['boolean'],
            'criteres' => ['required', 'array', 'min:1', 'max:30'], 'criteres.*.intitule' => ['required', 'string', 'min:2', 'max:150'],
            'criteres.*.description' => ['nullable', 'string', 'max:1000'], 'criteres.*.bareme' => ['required', 'integer', 'min:1', 'max:100'],
            'criteres.*.poids' => ['required', 'numeric', 'min:0.01', 'max:100'],
        ]);
        /** @var list<array{intitule: string, description?: string|null, bareme: int, poids: float}> $criteres */
        $criteres = $donnees['criteres'];
        $grille = $this->gestion->enregistrerGrille($grille, (string) $donnees['intitule'], $criteres, (bool) ($donnees['actif'] ?? true), $this->moi($request));

        return response()->json(['message' => 'Grille enregistrée.', 'data' => ['id' => $grille->id]], 201);
    }

    /** Évaluations d'un projet : publiées pour l'équipe, l'encadrement et le département ; l'entreprise voit aussi son brouillon. */
    public function evaluations(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('view', $projet);
        $moi = $this->moi($request);
        $requete = Evaluation::with('grille.criteres', 'notes', 'entreprise', 'evaluateur')->where('projet_id', $projet->id);
        $entreprise = $moi->representant?->entreprise_id;
        $requete->where(fn (Builder $q) => $q->where('statut', StatutEvaluation::Publiee)->when($entreprise !== null, fn (Builder $e) => $e->orWhere('entreprise_id', $entreprise)));

        return response()->json(['data' => $requete->get()->map(fn (Evaluation $e): array => [
            'id' => $e->id, 'entreprise' => $e->entreprise->raison_sociale, 'evaluateur' => $e->evaluateur?->nom_complet,
            'statut' => ['code' => $e->statut->value, 'libelle' => $e->statut->libelle()], 'note_globale' => $e->note_globale !== null ? (float) $e->note_globale : null,
            'commentaire' => $e->commentaire, 'publiee_le' => $e->publiee_le?->toIso8601String(), 'grille' => ['id' => $e->grille->id, 'intitule' => $e->grille->intitule],
            'notes' => $e->grille->criteres->sortBy('position')->map(function (CritereEvaluation $c) use ($e): array {
                $note = $e->notes->first(fn (NoteCritere $n): bool => $n->critere_id === $c->id);

                return ['critere_id' => $c->id, 'critere' => $c->intitule, 'bareme' => $c->bareme, 'poids' => (float) $c->poids,
                    'note' => $note ? (float) $note->note : null, 'commentaire' => $note?->commentaire];
            })->values(),
        ])->values()]);
    }

    public function evaluer(Request $request, Projet $projet): JsonResponse
    {
        $donnees = $request->validate([
            'grille_id' => ['required', 'uuid'], 'commentaire' => ['nullable', 'string', 'max:5000'], 'publier' => ['boolean'],
            'notes' => ['present', 'array'], 'notes.*.critere_id' => ['required', 'uuid', 'distinct'],
            'notes.*.note' => ['required', 'numeric', 'min:0'], 'notes.*.commentaire' => ['nullable', 'string', 'max:2000'],
        ]);
        $grille = GrilleEvaluation::query()->findOrFail((string) $donnees['grille_id']);
        /** @var list<array{critere_id: string, note: float, commentaire?: string|null}> $notes */
        $notes = $donnees['notes'];
        $evaluation = $this->gestion->evaluer($projet, $grille, $notes, $donnees['commentaire'] ?? null, (bool) ($donnees['publier'] ?? false), $this->moi($request));

        return response()->json(['message' => $evaluation->statut === StatutEvaluation::Publiee ? 'Évaluation publiée : l\'équipe et l\'encadrement sont prévenus.' : 'Brouillon enregistré.',
            'data' => ['note_globale' => $evaluation->note_globale !== null ? (float) $evaluation->note_globale : null]]);
    }

    private function moi(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

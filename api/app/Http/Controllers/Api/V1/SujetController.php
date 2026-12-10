<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Sujets\GestionSujets;
use App\Enums\CodeErreur;
use App\Enums\OrigineSujet;
use App\Enums\RoleEncadrement;
use App\Enums\SensAvis;
use App\Enums\StatutSujet;
use App\Enums\TypeProfil;
use App\Enums\TypeProjet;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SujetRequest;
use App\Http\Resources\SujetResource;
use App\Models\Equipe;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Services\Fiches\FicheProjet;
use App\Services\Fiches\HistoriqueSujet;
use App\Services\ProjetsSimilaires;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SujetController extends Controller
{
    public function __construct(private readonly GestionSujets $gestion) {}

    /**
     * Listes selon la portée : catalogue, miens, departement, evaluation, tous (admin).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'portee' => ['required', 'in:catalogue,miens,departement,evaluation,tous'],
            'statut' => ['nullable', Rule::enum(StatutSujet::class)],
            'type_projet' => ['nullable', Rule::enum(TypeProjet::class)],
        ]);
        $moi = $this->utilisateur($request);
        $requete = Sujet::with(SujetResource::relations());
        $departement = $moi->departementId();

        switch ($request->query('portee')) {
            case 'catalogue':
                abort_if($departement === null, 403);
                $requete->where('departement_id', $departement)->whereIn('statut', [StatutSujet::Disponible, StatutSujet::Attribue]);
                break;
            case 'miens':
                if ($moi->type_profil === TypeProfil::Etudiant) {
                    $requete->where('origine', OrigineSujet::Etudiants)
                        ->whereHas('equipe.membres', fn (Builder $q) => $q->where('etudiant_id', $moi->id));
                } elseif ($moi->type_profil === TypeProfil::Entreprise) {
                    $requete->where('entreprise_id', $moi->representant?->entreprise_id);
                } else {
                    $requete->where(fn (Builder $q) => $q->where('proposant_id', $moi->id)
                        ->orWhereHas('encadrements', fn (Builder $e) => $e->where('enseignant_id', $moi->id)));
                }
                break;
            case 'departement':
                abort_unless($moi->type_profil === TypeProfil::Enseignant && $departement !== null, 403);
                $requete->where('departement_id', $departement)->where('statut', '!=', StatutSujet::Brouillon);
                break;
            case 'evaluation':
                $dirige = $moi->departementDirigeId();
                abort_if($dirige === null, 403);
                $requete->where('departement_id', $dirige)->whereIn('statut', [StatutSujet::Soumis, StatutSujet::EnEvaluation]);
                $requete->with('avis.enseignant');
                break;
            default:
                abort_unless($moi->estAdministrateur(), 403);
                $requete->where('statut', '!=', StatutSujet::Brouillon);
        }

        foreach (['statut', 'type_projet'] as $filtre) {
            if ($request->filled($filtre)) {
                $requete->where($filtre, $request->query($filtre));
            }
        }
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->where(fn (Builder $q) => $q->where('titre', 'ilike', $motif)->orWhere('description', 'ilike', $motif)
                ->orWhereRaw('mots_cles::text ilike ?', [$motif]));
        }

        return SujetResource::collection(Listes::trier($requete, $request, ['titre', 'updated_at', 'soumis_le'], '-updated_at')->paginate(Listes::parPage($request)));
    }

    /** Sujets et projets publiés proches du texte saisi (pendant la rédaction d'un sujet). */
    public function similaires(Request $request, ProjetsSimilaires $similaires): JsonResponse
    {
        $donnees = $request->validate([
            'titre' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'mots_cles' => ['nullable', 'array', 'max:20'],
            'mots_cles.*' => ['string', 'max:60'],
            'exclure' => ['nullable', 'uuid'],
        ]);

        return response()->json(['data' => $similaires->rechercher(
            $this->utilisateur($request),
            (string) ($donnees['titre'] ?? ''),
            $donnees['description'] ?? null,
            array_values(array_map('strval', $donnees['mots_cles'] ?? [])),
            $donnees['exclure'] ?? null,
        )]);
    }

    /** « Projets similaires » sur la fiche d'un sujet. */
    public function similairesDuSujet(Request $request, Sujet $sujet, ProjetsSimilaires $similaires): JsonResponse
    {
        Gate::authorize('view', $sujet);

        return response()->json(['data' => $similaires->rechercher(
            $this->utilisateur($request),
            $sujet->titre,
            $sujet->description,
            array_map('strval', (array) ($sujet->mots_cles ?? [])),
            $sujet->id,
        )]);
    }

    public function store(SujetRequest $request): JsonResponse
    {
        Gate::authorize('create', Sujet::class);
        $sujet = $this->gestion->creer($this->utilisateur($request), $request->validated());

        return (new SujetResource($sujet->load(SujetResource::relations())))->response()->setStatusCode(201);
    }

    public function show(Request $request, Sujet $sujet): SujetResource
    {
        Gate::authorize('view', $sujet);
        $relations = SujetResource::relations();
        if (Gate::allows('evaluer', $sujet) || Gate::allows('update', $sujet) || $this->utilisateur($request)->estAdministrateur()) {
            $relations[] = 'avis.enseignant';
        }

        return new SujetResource($sujet->load($relations));
    }

    public function update(SujetRequest $request, Sujet $sujet): SujetResource
    {
        Gate::authorize('update', $sujet);

        return new SujetResource($this->gestion->modifier($sujet, $request->validated(), $this->utilisateur($request))->load(SujetResource::relations()));
    }

    public function destroy(Request $request, Sujet $sujet): Response|SujetResource
    {
        Gate::authorize('update', $sujet);
        $resultat = $this->gestion->retirer($sujet, $this->utilisateur($request));

        return $resultat === null ? response()->noContent() : new SujetResource($resultat->load(SujetResource::relations()));
    }

    public function soumettre(Request $request, Sujet $sujet): SujetResource
    {
        Gate::authorize('update', $sujet);

        return (new SujetResource($this->gestion->soumettre($sujet, $this->utilisateur($request))->load(SujetResource::relations())))
            ->additional(['message' => 'Fiche soumise au département. Vous serez prévenu de la décision.']);
    }

    public function historique(Sujet $sujet): JsonResponse
    {
        Gate::authorize('view', $sujet);

        return response()->json(['data' => HistoriqueSujet::pour($sujet)]);
    }

    public function exporter(Sujet $sujet, string $format): Response|BinaryFileResponse
    {
        Gate::authorize('view', $sujet);
        abort_unless(in_array($format, ['pdf', 'docx'], true), 404);
        $nom = 'fiche-'.Str::slug(Str::limit($sujet->titre, 60, '')).'.'.$format;

        if ($format === 'pdf') {
            return response(FicheProjet::pdf($sujet), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$nom.'"',
            ]);
        }

        return response()->download(FicheProjet::docx($sujet), $nom, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend();
    }

    public function choisir(Request $request, Sujet $sujet): JsonResponse
    {
        Gate::authorize('choisir', $sujet);
        $projet = $this->gestion->choisir($sujet, $this->utilisateur($request));

        return response()->json([
            'message' => 'Sujet attribué à votre équipe. Bon projet !',
            'data' => ['projet_id' => $projet->id, 'titre' => $projet->titre],
        ]);
    }

    public function ouvrirEvaluation(Request $request, Sujet $sujet): SujetResource
    {
        Gate::authorize('evaluer', $sujet);

        return new SujetResource($this->gestion->ouvrirEvaluation($sujet, $this->utilisateur($request))->load([...SujetResource::relations(), 'avis.enseignant']));
    }

    public function avis(Request $request, Sujet $sujet): SujetResource
    {
        Gate::authorize('donnerAvis', $sujet);
        $donnees = $request->validate([
            'sens' => ['required', Rule::enum(SensAvis::class)],
            'commentaire' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->gestion->donnerAvis($sujet, $this->utilisateur($request), SensAvis::from((string) $donnees['sens']), $donnees['commentaire'] ?? null);

        return new SujetResource($sujet->load([...SujetResource::relations(), 'avis.enseignant']));
    }

    public function decision(Request $request, Sujet $sujet): SujetResource
    {
        Gate::authorize('evaluer', $sujet);
        $donnees = $request->validate([
            'decision' => ['required', 'in:ACCEPTEE,REFUSEE'],
            'motif' => ['required_if:decision,REFUSEE', 'nullable', 'string', 'min:5', 'max:2000'],
        ], ['motif.required_if' => 'Indiquez le motif du refus : il sera communiqué à l\'auteur.']);

        $sujet = $this->gestion->decider($sujet, $donnees['decision'] === 'ACCEPTEE', $donnees['motif'] ?? null, $this->utilisateur($request));

        return new SujetResource($sujet->load(SujetResource::relations()));
    }

    public function affectationExceptionnelle(Request $request, Sujet $sujet): JsonResponse
    {
        Gate::authorize('evaluer', $sujet);
        $donnees = $request->validate([
            'equipe_id' => ['required', 'uuid'],
            'motif' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $equipe = Equipe::query()->find((string) $donnees['equipe_id']) ?? throw new ApiException('Équipe introuvable.', CodeErreur::Validation, 422);
        $projet = $this->gestion->affecterExceptionnellement($sujet, $equipe, (string) $donnees['motif'], $this->utilisateur($request));

        return response()->json(['message' => 'Sujet affecté à l\'équipe « '.$equipe->nom.' ».', 'data' => ['projet_id' => $projet->id]]);
    }

    public function encadrer(Request $request, Sujet $sujet): SujetResource
    {
        Gate::authorize('encadrer', $sujet);
        $donnees = $request->validate(['role' => ['required', Rule::enum(RoleEncadrement::class)]]);
        $this->gestion->encadrer($sujet, $this->utilisateur($request), RoleEncadrement::from((string) $donnees['role']));

        return new SujetResource($sujet->load(SujetResource::relations()));
    }

    public function retirerEncadrement(Request $request, Sujet $sujet): SujetResource
    {
        Gate::authorize('encadrer', $sujet);
        $this->gestion->retirerEncadrement($sujet, $this->utilisateur($request));

        return new SujetResource($sujet->load(SujetResource::relations()));
    }

    public function designerEncadrant(Request $request, Sujet $sujet): SujetResource
    {
        Gate::authorize('evaluer', $sujet);
        $donnees = $request->validate([
            'enseignant_id' => ['required', 'uuid'],
            'role' => ['required', Rule::enum(RoleEncadrement::class)],
        ]);
        $enseignant = Utilisateur::with('enseignant')->find((string) $donnees['enseignant_id']) ?? throw new ApiException('Enseignant introuvable.', CodeErreur::Validation, 422);
        $this->gestion->designerEncadrant($sujet, $enseignant, RoleEncadrement::from((string) $donnees['role']), $this->utilisateur($request));

        return new SujetResource($sujet->load(SujetResource::relations()));
    }

    private function utilisateur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

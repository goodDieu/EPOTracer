<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Equipes\GestionEquipes;
use App\Enums\StatutCompte;
use App\Enums\StatutMembre;
use App\Enums\TypeProfil;
use App\Enums\TypeProjet;
use App\Http\Controllers\Controller;
use App\Http\Resources\EquipeResource;
use App\Models\AnneeAcademique;
use App\Models\Equipe;
use App\Models\MembreEquipe;
use App\Models\Utilisateur;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EquipeController extends Controller
{
    public function __construct(private readonly GestionEquipes $gestion) {}

    /** Équipes de l'étudiant connecté (année en cours en premier). */
    public function mesEquipes(Request $request): AnonymousResourceCollection
    {
        $moi = $this->utilisateur($request);
        $equipes = Equipe::actives()
            ->whereHas('membres', fn (Builder $q) => $q->where('etudiant_id', $moi->id))
            ->with(EquipeResource::relations())
            ->latest()
            ->get();

        return EquipeResource::collection($equipes)->additional(['meta' => ['creation' => $this->creationPossible($moi)]]);
    }

    /**
     * Règles de création d'une équipe : une année ouverte, un étudiant rattaché à une classe, et aucune équipe
     * (acceptée) cette année. Une équipe d'une année clôturée n'empêche pas d'en créer une nouvelle.
     *
     * @return array{possible: bool, raison: string|null, annee: string|null}
     */
    private function creationPossible(Utilisateur $moi): array
    {
        $annee = AnneeAcademique::ouverte();
        $raison = match (true) {
            $annee === null => 'Aucune année universitaire n\'est ouverte : la création d\'équipe reprendra à l\'ouverture de la prochaine année.',
            $moi->etudiant?->departement_id === null || $moi->etudiant->classe_id === null => 'Complétez votre rattachement (département, filière puis classe) dans votre profil avant de créer une équipe.',
            MembreEquipe::where('etudiant_id', $moi->id)->where('annee_id', $annee->id)->where('statut', StatutMembre::Acceptee)->exists() => 'Vous faites déjà partie d\'une équipe pour l\'année '.$annee->libelle.'.',
            default => null,
        };

        return ['possible' => $raison === null, 'raison' => $raison, 'annee' => $annee?->libelle];
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Equipe::class);
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'min:2', 'max:150'],
            'type_projet' => ['required', Rule::enum(TypeProjet::class)],
        ], ['type_projet.required' => 'Choisissez le type de projet.']);

        $equipe = $this->gestion->creer($this->utilisateur($request), (string) $donnees['nom'], TypeProjet::from((string) $donnees['type_projet']));

        return (new EquipeResource($equipe->load(EquipeResource::relations())))
            ->additional(['message' => 'Équipe « '.$equipe->nom.' » créée. Vous en êtes le chef.'])
            ->response()->setStatusCode(201);
    }

    public function show(Equipe $equipe): EquipeResource
    {
        Gate::authorize('view', $equipe);

        return new EquipeResource($equipe->load(EquipeResource::relations()));
    }

    public function update(Request $request, Equipe $equipe): EquipeResource
    {
        Gate::authorize('gerer', $equipe);
        $donnees = $request->validate(['nom' => ['required', 'string', 'min:2', 'max:150']]);

        return new EquipeResource($this->gestion->renommer($equipe, (string) $donnees['nom'], $this->utilisateur($request))->load(EquipeResource::relations()));
    }

    public function destroy(Request $request, Equipe $equipe): Response
    {
        Gate::authorize('gerer', $equipe);
        $this->gestion->dissoudre($equipe, $this->utilisateur($request));

        return response()->noContent();
    }

    public function designerChef(Request $request, Equipe $equipe): EquipeResource
    {
        Gate::authorize('gerer', $equipe);
        $donnees = $request->validate(['membre_id' => ['required', 'uuid']]);

        return new EquipeResource($this->gestion->designerChef($equipe, (string) $donnees['membre_id'], $this->utilisateur($request))->load(EquipeResource::relations()));
    }

    public function inviter(Request $request, Equipe $equipe): EquipeResource
    {
        Gate::authorize('gerer', $equipe);
        $donnees = $request->validate(['etudiant_id' => ['required', 'uuid']]);
        $membre = $this->gestion->inviter($equipe, (string) $donnees['etudiant_id'], $this->utilisateur($request));

        return (new EquipeResource($equipe->load(EquipeResource::relations())))
            ->additional(['message' => 'Invitation envoyée à '.$membre->etudiant->nom_complet.'.']);
    }

    public function annulerInvitation(Request $request, Equipe $equipe, MembreEquipe $membre): EquipeResource
    {
        Gate::authorize('gerer', $equipe);
        abort_unless($membre->equipe_id === $equipe->id, 404);
        $this->gestion->annulerInvitation($membre, $this->utilisateur($request));

        return new EquipeResource($equipe->load(EquipeResource::relations()));
    }

    public function retirer(Request $request, Equipe $equipe, MembreEquipe $membre): EquipeResource
    {
        Gate::authorize('gerer', $equipe);
        abort_unless($membre->equipe_id === $equipe->id, 404);
        $this->gestion->retirer($membre, $this->utilisateur($request));

        return new EquipeResource($equipe->load(EquipeResource::relations()));
    }

    public function quitter(Request $request, Equipe $equipe): Response
    {
        Gate::authorize('quitter', $equipe);
        $this->gestion->quitter($equipe, $this->utilisateur($request));

        return response()->noContent();
    }

    /** Camarades de classe qui peuvent encore être invités (sans équipe ni invitation de cette équipe). */
    public function invitables(Request $request, Equipe $equipe): JsonResponse
    {
        Gate::authorize('gerer', $equipe);

        $requete = Utilisateur::query()
            ->where('type_profil', TypeProfil::Etudiant)
            ->where('statut', StatutCompte::Actif)
            ->whereHas('etudiant', fn (Builder $q) => $q->where('classe_id', $equipe->classe_id))
            ->whereDoesntHave('appartenances', fn (Builder $q) => $q->where('annee_id', $equipe->annee_id)->where('statut', StatutMembre::Acceptee))
            ->whereDoesntHave('appartenances', fn (Builder $q) => $q->where('equipe_id', $equipe->id)->where('statut', StatutMembre::EnAttente))
            ->orderBy('nom')->orderBy('prenom');
        if ($request->filled('q')) {
            $requete->whereRaw("concat(prenom, ' ', nom) ilike ?", [Listes::motif((string) $request->query('q'))]);
        }

        return response()->json(['data' => $requete->limit(50)->get()->map(fn (Utilisateur $u): array => ['id' => $u->id, 'libelle' => $u->nom_complet])->values()]);
    }

    /** Équipes d'un département : chef du département (le sien) ou administration (tous). */
    public function departement(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewDepartement', Equipe::class);
        $moi = $this->utilisateur($request);
        $requete = Equipe::actives()->with(EquipeResource::relations())->withCount('membres');

        $departementId = $moi->estAdministrateur() ? $request->query('departement_id') : $moi->departementDirigeId();
        if (is_string($departementId) && $departementId !== '') {
            $requete->where('departement_id', $departementId);
        }
        if ($request->filled('classe_id')) {
            $requete->where('classe_id', $request->query('classe_id'));
        }
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->where(fn (Builder $q) => $q->where('nom', 'ilike', $motif)
                ->orWhereHas('membres.etudiant', fn (Builder $e) => $e->whereRaw("concat(prenom, ' ', nom) ilike ?", [$motif])));
        }

        return EquipeResource::collection(Listes::trier($requete, $request, ['nom', 'created_at'], 'nom')->paginate(Listes::parPage($request)));
    }

    private function utilisateur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

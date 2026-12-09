<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Suivi\GestionRencontres;
use App\Enums\CodeErreur;
use App\Enums\FormeRencontre;
use App\Enums\Satisfaction;
use App\Enums\StatutCompteRendu;
use App\Enums\StatutRencontre;
use App\Enums\TypeProfil;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\RencontreResource;
use App\Models\Projet;
use App\Models\Rencontre;
use App\Models\Utilisateur;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Rencontres équipe–encadrant et leurs comptes rendus. */
class RencontreController extends Controller
{
    public function __construct(private readonly GestionRencontres $gestion) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['statut' => ['nullable', Rule::enum(StatutRencontre::class)], 'periode' => ['nullable', 'in:a_venir,passees'], 'projet_id' => ['nullable', 'uuid']]);
        $moi = $this->utilisateur($request);
        $requete = Rencontre::with(RencontreResource::relations());
        match ($moi->type_profil) {
            TypeProfil::Etudiant => $requete->whereHas('participants', fn (Builder $q) => $q->where('etudiant_id', $moi->id)),
            TypeProfil::Enseignant => $moi->departementDirigeId() !== null && $request->query('portee') === 'departement'
                ? $requete->whereHas('projet', fn (Builder $q) => $q->where('departement_id', $moi->departementDirigeId()))
                : $requete->where('enseignant_id', $moi->id),
            TypeProfil::Administrateur => null,
            default => abort(403),
        };
        if ($request->filled('statut')) {
            $requete->where('statut', $request->query('statut'));
        }
        if ($request->filled('projet_id')) {
            $requete->where('projet_id', (string) $request->query('projet_id'));
        }
        if ($request->query('periode') === 'a_venir') {
            $requete->where('date_prevue', '>=', now())->whereIn('statut', [StatutRencontre::Planifiee, StatutRencontre::Reportee]);
        } elseif ($request->query('periode') === 'passees') {
            $requete->where(fn (Builder $q) => $q->where('date_prevue', '<', now())->orWhereIn('statut', [StatutRencontre::Terminee, StatutRencontre::Annulee]));
        }

        return RencontreResource::collection(Listes::trier($requete, $request, ['date_prevue'], $request->query('periode') === 'passees' ? '-date_prevue' : 'date_prevue')->paginate(Listes::parPage($request)));
    }

    public function store(Request $request): RencontreResource
    {
        $donnees = $request->validate([
            'projet_id' => ['required', 'uuid'],
            'enseignant_id' => ['nullable', 'uuid'],
            'objet' => ['required', 'string', 'min:3', 'max:255'],
            'forme' => ['required', Rule::enum(FormeRencontre::class)],
            'lieu' => ['nullable', 'string', 'max:255'],
            'date_prevue' => ['required', 'date'],
        ]);
        $projet = Projet::query()->findOrFail((string) $donnees['projet_id']);
        abort_unless(Gate::allows('contribuer', $projet) || Gate::allows('encadrer', $projet), 403);
        /** @var array{enseignant_id?: string|null, objet: string, forme: string, lieu?: string|null, date_prevue: string} $donnees */
        $rencontre = $this->gestion->planifier($projet, $donnees, $this->utilisateur($request));

        return (new RencontreResource($rencontre->load(RencontreResource::relations())))->additional(['message' => 'Rencontre planifiée.']);
    }

    public function reporter(Request $request, Rencontre $rencontre): RencontreResource
    {
        $this->autoriserParticipant($request, $rencontre);
        $donnees = $request->validate(['date_prevue' => ['required', 'date'], 'motif' => ['required', 'string', 'min:3', 'max:1000']]);

        return new RencontreResource($this->gestion->reporter($rencontre, (string) $donnees['date_prevue'], (string) $donnees['motif'], $this->utilisateur($request))->load(RencontreResource::relations()));
    }

    public function annuler(Request $request, Rencontre $rencontre): RencontreResource
    {
        $this->autoriserParticipant($request, $rencontre);
        $donnees = $request->validate(['motif' => ['required', 'string', 'min:3', 'max:1000']]);

        return new RencontreResource($this->gestion->annuler($rencontre, (string) $donnees['motif'], $this->utilisateur($request))->load(RencontreResource::relations()));
    }

    public function terminer(Request $request, Rencontre $rencontre): RencontreResource
    {
        abort_unless($this->utilisateur($request)->id === $rencontre->enseignant_id, 403);
        $donnees = $request->validate(['presences' => ['present', 'array'], 'presences.*' => ['boolean']]);

        return new RencontreResource($this->gestion->terminer($rencontre, $donnees['presences'], $this->utilisateur($request))->load(RencontreResource::relations()));
    }

    /** Abandon d'un compte rendu encore en brouillon (jamais soumis). */
    public function supprimerCompteRendu(Request $request, Rencontre $rencontre): RencontreResource
    {
        abort_unless($rencontre->participants->contains('etudiant_id', $this->utilisateur($request)->id), 403);
        $cr = $rencontre->compteRendu;
        abort_if($cr === null, 404);
        if ($cr->statut !== StatutCompteRendu::Brouillon || $cr->versions()->exists()) {
            throw new ApiException('Seul un brouillon jamais soumis peut être supprimé.', CodeErreur::Conflit, 409);
        }
        $cr->delete();

        return (new RencontreResource($rencontre->refresh()->load(RencontreResource::relations())))->additional(['message' => 'Brouillon supprimé.']);
    }

    public function enregistrerCompteRendu(Request $request, Rencontre $rencontre): RencontreResource
    {
        abort_unless($rencontre->participants->contains('etudiant_id', $this->utilisateur($request)->id), 403);
        $donnees = $request->validate([
            'grandes_lignes' => ['required', 'string', 'max:10000'],
            'recommandations' => ['nullable', 'string', 'max:10000'],
            'suggestions' => ['nullable', 'string', 'max:10000'],
            'remarques' => ['nullable', 'string', 'max:10000'],
            'constat' => ['nullable', 'string', 'max:10000'],
            'etat_satisfaction' => ['nullable', Rule::enum(Satisfaction::class)],
        ]);
        $this->gestion->enregistrerCompteRendu($rencontre, $donnees, $this->utilisateur($request));

        return new RencontreResource($rencontre->fresh(RencontreResource::relations()) ?? $rencontre);
    }

    public function soumettreCompteRendu(Request $request, Rencontre $rencontre): RencontreResource
    {
        abort_unless($rencontre->participants->contains('etudiant_id', $this->utilisateur($request)->id), 403);
        $this->gestion->soumettreCompteRendu($rencontre, $this->utilisateur($request));

        return (new RencontreResource($rencontre->fresh(RencontreResource::relations()) ?? $rencontre))->additional(['message' => 'Compte rendu soumis à l\'encadrant.']);
    }

    public function examinerCompteRendu(Request $request, Rencontre $rencontre): RencontreResource
    {
        abort_unless($this->utilisateur($request)->id === $rencontre->enseignant_id, 403);
        $donnees = $request->validate([
            'decision' => ['required', 'in:APPROUVE,MODIFICATION_DEMANDEE'],
            'commentaire' => ['required_if:decision,MODIFICATION_DEMANDEE', 'nullable', 'string', 'max:5000'],
        ], ['commentaire.required_if' => 'Précisez les modifications attendues.']);
        $this->gestion->examinerCompteRendu($rencontre, $donnees['decision'] === 'APPROUVE', $donnees['commentaire'] ?? null, $this->utilisateur($request));

        return new RencontreResource($rencontre->fresh(RencontreResource::relations()) ?? $rencontre);
    }

    private function autoriserParticipant(Request $request, Rencontre $rencontre): void
    {
        $moi = $this->utilisateur($request);
        abort_unless($moi->id === $rencontre->enseignant_id || $rencontre->participants->contains('etudiant_id', $moi->id), 403);
    }

    private function utilisateur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

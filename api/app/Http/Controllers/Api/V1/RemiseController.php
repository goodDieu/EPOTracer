<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Laboratoire\GestionRemises;
use App\Enums\DecisionRestitution;
use App\Enums\EtatRestitution;
use App\Enums\StatutAffectation;
use App\Enums\StatutLigneRemise;
use App\Enums\StatutProjet;
use App\Enums\TypePiece;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Http\Resources\BonRemiseResource;
use App\Models\Affectation;
use App\Models\BonRemise;
use App\Models\LigneRemise;
use App\Models\Projet;
use App\Models\PropositionAlternative;
use App\Models\Utilisateur;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Bons de remise, alternatives, achats personnels, accusés de réception, restitution, matériel emprunté. */
class RemiseController extends Controller
{
    public function __construct(private readonly GestionRemises $remises) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $moi = $this->moi($request);
        $requete = BonRemise::with(BonRemiseResource::relations());
        match ($moi->type_profil) {
            TypeProfil::Etudiant => $requete->whereHas('projet.equipe.membres', fn (Builder $q) => $q->where('etudiant_id', $moi->id)),
            TypeProfil::Enseignant => $requete->whereHas('projet.sujet.encadrements', fn (Builder $q) => $q->where('enseignant_id', $moi->id)),
            TypeProfil::ResponsableLaboratoire => $requete->whereIn('laboratoire_id', $moi->laboratoiresGeres()),
            TypeProfil::Administrateur => null,
            default => abort(403),
        };
        if ($request->filled('statut')) {
            $request->validate(['statut' => ['in:EN_COURS,CONFIRME']]);
            $requete->where('statut', $request->query('statut'));
        }

        return BonRemiseResource::collection($requete->latest()->paginate(Listes::parPage($request)));
    }

    /** Projets du laboratoire dont le matériel attend un bon de remise ou une restitution. */
    public function aTraiter(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        abort_unless($moi->type_profil === TypeProfil::ResponsableLaboratoire, 403);
        $projets = Projet::with('equipe', 'passation')->whereIn('laboratoire_id', $moi->laboratoiresGeres())
            ->whereIn('statut', [StatutProjet::MaterielPret, StatutProjet::Realisation, StatutProjet::Soutenu])->orderBy('titre')->get();

        return response()->json(['data' => $projets->map(fn (Projet $p): array => [
            'id' => $p->id, 'titre' => $p->titre, 'equipe' => $p->equipe->nom, 'statut' => ['code' => $p->statut->value, 'libelle' => $p->statut->libelle()],
            'a_remettre' => $p->reservations()->where('statut', 'ACTIVE')->whereDoesntHave('lignesRemiseOuvertes')->count(),
            'bon_en_cours' => $p->bonsRemise()->where('statut', 'EN_COURS')->value('id'),
            'remis' => $p->affectations()->where('statut', StatutAffectation::EnCours)->count(),
            'passation_confirmee' => $p->passation?->statut->value === 'CONFIRMEE',
            'restitue' => $p->restitution()->exists(),
        ])->values()]);
    }

    public function show(Request $request, BonRemise $bon): JsonResponse
    {
        $this->verifierLecture($request, $bon);

        return response()->json(['data' => $this->resolu($request, $bon)]);
    }

    public function preparer(Request $request, Projet $projet): JsonResponse
    {
        $bon = $this->remises->preparer($projet, $this->moi($request));

        return response()->json(['message' => 'Bon de remise préparé : vérifiez chaque ligne avec l\'équipe.', 'data' => $this->resolu($request, $bon)], 201);
    }

    public function verifierLigne(Request $request, LigneRemise $ligne): JsonResponse
    {
        $donnees = $request->validate([
            'statut' => ['required', Rule::in([StatutLigneRemise::Remise->value, StatutLigneRemise::Manquante->value])],
            'quantite_remise' => ['required', 'integer', 'min:0'], 'commentaire' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->remises->verifierLigne($ligne, StatutLigneRemise::from((string) $donnees['statut']), (int) $donnees['quantite_remise'], $donnees['commentaire'] ?? null, $this->moi($request));

        return response()->json(['message' => 'Ligne vérifiée.', 'data' => $this->resolu($request, $ligne->bon)]);
    }

    public function proposerAlternative(Request $request, LigneRemise $ligne): JsonResponse
    {
        $donnees = $request->validate(['modele_id' => ['nullable', 'uuid'], 'description' => ['required', 'string', 'min:5', 'max:1000'], 'prix_estime' => ['nullable', 'integer', 'min:0']]);
        $this->remises->proposerAlternative($ligne, $donnees['modele_id'] ?? null, (string) $donnees['description'], isset($donnees['prix_estime']) ? (int) $donnees['prix_estime'] : null, $this->moi($request));

        return response()->json(['message' => 'Alternative proposée à l\'équipe.', 'data' => $this->resolu($request, $ligne->bon)], 201);
    }

    public function repondreAlternative(Request $request, PropositionAlternative $alternative): JsonResponse
    {
        $donnees = $request->validate(['decision' => ['required', 'in:ACCEPTEE,REFUSEE']]);
        $this->remises->repondreAlternative($alternative, $donnees['decision'] === 'ACCEPTEE', $this->moi($request));

        return response()->json(['message' => $donnees['decision'] === 'ACCEPTEE' ? 'Alternative acceptée.' : 'Alternative refusée.', 'data' => $this->resolu($request, $alternative->ligneRemise->bon)]);
    }

    public function achatPersonnel(Request $request, LigneRemise $ligne): JsonResponse
    {
        $donnees = $request->validate(['designation' => ['required', 'string', 'min:2', 'max:255'], 'prix_declare' => ['required', 'integer', 'min:0', 'max:100000000']]);
        $this->remises->achatPersonnel($ligne, (string) $donnees['designation'], (int) $donnees['prix_declare'], $this->moi($request));

        return response()->json(['message' => 'Achat personnel déclaré : l\'article reste votre propriété.', 'data' => $this->resolu($request, $ligne->bon)], 201);
    }

    public function accuser(Request $request, BonRemise $bon): JsonResponse
    {
        $donnees = $request->validate(['type_piece' => ['required', Rule::enum(TypePiece::class)], 'reference_piece' => ['nullable', 'string', 'max:100']]);
        $this->remises->accuserReception($bon, TypePiece::from((string) $donnees['type_piece']), $donnees['reference_piece'] ?? null, $this->moi($request));

        return response()->json(['message' => 'Réception enregistrée.', 'data' => $this->resolu($request, $bon)]);
    }

    public function confirmer(Request $request, BonRemise $bon): JsonResponse
    {
        $this->remises->confirmer($bon, $this->moi($request));

        return response()->json(['message' => 'Remise confirmée : bonne réalisation !', 'data' => $this->resolu($request, $bon)]);
    }

    public function restituer(Request $request, Projet $projet): JsonResponse
    {
        $donnees = $request->validate([
            'commentaire' => ['nullable', 'string', 'max:2000'],
            'lignes' => ['present', 'array'], 'lignes.*.affectation_id' => ['required', 'uuid', 'distinct'],
            'lignes.*.etat' => ['required', Rule::enum(EtatRestitution::class)], 'lignes.*.decision' => ['required', Rule::enum(DecisionRestitution::class)],
            'lignes.*.commentaire' => ['nullable', 'string', 'max:1000'],
        ]);
        /** @var list<array{affectation_id: string, etat: string, decision: string, commentaire?: string|null}> $lignes */
        $lignes = $donnees['lignes'];
        $this->remises->restituer($projet, $lignes, $donnees['commentaire'] ?? null, $this->moi($request));

        return response()->json(['message' => 'Restitution enregistrée.'], 201);
    }

    /** Enseignant : matériel actuellement entre les mains des équipes qu'il encadre. */
    public function materielEmprunte(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        abort_unless($moi->type_profil === TypeProfil::Enseignant, 403);
        $affectations = Affectation::with('composant.modele', 'projet.equipe')->where('statut', StatutAffectation::EnCours)
            ->whereHas('projet.sujet.encadrements', fn (Builder $q) => $q->where('enseignant_id', $moi->id))->latest('remis_le')->limit(500)->get();

        return response()->json(['data' => $affectations->map(fn (Affectation $a): array => [
            'id' => $a->id, 'identifiant' => $a->composant->identifiant, 'designation' => $a->composant->modele->designation,
            'propriete' => $a->composant->propriete->libelle(), 'projet' => ['id' => $a->projet->id, 'titre' => $a->projet->titre, 'equipe' => $a->projet->equipe->nom],
            'remis_le' => $a->remis_le->toIso8601String(),
        ])->values()]);
    }

    private function verifierLecture(Request $request, BonRemise $bon): void
    {
        $moi = $this->moi($request);
        abort_unless($moi->estAdministrateur() || $moi->gereLaboratoire($bon->laboratoire_id) || Gate::allows('view', $bon->projet) && $moi->type_profil !== TypeProfil::Csaf, 403);
    }

    /** @return array<string, mixed> */
    private function resolu(Request $request, BonRemise $bon): array
    {
        return (new BonRemiseResource($bon->fresh(BonRemiseResource::relations()) ?? $bon))->resolve($request);
    }

    private function moi(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

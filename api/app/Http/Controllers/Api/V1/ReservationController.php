<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Laboratoire\GestionReservations;
use App\Enums\StatutAffectation;
use App\Enums\StatutReservation;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReservationResource;
use App\Models\Affectation;
use App\Models\Laboratoire;
use App\Models\Projet;
use App\Models\Reservation;
use App\Models\Utilisateur;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Réservations du stock, fin d'exploration, « aucun achat », laboratoire du projet, matériel d'un projet. */
class ReservationController extends Controller
{
    public function __construct(private readonly GestionReservations $gestion) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['statut' => ['nullable', Rule::enum(StatutReservation::class)]]);
        $moi = $this->moi($request);
        $requete = Reservation::with(ReservationResource::relations());
        match ($moi->type_profil) {
            TypeProfil::Etudiant => $requete->whereHas('projet.equipe.membres', fn (Builder $q) => $q->where('etudiant_id', $moi->id)),
            TypeProfil::ResponsableLaboratoire => $requete->whereHas('projet', fn (Builder $q) => $q->whereIn('laboratoire_id', $moi->laboratoiresGeres())),
            TypeProfil::Administrateur => null,
            default => abort(403),
        };
        $requete->where('statut', $request->query('statut', StatutReservation::Active->value));
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->whereHas('projet', fn (Builder $q) => $q->where('titre', 'ilike', $motif)->orWhereHas('equipe', fn (Builder $e) => $e->where('nom', 'ilike', $motif)));
        }

        return ReservationResource::collection($requete->latest()->paginate(Listes::parPage($request)));
    }

    public function store(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('contribuer', $projet);
        $donnees = $request->validate(['composant_id' => ['nullable', 'uuid'], 'lot_id' => ['nullable', 'uuid'], 'quantite' => ['required', 'integer', 'min:1', 'max:100000']]);
        /** @var array{composant_id?: string|null, lot_id?: string|null, quantite: int} $donnees */
        $reservation = $this->gestion->reserver($projet, $donnees, $this->moi($request));

        return response()->json(['message' => 'Matériel réservé jusqu\'au '.$reservation->expire_le->format('d/m/Y').'.', 'data' => (new ReservationResource($reservation->load(ReservationResource::relations())))->resolve($request)], 201);
    }

    public function destroy(Request $request, Reservation $reservation): JsonResponse
    {
        $moi = $this->moi($request);
        $proprietaire = $moi->id === $reservation->etudiant_id || $reservation->projet->equipe->aPourChef($moi);
        $gestionnaire = $moi->estAdministrateur() || $moi->gereLaboratoire($reservation->projet->laboratoire_id);
        abort_unless($proprietaire || $gestionnaire, 403);
        $donnees = $request->validate(['motif' => [$proprietaire ? 'nullable' : 'required', 'string', 'min:3', 'max:1000']]);
        $this->gestion->annuler($reservation, $donnees['motif'] ?? null, $moi);

        return response()->json(['message' => 'Réservation annulée : le matériel est remis en stock.']);
    }

    public function finExploration(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('piloter', $projet);
        $this->gestion->terminerExploration($projet, $this->moi($request));

        return response()->json(['message' => 'Exploration terminée : rédigez maintenant la liste d\'achat.']);
    }

    public function aucunAchat(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('piloter', $projet);
        $donnees = $request->validate(['motif' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->gestion->aucunAchat($projet, (string) $donnees['motif'], $this->moi($request));

        return response()->json(['message' => 'C\'est noté : le laboratoire prépare la remise du matériel réservé.']);
    }

    public function affecterLaboratoire(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('diriger', $projet);
        $donnees = $request->validate(['laboratoire_id' => ['required', 'uuid']]);
        $laboratoire = Laboratoire::query()->findOrFail((string) $donnees['laboratoire_id']);
        $this->gestion->affecterLaboratoire($projet, $laboratoire, $this->moi($request));

        return response()->json(['message' => 'Projet rattaché au '.$laboratoire->nom.'.']);
    }

    /** Matériel d'un projet : réservations actives et composants remis. */
    public function materiel(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('view', $projet);
        $reservations = Reservation::with(ReservationResource::relations())->where('projet_id', $projet->id)->where('statut', StatutReservation::Active)->latest()->get();
        $affectations = Affectation::with('composant.modele')->where('projet_id', $projet->id)->latest('remis_le')->get();

        return response()->json(['data' => [
            'laboratoire' => $projet->laboratoire ? ['id' => $projet->laboratoire->id, 'nom' => $projet->laboratoire->nom] : null,
            'reservations' => ReservationResource::collection($reservations)->resolve($request),
            'remis' => $affectations->map(fn (Affectation $a): array => [
                'id' => $a->id, 'composant_id' => $a->composant_id, 'identifiant' => $a->composant->identifiant, 'designation' => $a->composant->modele->designation,
                'propriete' => $a->composant->propriete->libelle(), 'remis_le' => $a->remis_le->toIso8601String(), 'restitue_le' => $a->restitue_le?->toIso8601String(),
                'en_cours' => $a->statut === StatutAffectation::EnCours,
            ])->values(),
            'restitue' => $projet->restitution()->exists(),
        ]]);
    }

    private function moi(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

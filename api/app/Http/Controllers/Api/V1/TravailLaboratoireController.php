<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Achats\GestionAchats;
use App\Actions\Laboratoire\GestionStock;
use App\Enums\DecisionDefaut;
use App\Enums\StatutApprovisionnement;
use App\Enums\StatutDefaut;
use App\Http\Controllers\Controller;
use App\Http\Resources\TransmissionResource;
use App\Models\Composant;
use App\Models\Defaut;
use App\Models\Inventaire;
use App\Models\LigneApprovisionnement;
use App\Models\LigneInventaire;
use App\Models\Transmission;
use App\Models\Utilisateur;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Travail du responsable de laboratoire : inventaires physiques, défauts, approvisionnements. */
class TravailLaboratoireController extends Controller
{
    public function __construct(private readonly GestionStock $stock, private readonly GestionAchats $achats) {}

    // ----- Inventaires -----

    public function inventaires(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $requete = Inventaire::with('laboratoire', 'responsable')->withCount(['lignes', 'lignes as comptees' => fn (Builder $q) => $q->whereNotNull('quantite_reelle'),
            'lignes as ecarts' => fn (Builder $q) => $q->where('regularise', true)])->latest();
        if (! $moi->estAdministrateur()) {
            $requete->whereIn('laboratoire_id', $moi->laboratoiresGeres());
        }

        return response()->json(['data' => $requete->limit(50)->get()->map(fn (Inventaire $i): array => [
            'id' => $i->id, 'laboratoire' => ['id' => $i->laboratoire->id, 'nom' => $i->laboratoire->nom], 'responsable' => $i->responsable?->nom_complet,
            'statut' => ['code' => $i->statut->value, 'libelle' => $i->statut->libelle()], 'date' => $i->created_at->toIso8601String(), 'termine_le' => $i->termine_le?->toIso8601String(),
            'lignes' => (int) $i->getAttribute('lignes_count'), 'comptees' => (int) $i->getAttribute('comptees'), 'ecarts' => (int) $i->getAttribute('ecarts'),
        ])->values()]);
    }

    public function inventaire(Request $request, Inventaire $inventaire): JsonResponse
    {
        $this->verifierLaboratoire($request, $inventaire->laboratoire_id);
        $inventaire->load('laboratoire', 'lignes.composant.modele', 'lignes.composant.emplacement', 'lignes.lot.modele', 'lignes.lot.emplacement');

        return response()->json(['data' => [
            'id' => $inventaire->id, 'laboratoire' => $inventaire->laboratoire->nom, 'statut' => ['code' => $inventaire->statut->value, 'libelle' => $inventaire->statut->libelle()],
            'date' => $inventaire->created_at->toIso8601String(),
            'lignes' => $inventaire->lignes->sortBy(fn (LigneInventaire $l): string => ($l->composant->modele->designation ?? $l->lot->modele->designation ?? '').($l->composant->identifiant ?? ''))
                ->map(fn (LigneInventaire $l): array => [
                    'id' => $l->id,
                    'designation' => $l->composant->modele->designation ?? $l->lot->modele->designation ?? '',
                    'identifiant' => $l->composant?->identifiant,
                    'emplacement' => $l->composant->emplacement->nom ?? $l->lot->emplacement->nom ?? '',
                    'type' => $l->composant_id !== null ? 'Composant' : 'Lot',
                    'quantite_theorique' => $l->quantite_theorique,
                    'quantite_reelle' => $l->quantite_reelle,
                    'regularise' => $l->regularise,
                ])->values(),
        ]]);
    }

    public function demarrerInventaire(Request $request): JsonResponse
    {
        $donnees = $request->validate(['laboratoire_id' => ['required', 'uuid']]);
        $this->verifierLaboratoire($request, (string) $donnees['laboratoire_id'], true);
        $inventaire = $this->stock->demarrerInventaire((string) $donnees['laboratoire_id'], $this->moi($request));

        return response()->json(['message' => 'Inventaire démarré : comptez chaque ligne (0 pour un élément absent).', 'data' => ['id' => $inventaire->id]], 201);
    }

    public function compter(Request $request, Inventaire $inventaire, LigneInventaire $ligne): JsonResponse
    {
        abort_unless($ligne->inventaire_id === $inventaire->id, 404);
        $this->verifierLaboratoire($request, $inventaire->laboratoire_id, true);
        $donnees = $request->validate(['quantite_reelle' => ['present', 'nullable', 'integer', 'min:0', 'max:1000000']]);
        $this->stock->compter($ligne, isset($donnees['quantite_reelle']) ? (int) $donnees['quantite_reelle'] : null);

        return response()->json(['message' => 'Décompte enregistré.']);
    }

    public function terminerInventaire(Request $request, Inventaire $inventaire): JsonResponse
    {
        $this->verifierLaboratoire($request, $inventaire->laboratoire_id, true);
        $this->stock->terminerInventaire($inventaire, $this->moi($request));

        return response()->json(['message' => 'Inventaire clôturé : les écarts ont été régularisés.']);
    }

    // ----- Défauts -----

    public function defauts(Request $request): JsonResponse
    {
        $request->validate(['statut' => ['nullable', Rule::enum(StatutDefaut::class)]]);
        $moi = $this->moi($request);
        $requete = Defaut::with('composant.modele', 'composant.emplacement.laboratoire', 'etudiant', 'responsable', 'affectation.projet')->latest();
        if (! $moi->estAdministrateur()) {
            $requete->whereHas('composant.emplacement', fn (Builder $q) => $q->whereIn('laboratoire_id', $moi->laboratoiresGeres()));
        }
        if ($request->filled('statut')) {
            $requete->where('statut', $request->query('statut'));
        }

        return response()->json(['data' => $requete->limit(200)->get()->map(fn (Defaut $d): array => [
            'id' => $d->id, 'composant' => ['id' => $d->composant->id, 'identifiant' => $d->composant->identifiant, 'designation' => $d->composant->modele->designation],
            'projet' => $d->affectation?->projet->titre, 'etudiant' => $d->etudiant->nom_complet, 'description' => $d->description,
            'statut' => ['code' => $d->statut->value, 'libelle' => $d->statut->libelle()], 'decision' => $d->decision?->libelle(), 'commentaire' => $d->commentaire,
            'date' => $d->created_at->toIso8601String(), 'traite_le' => $d->traite_le?->toIso8601String(), 'responsable' => $d->responsable?->nom_complet,
        ])->values()]);
    }

    public function signalerDefaut(Request $request, Composant $composant): JsonResponse
    {
        $donnees = $request->validate(['description' => ['required', 'string', 'min:10', 'max:2000']]);
        $this->stock->signalerDefaut($composant, (string) $donnees['description'], $this->moi($request));

        return response()->json(['message' => 'Défaut signalé au laboratoire.'], 201);
    }

    public function deciderDefaut(Request $request, Defaut $defaut): JsonResponse
    {
        $this->verifierLaboratoire($request, $defaut->composant->emplacement->laboratoire_id ?? '', true);
        $donnees = $request->validate(['decision' => ['required', Rule::enum(DecisionDefaut::class)], 'commentaire' => ['nullable', 'string', 'max:2000']]);
        $this->stock->deciderDefaut($defaut, DecisionDefaut::from((string) $donnees['decision']), $donnees['commentaire'] ?? null, $this->moi($request));

        return response()->json(['message' => 'Défaut traité.']);
    }

    // ----- Approvisionnements -----

    public function approvisionnements(Request $request): AnonymousResourceCollection
    {
        $request->validate(['etat' => ['nullable', 'in:en_cours,termines']]);
        $moi = $this->moi($request);
        $requete = Transmission::with(TransmissionResource::relations());
        if (! $moi->estAdministrateur()) {
            $requete->whereIn('laboratoire_id', $moi->laboratoiresGeres());
        }
        match ($request->query('etat')) {
            'termines' => $requete->whereHas('rapport'),
            'en_cours' => $requete->whereDoesntHave('rapport'),
            default => null,
        };

        return TransmissionResource::collection($requete->latest()->paginate(Listes::parPage($request)));
    }

    public function mettreAJourLigne(Request $request, LigneApprovisionnement $ligne): JsonResponse
    {
        $this->verifierLaboratoire($request, $ligne->transmission->laboratoire_id, true);
        $donnees = $request->validate([
            'statut' => ['required', Rule::in([StatutApprovisionnement::Commandee->value, StatutApprovisionnement::Recue->value, StatutApprovisionnement::Indisponible->value])],
            'fournisseur' => ['nullable', 'string', 'max:150'], 'commandee_le' => ['nullable', 'date'],
            'quantite_recue' => ['nullable', 'integer', 'min:1', 'max:100000'], 'prix_reel_unitaire' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'emplacement_id' => ['nullable', 'uuid'], 'modele_id' => ['nullable', 'uuid'], 'motif_indisponibilite' => ['nullable', 'string', 'max:1000'],
        ]);
        /** @var array{statut: string, fournisseur?: string|null, commandee_le?: string|null, quantite_recue?: int|null, prix_reel_unitaire?: int|null, emplacement_id?: string|null, modele_id?: string|null, motif_indisponibilite?: string|null} $donnees */
        $this->achats->mettreAJourLigne($ligne, $donnees, $this->moi($request));

        return response()->json(['message' => match ($donnees['statut']) {
            'RECUE' => 'Réception enregistrée : le matériel est entré en stock et réservé pour le projet.',
            'COMMANDEE' => 'Commande enregistrée.',
            default => 'Article déclaré indisponible.',
        }]);
    }

    public function rapport(Request $request, Transmission $transmission): JsonResponse
    {
        $this->verifierLaboratoire($request, $transmission->laboratoire_id, true);
        $donnees = $request->validate(['commentaire' => ['nullable', 'string', 'max:2000']]);
        $rapport = $this->achats->rapport($transmission, $donnees['commentaire'] ?? null, $this->moi($request));

        return response()->json(['message' => 'Rapport remis : l\'équipe et le CSAF sont prévenus.', 'data' => ['total_reel' => $rapport->total_reel]], 201);
    }

    private function verifierLaboratoire(Request $request, string $laboratoireId, bool $responsableSeulement = false): void
    {
        $moi = $this->moi($request);
        abort_unless($moi->gereLaboratoire($laboratoireId) || (! $responsableSeulement && $moi->estAdministrateur()), 403);
    }

    private function moi(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

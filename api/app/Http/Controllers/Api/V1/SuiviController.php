<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Entreprises\GestionEntreprises;
use App\Actions\Suivi\GestionSuivi;
use App\Enums\EtatPrototype;
use App\Enums\NatureEcheance;
use App\Enums\RoleJury;
use App\Enums\StatutSignalement;
use App\Enums\StatutSoutenance;
use App\Enums\TypeDocument;
use App\Enums\TypeProfil;
use App\Enums\TypeProjet;
use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\SoutenanceResource;
use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\Echeance;
use App\Models\Projet;
use App\Models\RepresentantEntreprise;
use App\Models\Signalement;
use App\Models\Soutenance;
use App\Models\Utilisateur;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Échéances, soutenances, documents, passation, publication et signalements. */
class SuiviController extends Controller
{
    public function __construct(private readonly GestionSuivi $suivi) {}

    // ----- Échéances -----

    public function echeances(Request $request): JsonResponse
    {
        $moi = $this->utilisateur($request);
        $annee = AnneeAcademique::ouverte();
        $departement = $moi->departementId() ?? $moi->departementDirigeId() ?? $request->query('departement_id');
        $requete = Echeance::with('departement')->where('annee_id', $annee?->id)->orderBy('date_limite');
        if (! $moi->estAdministrateur() || $departement !== null) {
            abort_if($departement === null, 403);
            $requete->where('departement_id', $departement);
        }

        return response()->json(['data' => $requete->get()->map(fn (Echeance $e): array => [
            'id' => $e->id,
            'nature' => ['code' => $e->nature->value, 'libelle' => $e->nature->libelle()],
            'type_projet' => $e->type_projet->value,
            'date_limite' => $e->date_limite->toDateString(),
            'departement' => $e->departement->nom,
            'depassee' => $e->date_limite->endOfDay()->isPast(),
        ])->values()]);
    }

    public function fixerEcheance(Request $request): JsonResponse
    {
        $moi = $this->utilisateur($request);
        $departement = $moi->departementDirigeId();
        abort_if($departement === null, 403);
        $donnees = $request->validate([
            'nature' => ['required', Rule::enum(NatureEcheance::class)],
            'type_projet' => ['required', Rule::enum(TypeProjet::class)],
            'date_limite' => ['required', 'date'],
        ]);
        $echeance = $this->suivi->fixerEcheance($departement, NatureEcheance::from((string) $donnees['nature']), TypeProjet::from((string) $donnees['type_projet']), (string) $donnees['date_limite'], $moi);

        return response()->json(['message' => 'Échéance enregistrée.', 'data' => ['id' => $echeance->id]]);
    }

    public function supprimerEcheance(Request $request, Echeance $echeance): Response
    {
        abort_unless($this->utilisateur($request)->departementDirigeId() === $echeance->departement_id, 403);
        $echeance->delete();

        return response()->noContent();
    }

    // ----- Soutenances -----

    public function soutenances(Request $request): AnonymousResourceCollection
    {
        $moi = $this->utilisateur($request);
        $requete = Soutenance::with(SoutenanceResource::relations())->where('statut', '!=', StatutSoutenance::Annulee);
        match (true) {
            $moi->estAdministrateur() => null,
            $moi->departementDirigeId() !== null => $requete->whereHas('projet', fn (Builder $q) => $q->where('departement_id', $moi->departementDirigeId())),
            $moi->type_profil === TypeProfil::Enseignant => $requete->where(fn (Builder $q) => $q->whereHas('jury', fn (Builder $j) => $j->where('enseignant_id', $moi->id))
                ->orWhereHas('projet.sujet.encadrements', fn (Builder $e) => $e->where('enseignant_id', $moi->id))),
            $moi->type_profil === TypeProfil::Etudiant => $requete->whereHas('projet.equipe.membres', fn (Builder $q) => $q->where('etudiant_id', $moi->id)),
            default => abort(403),
        };
        if ($request->filled('projet_id')) {
            $request->validate(['projet_id' => ['uuid']]);
            $requete->where('projet_id', (string) $request->query('projet_id'));
        }

        return SoutenanceResource::collection($requete->orderBy('date_soutenance')->paginate(Listes::parPage($request)));
    }

    public function planifierSoutenance(Request $request, Projet $projet): SoutenanceResource
    {
        Gate::authorize('diriger', $projet);
        $donnees = $request->validate([
            'date' => ['required', 'date', 'after:now'],
            'lieu' => ['required', 'string', 'max:150'],
            'jury' => ['required', 'array', 'min:2', 'max:12'],
            'jury.*.enseignant_id' => ['required', 'uuid', 'distinct'],
            'jury.*.role' => ['required', Rule::enum(RoleJury::class)],
        ], ['jury.min' => 'Le jury compte au moins deux enseignants.']);
        /** @var list<array{enseignant_id: string, role: string}> $jury */
        $jury = $donnees['jury'];
        $soutenance = $this->suivi->planifierSoutenance($projet, (string) $donnees['date'], (string) $donnees['lieu'], $jury, $this->utilisateur($request));

        return (new SoutenanceResource($soutenance->load(SoutenanceResource::relations())))->additional(['message' => 'Soutenance planifiée : l\'équipe et le jury sont prévenus.']);
    }

    public function annulerSoutenance(Request $request, Soutenance $soutenance): SoutenanceResource
    {
        Gate::authorize('diriger', $soutenance->projet);
        $donnees = $request->validate(['motif' => ['required', 'string', 'min:5', 'max:1000']]);

        return new SoutenanceResource($this->suivi->annulerSoutenance($soutenance, (string) $donnees['motif'], $this->utilisateur($request))->load(SoutenanceResource::relations()));
    }

    public function resultatSoutenance(Request $request, Soutenance $soutenance): SoutenanceResource
    {
        Gate::authorize('diriger', $soutenance->projet);
        $donnees = $request->validate(['resultat' => ['required', 'string', 'min:2', 'max:5000'], 'note' => ['nullable', 'numeric', 'min:0', 'max:20']]);

        return new SoutenanceResource($this->suivi->resultatSoutenance($soutenance, (string) $donnees['resultat'], isset($donnees['note']) ? (float) $donnees['note'] : null, $this->utilisateur($request))->load(SoutenanceResource::relations()));
    }

    // ----- Documents -----

    public function documents(Request $request, Projet $projet): AnonymousResourceCollection
    {
        Gate::authorize('view', $projet);

        $requete = $projet->documents()->with(DocumentResource::relations())->latest();
        // Lecteur de la base de connaissances : les livrables de l'équipe, pas les documents internes de l'entreprise.
        $moi = $this->utilisateur($request);
        if (! $projet->equipe->aPourMembre($moi) && ! $projet->estEncadrePar($moi) && $moi->departementDirigeId() !== $projet->departement_id
            && ! $moi->estAdministrateur() && $moi->type_profil !== TypeProfil::Entreprise) {
            $requete->where('type', '!=', TypeDocument::RessourceEntreprise);
        }
        // L'entreprise marraine ne voit que les livrables que le chef de département lui a ouverts.
        if ($this->utilisateur($request)->type_profil === TypeProfil::Entreprise) {
            $entreprise = $this->utilisateur($request)->representant->entreprise_id ?? '';
            $requete->where(fn (Builder $q) => $q->whereHas('acces', fn (Builder $a) => $a->where('entreprise_id', $entreprise))
                ->orWhereIn('depose_par_id', RepresentantEntreprise::where('entreprise_id', $entreprise)->select('utilisateur_id')));
        }

        return DocumentResource::collection($requete->get());
    }

    public function deposer(Request $request, Projet $projet): DocumentResource
    {
        Gate::authorize('contribuer', $projet);
        $request->validate([
            'type' => ['required', Rule::enum(TypeDocument::class)],
            'fichier' => ['required', 'file', 'max:'.GestionSuivi::TAILLE_MAX_KO, 'mimetypes:'.implode(',', GestionSuivi::MIMES)],
        ], [
            'fichier.mimetypes' => 'Format non accepté : PDF, Word, PowerPoint, Excel, OpenDocument, image, texte ou archive ZIP.',
            'fichier.max' => 'Le fichier ne doit pas dépasser 20 Mo.',
        ]);
        $fichier = $request->file('fichier');
        abort_unless($fichier instanceof UploadedFile, 422);
        if ($request->input('type') === TypeDocument::RessourceEntreprise->value) {
            throw ValidationException::withMessages(['type' => 'Ce type est réservé aux documents de l\'entreprise.']);
        }
        $document = $this->suivi->deposerDocument($projet, TypeDocument::from((string) $request->input('type')), $fichier, $this->utilisateur($request));

        return (new DocumentResource($document->load(DocumentResource::relations())))->additional(['message' => 'Document déposé.']);
    }

    public function telecharger(Request $request, Document $document): StreamedResponse
    {
        Gate::authorize('view', $document->projet);
        if ($this->utilisateur($request)->type_profil === TypeProfil::Entreprise) {
            abort_unless(GestionEntreprises::peutLire($this->utilisateur($request), $document), 403);
        }
        abort_unless(Storage::disk('local')->exists($document->chemin), 404);

        return Storage::disk('local')->download($document->chemin, $document->nom, ['Content-Type' => $document->format_mime]);
    }

    public function supprimerDocument(Request $request, Document $document): Response
    {
        abort_unless($document->depose_par_id === $this->utilisateur($request)->id, 403);
        $this->suivi->supprimerDocument($document, $this->utilisateur($request));

        return response()->noContent();
    }

    public function avisDocument(Request $request, Document $document): DocumentResource
    {
        Gate::authorize('encadrer', $document->projet);
        $donnees = $request->validate([
            'critique' => ['required', 'string', 'min:5', 'max:10000'],
            'remarques' => ['nullable', 'string', 'max:10000'],
            'suggestions' => ['nullable', 'string', 'max:10000'],
        ]);
        $this->suivi->avisDocument($document, (string) $donnees['critique'], $donnees['remarques'] ?? null, $donnees['suggestions'] ?? null, $this->utilisateur($request));

        return new DocumentResource($document->load(DocumentResource::relations()));
    }

    /** Rapports déposés par les équipes encadrées. */
    public function rapportsAEncadrer(Request $request): AnonymousResourceCollection
    {
        $moi = $this->utilisateur($request);
        abort_unless($moi->type_profil === TypeProfil::Enseignant, 403);
        $requete = Document::with(DocumentResource::relations())
            ->where('type', TypeDocument::Rapport)
            ->whereHas('projet.sujet.encadrements', fn (Builder $q) => $q->where('enseignant_id', $moi->id));
        if ($request->query('statut') === 'a_lire') {
            $requete->whereDoesntHave('avis', fn (Builder $q) => $q->where('enseignant_id', $moi->id));
        }

        return DocumentResource::collection($requete->latest()->paginate(Listes::parPage($request)));
    }

    // ----- Passation, publication, signalements -----

    public function passation(Projet $projet): JsonResponse
    {
        Gate::authorize('view', $projet);
        $fiche = $projet->passation;

        return response()->json(['data' => $fiche ? [
            'etat_prototype' => ['code' => $fiche->etat_prototype->value, 'libelle' => $fiche->etat_prototype->libelle()],
            'difficultes' => $fiche->difficultes,
            'pistes_amelioration' => $fiche->pistes_amelioration,
            'statut' => ['code' => $fiche->statut->value, 'libelle' => $fiche->statut->libelle()],
            'etat_confirme' => $fiche->etat_confirme ? ['code' => $fiche->etat_confirme->value, 'libelle' => $fiche->etat_confirme->libelle()] : null,
            'commentaire_enseignant' => $fiche->commentaire_enseignant,
            'redacteur' => $fiche->redacteur?->nom_complet,
            'confirmeur' => $fiche->confirmeur?->nom_complet,
            'confirme_le' => $fiche->confirme_le?->toIso8601String(),
        ] : null]);
    }

    public function deposerPassation(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('piloter', $projet);
        $donnees = $request->validate([
            'etat_prototype' => ['required', Rule::enum(EtatPrototype::class)],
            'difficultes' => ['nullable', 'string', 'max:10000'],
            'pistes_amelioration' => ['nullable', 'string', 'max:10000'],
        ]);
        $this->suivi->deposerPassation($projet, EtatPrototype::from((string) $donnees['etat_prototype']), $donnees['difficultes'] ?? null, $donnees['pistes_amelioration'] ?? null, $this->utilisateur($request));

        return response()->json(['message' => 'Fiche de passation déposée : l\'encadrant doit confirmer l\'état du prototype.']);
    }

    public function confirmerPrototype(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('encadrer', $projet);
        $donnees = $request->validate(['etat_prototype' => ['required', Rule::enum(EtatPrototype::class)], 'commentaire' => ['nullable', 'string', 'max:5000']]);
        $this->suivi->confirmerPrototype($projet, EtatPrototype::from((string) $donnees['etat_prototype']), $donnees['commentaire'] ?? null, $this->utilisateur($request));

        return response()->json(['message' => 'État du prototype confirmé.']);
    }

    public function publier(Request $request, Projet $projet): JsonResponse
    {
        abort_unless(Gate::allows('piloter', $projet) || Gate::allows('encadrer', $projet), 403);
        $this->suivi->publier($projet, $this->utilisateur($request));

        return response()->json(['message' => 'Projet publié dans la base de connaissances et clôturé.']);
    }

    public function signaler(Request $request, Projet $projet): JsonResponse
    {
        abort_unless($projet->publie_base_connaissances, 404);
        $moi = $this->utilisateur($request);
        abort_unless($moi->estAdministrateur() || ($moi->departementId() ?? $moi->departementDirigeId()) === $projet->departement_id, 403);
        $donnees = $request->validate(['description' => ['required', 'string', 'min:10', 'max:5000']]);
        $this->suivi->signaler($projet, (string) $donnees['description'], $moi);

        return response()->json(['message' => 'Merci : votre signalement a été transmis au chef de département.'], 201);
    }

    public function signalements(Request $request): JsonResponse
    {
        $moi = $this->utilisateur($request);
        $requete = Signalement::with(['projet', 'utilisateur'])->latest();
        if (! $moi->estAdministrateur()) {
            abort_if($moi->departementDirigeId() === null, 403);
            $requete->whereHas('projet', fn (Builder $q) => $q->where('departement_id', $moi->departementDirigeId()));
        }
        if ($request->filled('statut')) {
            $requete->where('statut', $request->query('statut'));
        }

        return response()->json(['data' => $requete->limit(200)->get()->map(fn (Signalement $s): array => [
            'id' => $s->id,
            'projet' => ['id' => $s->projet->id, 'titre' => $s->projet->titre],
            'auteur' => $s->utilisateur?->nom_complet,
            'description' => $s->description,
            'statut' => ['code' => $s->statut->value, 'libelle' => $s->statut->libelle()],
            'reponse' => $s->reponse,
            'date' => $s->created_at->toIso8601String(),
        ])->values()]);
    }

    public function traiterSignalement(Request $request, Signalement $signalement): JsonResponse
    {
        $moi = $this->utilisateur($request);
        abort_unless($moi->estAdministrateur() || $moi->departementDirigeId() === $signalement->projet->departement_id, 403);
        abort_if($signalement->statut === StatutSignalement::Traite, 409);
        $donnees = $request->validate(['reponse' => ['required', 'string', 'min:3', 'max:5000']]);
        $this->suivi->traiterSignalement($signalement, (string) $donnees['reponse'], $moi);

        return response()->json(['message' => 'Signalement traité.']);
    }

    private function utilisateur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\ListeOfficielle\ConfirmerImport;
use App\Enums\CodeErreur;
use App\Enums\StatutImport;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EtudiantAutoriseRequest;
use App\Http\Resources\Admin\EtudiantAutoriseResource;
use App\Models\EtudiantAutorise;
use App\Models\ImportEtudiants;
use App\Models\Utilisateur;
use App\Services\GestionOrganisation;
use App\Services\ListeOfficielle\AnalyseurImport;
use App\Services\ListeOfficielle\LecteurFichier;
use App\Services\Tableur;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Liste officielle des étudiants : consultation, saisie manuelle et import en deux temps.
 */
class ListeOfficielleController extends Controller
{
    public function __construct(private readonly GestionOrganisation $organisation) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', EtudiantAutorise::class);
        $request->validate(['statut' => ['nullable', 'in:inscrit,non_inscrit']]);

        $requete = EtudiantAutorise::with(['institut', 'departement', 'filiere', 'classe', 'utilisateur']);
        foreach (['departement_id', 'filiere_id', 'classe_id', 'institut_id'] as $filtre) {
            if ($request->filled($filtre)) {
                $requete->where($filtre, $request->query($filtre));
            }
        }
        if ($request->query('statut') === 'inscrit') {
            $requete->whereNotNull('utilisateur_id');
        } elseif ($request->query('statut') === 'non_inscrit') {
            $requete->whereNull('utilisateur_id');
        }
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->where(fn (Builder $q) => $q->whereAny(['ine', 'email'], 'ilike', $motif)
                ->orWhereHas('utilisateur', fn (Builder $u) => $u->whereRaw("concat(prenom, ' ', nom) ilike ?", [$motif])));
        }

        $collection = EtudiantAutoriseResource::collection(
            Listes::trier($requete, $request, ['ine', 'email', 'created_at', 'inscrit_le'], 'ine')->paginate(Listes::parPage($request)),
        );

        return $collection->additional(['statistiques' => [
            'total' => EtudiantAutorise::count(),
            'inscrits' => EtudiantAutorise::whereNotNull('utilisateur_id')->count(),
        ]]);
    }

    public function store(EtudiantAutoriseRequest $request): EtudiantAutoriseResource
    {
        Gate::authorize('create', EtudiantAutorise::class);
        $ligne = $this->organisation->creer(new EtudiantAutorise, $request->validated(), $this->acteur($request));

        return new EtudiantAutoriseResource($ligne->load(['institut', 'departement', 'filiere', 'classe', 'utilisateur']));
    }

    public function update(EtudiantAutoriseRequest $request, EtudiantAutorise $etudiantAutorise): EtudiantAutoriseResource
    {
        Gate::authorize('update', $etudiantAutorise);
        if ($etudiantAutorise->estInscrit() && ($request->has('ine') || $request->has('email'))
            && ($request->input('ine', $etudiantAutorise->ine) !== $etudiantAutorise->ine || $request->input('email', $etudiantAutorise->email) !== $etudiantAutorise->email)) {
            throw new ApiException('Cet étudiant est déjà inscrit : son INE et son e-mail ne peuvent plus être modifiés ici.', CodeErreur::Conflit, 409);
        }
        $this->organisation->modifier($etudiantAutorise, $request->validated(), $this->acteur($request));

        return new EtudiantAutoriseResource($etudiantAutorise->load(['institut', 'departement', 'filiere', 'classe', 'utilisateur']));
    }

    public function destroy(Request $request, EtudiantAutorise $etudiantAutorise): Response
    {
        Gate::authorize('delete', $etudiantAutorise);
        $this->organisation->supprimer($etudiantAutorise, $this->acteur($request));

        return response()->noContent();
    }

    /** Étape 1 : lecture et analyse du fichier, sans rien enregistrer dans la liste. */
    public function analyser(Request $request, LecteurFichier $lecteur, AnalyseurImport $analyseur): JsonResponse
    {
        Gate::authorize('create', EtudiantAutorise::class);
        $request->validate(['fichier' => ['required', 'file', 'max:5120']], [
            'fichier.required' => 'Choisissez un fichier à importer.',
            'fichier.max' => 'Le fichier ne doit pas dépasser 5 Mo.',
        ]);

        $fichier = $request->file('fichier');
        abort_unless($fichier instanceof UploadedFile, 422);
        $lecture = $lecteur->lire($fichier);
        $analyse = $analyseur->analyser($lecture['lignes']);

        $import = ImportEtudiants::create([
            'utilisateur_id' => $this->acteur($request)->id,
            'nom_fichier' => mb_substr($fichier->getClientOriginalName(), 0, 255),
            'format' => $lecture['format'],
            'statut' => StatutImport::Analyse,
            'lignes' => $analyse['lignes'],
            'resume' => $analyse['resume'],
        ]);

        return response()->json(['data' => [
            'id' => $import->id,
            'nom_fichier' => $import->nom_fichier,
            'format' => $import->format,
            'resume' => $analyse['resume'],
            'lignes' => $analyse['lignes'],
        ]], 201);
    }

    /** Étape 2 : enregistrement des lignes nouvelles. */
    public function confirmer(Request $request, ImportEtudiants $import, ConfirmerImport $confirmer): JsonResponse
    {
        Gate::authorize('create', EtudiantAutorise::class);
        abort_unless($import->utilisateur_id === $this->acteur($request)->id, 404);
        $bilan = $confirmer($import, $this->acteur($request));

        $message = "{$bilan['ajoutes']} étudiant(s) ajouté(s) à la liste officielle.";
        if ($bilan['comptes_actives'] > 0) {
            $message .= " {$bilan['comptes_actives']} compte(s) en attente activé(s) automatiquement.";
        }

        return response()->json(['message' => $message, 'data' => $bilan]);
    }

    public function annuler(Request $request, ImportEtudiants $import): Response
    {
        Gate::authorize('create', EtudiantAutorise::class);
        abort_unless($import->utilisateur_id === $this->acteur($request)->id, 404);
        if ($import->statut === StatutImport::Analyse) {
            $import->forceFill(['statut' => StatutImport::Annule])->save();
        }

        return response()->noContent();
    }

    /** Modèles vierges téléchargeables : JSON, CSV, Excel. */
    public function modele(string $format): SymfonyResponse
    {
        Gate::authorize('viewAny', EtudiantAutorise::class);
        abort_unless(in_array($format, ['json', 'csv', 'xlsx'], true), 404);

        if ($format === 'json') {
            $exemple = ['institut' => ['nom' => 'Institut du Génie Informatique et Télécommunications', 'departements' => [[
                'nom' => 'Génie Informatique',
                'filieres' => [['nom' => 'Génie Logiciel', 'classes' => [['nom' => 'CI1 GL', 'etudiants' => [
                    ['INE' => 'N01234520231', 'email' => 'amadou.ouedraogo@exemple.bf'],
                    ['INE' => 'N06789020232', 'email' => 'fatimata.kabore@exemple.bf'],
                ]]]]],
            ]]]];

            return response()->streamDownload(
                fn () => print (json_encode($exemple, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                'modele-liste-etudiants.json',
                ['Content-Type' => 'application/json'],
            );
        }

        return Tableur::telecharger($format, 'modele-liste-etudiants', ['institut', 'departement', 'filiere', 'classe', 'INE', 'email'], [
            ['Institut du Génie Informatique et Télécommunications', 'Génie Informatique', 'Génie Logiciel', 'CI1 GL', 'N01234520231', 'amadou.ouedraogo@exemple.bf'],
            ['Institut du Génie Informatique et Télécommunications', 'Génie Informatique', 'Génie Logiciel', 'CI1 GL', 'N06789020232', 'fatimata.kabore@exemple.bf'],
        ]);
    }

    private function acteur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ProjetsAnterieurs\GestionArchives;
use App\Actions\Suivi\GestionSuivi;
use App\Enums\ActionAudit;
use App\Enums\EtatPrototype;
use App\Enums\TypeProfil;
use App\Enums\TypeProjet;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProjetArchiveResource;
use App\Http\Resources\RessourceProjetResource;
use App\Models\Departement;
use App\Models\Filiere;
use App\Models\Projet;
use App\Models\ProjetArchive;
use App\Models\RessourceProjet;
use App\Models\Utilisateur;
use App\Services\BaseConnaissances;
use App\Services\JournalAuditService;
use App\Services\ProjetsAnterieurs\ImportArchives;
use App\Services\Tableur;
use App\Support\Fichiers;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Projets antérieurs : base de connaissances commune (projets publiés et archives),
 * gestion des archives (chef de département, administration), import en masse et ressources.
 */
class ProjetArchiveController extends Controller
{
    public function __construct(private readonly GestionArchives $gestion) {}

    /** Consultation : toute l'école, tous départements (pas les entreprises). */
    public function base(Request $request, BaseConnaissances $base): JsonResponse
    {
        abort_if($this->moi($request)->type_profil === TypeProfil::Entreprise, 403);
        $filtres = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'annee' => ['nullable', 'string', 'max:9'],
            'departement_id' => ['nullable', 'uuid'],
            'type_projet' => ['nullable', Rule::enum(TypeProjet::class)],
            'etat_prototype' => ['nullable', Rule::enum(EtatPrototype::class)],
        ]);
        $page = $base->lister($filtres, Listes::parPage($request));

        return response()->json([
            'data' => collect($page->items())->map(function (object $ligne): array {
                $l = (array) $ligne;

                return [
                    'id' => (string) $l['id'],
                    'nature' => (string) $l['nature'],
                    'titre' => (string) $l['titre'],
                    'annee' => (string) $l['annee'],
                    'departement' => ['id' => (string) $l['departement_id'], 'nom' => (string) $l['departement']],
                    'type_projet' => $l['type_projet'] !== null ? (string) $l['type_projet'] : null,
                    'etat_prototype' => $l['etat_prototype'] !== null ? ['code' => (string) $l['etat_prototype'], 'libelle' => EtatPrototype::from((string) $l['etat_prototype'])->libelle()] : null,
                    'mots_cles' => array_values((array) json_decode((string) $l['mots_cles'], true)),
                    'resume' => $l['resume'] !== null ? Str::limit((string) $l['resume'], 220) : null,
                ];
            })->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
            'filtres' => [
                'annees' => $base->annees(),
                'departements' => Departement::orderBy('nom')->get(['id', 'nom'])->map(fn (Departement $d): array => ['id' => $d->id, 'nom' => $d->nom])->values(),
                'mon_departement' => $this->moi($request)->departementId() ?? $this->moi($request)->departementDirigeId(),
            ],
        ]);
    }

    /** Gestion : brouillons, publiés, à compléter, corbeille (département du chef, ou tous pour l'administration). */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('gererUnDepartement', ProjetArchive::class);
        $moi = $this->moi($request);
        $request->validate(['statut' => ['nullable', 'in:brouillon,publie,a_completer,corbeille'], 'departement_id' => ['nullable', 'uuid']]);
        $requete = ProjetArchive::with(ProjetArchiveResource::relations())->withCount('ressources')
            ->when(! $moi->estAdministrateur(), fn (Builder $q) => $q->where('departement_id', $moi->departementDirigeId()))
            ->when($request->filled('departement_id'), fn (Builder $q) => $q->where('departement_id', $request->query('departement_id')));

        match ($request->query('statut')) {
            'brouillon' => $requete->where('publie', false),
            'publie' => $requete->where('publie', true),
            'a_completer' => $requete->where(fn (Builder $q) => $q->where('mots_cles', '[]')->orWhere('etudiants', '[]')->orWhereNull('etat_prototype')
                ->orWhereNull('difficultes')->orWhereNull('pistes_amelioration')->orWhereDoesntHave('ressources')),
            'corbeille' => $requete->onlyTrashed(),
            default => null,
        };
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->where(fn (Builder $q) => $q->where('titre', 'ilike', $motif)->orWhere('reference', 'ilike', $motif)->orWhere('annee', 'ilike', $motif));
        }

        return ProjetArchiveResource::collection($requete->orderByDesc('annee')->orderBy('titre')->paginate(Listes::parPage($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $donnees = $this->valider($request, true);
        Gate::authorize('gererDepartement', [ProjetArchive::class, (string) $donnees['departement_id']]);
        $this->verifierFiliere((string) $donnees['departement_id'], (string) $donnees['filiere_id']);
        $comptes = $this->comptesEncadrants($request, (string) $donnees['departement_id']);
        $archive = $this->gestion->creer($donnees, $comptes, $this->moi($request));

        return (new ProjetArchiveResource($archive->load(ProjetArchiveResource::relations())))->response()->setStatusCode(201);
    }

    public function show(ProjetArchive $archive): ProjetArchiveResource
    {
        Gate::authorize('view', $archive);

        return new ProjetArchiveResource($archive->load(ProjetArchiveResource::relations()));
    }

    public function update(Request $request, ProjetArchive $archive): ProjetArchiveResource
    {
        Gate::authorize('update', $archive);
        $donnees = $this->valider($request, false);
        if (isset($donnees['departement_id']) && $donnees['departement_id'] !== $archive->departement_id) {
            Gate::authorize('gererDepartement', [ProjetArchive::class, (string) $donnees['departement_id']]);
        }
        if (isset($donnees['departement_id']) || isset($donnees['filiere_id'])) {
            $this->verifierFiliere((string) ($donnees['departement_id'] ?? $archive->departement_id), (string) ($donnees['filiere_id'] ?? $archive->filiere_id));
        }
        $comptes = $request->has('encadrants_comptes') ? $this->comptesEncadrants($request, (string) ($donnees['departement_id'] ?? $archive->departement_id)) : null;

        return new ProjetArchiveResource($this->gestion->modifier($archive, $donnees, $comptes, $this->moi($request))->load(ProjetArchiveResource::relations()));
    }

    public function publication(Request $request, ProjetArchive $archive): ProjetArchiveResource
    {
        Gate::authorize('update', $archive);
        $publier = (bool) $request->validate(['publie' => ['required', 'boolean']])['publie'];

        return new ProjetArchiveResource($this->gestion->publier($archive, $publier, $this->moi($request))->load(ProjetArchiveResource::relations()));
    }

    public function destroy(Request $request, ProjetArchive $archive): Response
    {
        Gate::authorize('delete', $archive);
        $this->gestion->supprimer($archive, $this->moi($request));

        return response()->noContent();
    }

    public function restaurer(Request $request, string $supprimee): ProjetArchiveResource
    {
        $trouvee = ProjetArchive::onlyTrashed()->findOrFail($supprimee);
        Gate::authorize('restore', $trouvee);

        return new ProjetArchiveResource($this->gestion->restaurer($trouvee, $this->moi($request))->load(ProjetArchiveResource::relations()));
    }

    /** Ressource (fichier privé ou lien) sur une archive. */
    public function ajouterRessource(Request $request, ProjetArchive $archive): JsonResponse
    {
        Gate::authorize('completer', $archive);
        [$libelle, $fichier, $url] = $this->ressourceDemandee($request);
        $ressource = $this->gestion->ajouterRessource($archive, $libelle, $fichier, $url, $this->moi($request));

        return response()->json(['data' => RessourceProjetResource::donnees($ressource->load('ajoutePar'), $this->moi($request))], 201);
    }

    /** Ressources et compléments d'un projet publié d'EPOTracer. */
    public function ressourcesProjet(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('view', $projet);
        $moi = $this->moi($request);

        return response()->json(['data' => [
            'ressources' => $projet->ressources()->with('ajoutePar')->oldest()->get()->map(fn (RessourceProjet $r): array => RessourceProjetResource::donnees($r, $moi))->values(),
            'difficultes_complement' => $projet->difficultes_complement,
            'pistes_complement' => $projet->pistes_complement,
            'peut_completer' => Gate::forUser($moi)->allows('completerRessources', $projet),
        ]]);
    }

    public function ajouterRessourceProjet(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('completerRessources', $projet);
        [$libelle, $fichier, $url] = $this->ressourceDemandee($request);
        $ressource = $this->gestion->ajouterRessource($projet, $libelle, $fichier, $url, $this->moi($request));

        return response()->json(['data' => RessourceProjetResource::donnees($ressource->load('ajoutePar'), $this->moi($request))], 201);
    }

    public function completerProjet(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('completerRessources', $projet);
        $donnees = $request->validate(['difficultes' => ['nullable', 'string', 'max:5000'], 'pistes' => ['nullable', 'string', 'max:5000']]);
        $this->gestion->completerProjet($projet, $donnees['difficultes'] ?? null, $donnees['pistes'] ?? null, $this->moi($request));

        return response()->json(['message' => 'Compléments enregistrés.']);
    }

    public function supprimerRessource(Request $request, RessourceProjet $ressource): Response
    {
        $moi = $this->moi($request);
        $ressource->loadMissing('archive', 'projet');
        abort_unless((bool) RessourceProjetResource::donnees($ressource, $moi)['supprimable'], 403);
        $this->gestion->supprimerRessource($ressource, $moi);

        return response()->noContent();
    }

    public function telechargerRessource(Request $request, RessourceProjet $ressource): SymfonyResponse
    {
        $ressource->loadMissing('archive', 'projet');
        $moi = $this->moi($request);
        $autorise = $ressource->archive !== null ? Gate::forUser($moi)->allows('view', $ressource->archive) : ($ressource->projet !== null && Gate::forUser($moi)->allows('view', $ressource->projet));
        abort_unless($autorise, 403);
        abort_unless($ressource->type === RessourceProjet::FICHIER && $ressource->chemin !== null && Fichiers::disque()->exists($ressource->chemin), 404);
        $extension = pathinfo($ressource->chemin, PATHINFO_EXTENSION);

        return Fichiers::disque()->download($ressource->chemin, Str::slug($ressource->libelle).($extension ? '.'.$extension : ''), ['Content-Type' => (string) $ressource->format_mime]);
    }

    /** Modèle vierge : Excel, CSV ou JSON. */
    public function modele(Request $request, string $format): SymfonyResponse
    {
        Gate::authorize('gererUnDepartement', ProjetArchive::class);
        abort_unless(in_array($format, ['json', 'csv', 'xlsx'], true), 404);
        $exemple = [
            'reference' => 'PFA-2023-012', 'annee' => '2022-2023', 'departement' => 'Génie Informatique', 'filiere' => 'Génie Logiciel', 'classe' => 'CI1 GL',
            'type' => 'PFA', 'titre' => 'Station météo connectée', 'resume' => 'Mesure de la température et de l\'humidité, envoi des données par LoRa.',
            'mots_cles' => 'météo; IoT; LoRa', 'objectifs' => 'Suivre le climat d\'une parcelle.', 'resultats' => 'Prototype mesurant toutes les 10 minutes.',
            'etat_prototype' => 'partiel', 'difficultes' => 'Portée radio limitée.', 'pistes_amelioration' => 'Ajouter un panneau solaire.',
            'etudiants' => 'Awa Ouédraogo; Issa Kaboré; Mariam Traoré', 'encadrants' => 'Dr Salif Ouattara', 'entreprise' => '',
            'materiel' => 'ESP32; Capteur DHT22; Module LoRa SX1276', 'liens' => 'Code source | https://github.com/exemple/station-meteo',
        ];
        if ($format === 'json') {
            $json = [['_commentaire' => 'Une entrée par projet ; les listes peuvent être des tableaux.', ...$exemple, 'mots_cles' => ['météo', 'IoT', 'LoRa']]];

            return response()->streamDownload(fn () => print (json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 'modele-projets-anterieurs.json', ['Content-Type' => 'application/json']);
        }

        return Tableur::telecharger($format, 'modele-projets-anterieurs', ImportArchives::COLONNES, [array_values($exemple)]);
    }

    /** Étape 1 de l'import : analyse et aperçu (rien n'est enregistré). */
    public function analyserImport(Request $request, ImportArchives $import): JsonResponse
    {
        Gate::authorize('gererUnDepartement', ProjetArchive::class);
        $request->validate(['fichier' => ['required', 'file', 'max:5120', 'extensions:csv,txt,xlsx,json']], [
            'fichier.required' => 'Choisissez un fichier à importer.',
            'fichier.max' => 'Le fichier ne doit pas dépasser 5 Mo.',
            'fichier.extensions' => 'Utilisez un fichier Excel (.xlsx), CSV ou JSON (modèles téléchargeables).',
        ]);
        $fichier = $request->file('fichier');
        abort_unless($fichier instanceof UploadedFile, 422);
        $analyse = $import->analyser($import->lire($fichier), $this->moi($request));
        $jeton = (string) Str::uuid();
        Cache::put('import-archives:'.$jeton, ['auteur' => $this->moi($request)->id, 'lignes' => $analyse['lignes']], now()->addHour());

        return response()->json(['data' => [
            'id' => $jeton,
            'nom_fichier' => mb_substr($fichier->getClientOriginalName(), 0, 255),
            'resume' => $analyse['resume'],
            'lignes' => array_map(fn (array $l): array => array_diff_key($l, ['donnees' => true]), $analyse['lignes']),
        ]], 201);
    }

    /** Étape 2 : création en brouillon des lignes valides (erreurs et doublons ignorés). */
    public function confirmerImport(Request $request, string $jeton, ImportArchives $import, JournalAuditService $journal): JsonResponse
    {
        Gate::authorize('gererUnDepartement', ProjetArchive::class);
        $moi = $this->moi($request);
        $analyse = Cache::pull('import-archives:'.$jeton);
        abort_unless(is_array($analyse) && ($analyse['auteur'] ?? null) === $moi->id, 404, 'Cette analyse a expiré : déposez de nouveau le fichier.');

        $crees = DB::transaction(function () use ($analyse, $moi, $import): int {
            $nombre = 0;
            foreach ((array) $analyse['lignes'] as $ligne) {
                if (($ligne['statut'] ?? '') !== 'VALIDE' || ! is_array($ligne['donnees'] ?? null)) {
                    continue;
                }
                $donnees = $ligne['donnees'];
                $liens = (array) ($donnees['liens'] ?? []);
                unset($donnees['liens']);
                $archive = new ProjetArchive($donnees);
                $archive->forceFill(['cree_par_id' => $moi->id])->save();
                $archive->encadrantsComptes()->sync($import->comptesEncadrants($archive->encadrants, $archive->departement_id));
                foreach ($liens as $lien) {
                    RessourceProjet::create(['archive_id' => $archive->id, 'type' => RessourceProjet::LIEN, 'libelle' => (string) $lien['libelle'], 'url' => (string) $lien['url'], 'ajoute_par_id' => $moi->id]);
                }
                $nombre++;
            }

            return $nombre;
        });
        $journal->enregistrer(ActionAudit::ImportArchives, $moi, sujetLibelle: $crees.' projet(s) antérieur(s) importé(s)', apres: ['crees' => $crees]);

        return response()->json(['message' => $crees.' projet(s) antérieur(s) créé(s) en brouillon : complétez-les puis publiez-les.', 'data' => ['crees' => $crees]]);
    }

    /** @return array<string, mixed> */
    private function valider(Request $request, bool $creation): array
    {
        $requis = $creation ? 'required' : 'sometimes';

        return $request->validate([
            'departement_id' => [$requis, 'uuid', 'exists:departements,id'],
            'filiere_id' => [$requis, 'uuid', 'exists:filieres,id'],
            'classe' => ['nullable', 'string', 'max:100'],
            'annee' => [$requis, 'string', 'regex:/^\d{4}-\d{4}$/'],
            'type_projet' => ['nullable', Rule::enum(TypeProjet::class)],
            'reference' => ['nullable', 'string', 'max:50'],
            'titre' => [$requis, 'string', 'min:3', 'max:255'],
            'resume' => [$requis, 'string', 'min:10', 'max:10000'],
            'objectifs' => ['nullable', 'string', 'max:5000'],
            'resultats' => ['nullable', 'string', 'max:5000'],
            'etat_prototype' => ['nullable', Rule::enum(EtatPrototype::class)],
            'difficultes' => ['nullable', 'string', 'max:5000'],
            'pistes_amelioration' => ['nullable', 'string', 'max:5000'],
            'mots_cles' => ['sometimes', 'array', 'max:20'], 'mots_cles.*' => ['string', 'max:60'],
            'etudiants' => ['sometimes', 'array', 'max:15'], 'etudiants.*' => ['string', 'max:150'],
            'encadrants' => ['sometimes', 'array', 'max:6'], 'encadrants.*' => ['string', 'max:150'],
            'entreprise' => ['nullable', 'string', 'max:255'],
            'materiel' => ['sometimes', 'array', 'max:60'], 'materiel.*.designation' => ['required', 'string', 'max:150'], 'materiel.*.modele_id' => ['nullable', 'uuid', 'exists:modeles_composant,id'],
        ], [
            'annee.regex' => 'Indiquez l\'année universitaire au format 2022-2023.',
            'filiere_id.required' => 'Choisissez la filière du projet.',
            'resume.min' => 'Le résumé doit faire au moins 10 caractères.',
        ]);
    }

    /** Département → Filière : la filière du projet doit appartenir à son département. */
    private function verifierFiliere(string $departementId, string $filiereId): void
    {
        if (! Filiere::whereKey($filiereId)->where('departement_id', $departementId)->exists()) {
            throw ValidationException::withMessages(['filiere_id' => 'Cette filière n\'appartient pas au département choisi.']);
        }
    }

    /** @return list<string> comptes enseignants du département choisis comme encadrants */
    private function comptesEncadrants(Request $request, string $departementId): array
    {
        $ids = $request->validate(['encadrants_comptes' => ['sometimes', 'array', 'max:6'], 'encadrants_comptes.*' => ['uuid']])['encadrants_comptes'] ?? [];

        return array_values(array_map('strval', Utilisateur::whereIn('id', $ids)->where('type_profil', TypeProfil::Enseignant)->pluck('id')->all()));
    }

    /** @return array{0: string, 1: UploadedFile|null, 2: string|null} */
    private function ressourceDemandee(Request $request): array
    {
        $donnees = $request->validate([
            'libelle' => ['required', 'string', 'max:255'],
            'fichier' => ['required_without:url', 'nullable', 'file', 'max:'.GestionArchives::TAILLE_MAX_KO, 'mimetypes:'.implode(',', GestionSuivi::MIMES)],
            'url' => ['required_without:fichier', 'nullable', 'url:http,https', 'max:1000'],
        ], ['fichier.required_without' => 'Ajoutez un fichier ou un lien.', 'url.required_without' => 'Ajoutez un fichier ou un lien.', 'url.url' => 'Le lien doit commencer par http:// ou https://.']);
        $fichier = $request->file('fichier');

        return [(string) $donnees['libelle'], $fichier instanceof UploadedFile ? $fichier : null, isset($donnees['url']) ? (string) $donnees['url'] : null];
    }

    private function moi(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Laboratoire\GestionStock;
use App\Enums\EtatComposant;
use App\Enums\ModeSuivi;
use App\Enums\OrigineComposant;
use App\Enums\ProprieteComposant;
use App\Enums\TypeEmplacement;
use App\Http\Controllers\Controller;
use App\Http\Resources\ComposantResource;
use App\Http\Resources\LotResource;
use App\Http\Resources\ModeleResource;
use App\Models\Affectation;
use App\Models\CategorieComposant;
use App\Models\Composant;
use App\Models\Emplacement;
use App\Models\Etablissement;
use App\Models\Lot;
use App\Models\ModeleComposant;
use App\Models\Projet;
use App\Models\Utilisateur;
use App\Services\CodeBarres;
use App\Services\LecteurTableur;
use App\Services\QrCode;
use App\Services\Tableur;
use App\Support\Listes;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Catalogue (lecture pour tous), stock du laboratoire (responsable du laboratoire ou administration) :
 * emplacements, catégories, modèles, composants, lots, import, étiquettes.
 */
class StockController extends Controller
{
    public function __construct(private readonly GestionStock $stock) {}

    // ----- Lecture -----

    public function categories(): JsonResponse
    {
        return response()->json(['data' => CategorieComposant::orderBy('libelle')->get()->map(fn (CategorieComposant $c): array => [
            'id' => $c->id, 'libelle' => $c->libelle, 'parent_id' => $c->parent_id, 'description' => $c->description, 'actif' => $c->actif,
        ])->values()]);
    }

    /** Catalogue des modèles, avec la quantité disponible (tous laboratoires ou celui demandé). */
    public function catalogue(Request $request): AnonymousResourceCollection
    {
        $request->validate(['categorie_id' => ['nullable', 'uuid'], 'laboratoire_id' => ['nullable', 'uuid'], 'actifs' => ['nullable', 'boolean']]);
        $labo = $request->query('laboratoire_id');
        $dansLabo = fn (Builder $q) => $labo ? $q->whereHas('emplacement', fn (Builder $e) => $e->where('laboratoire_id', $labo)) : $q;
        $requete = ModeleComposant::with('categorie')
            ->withCount(['composants as disponibles_unites' => fn (Builder $q) => $dansLabo($q->where('etat', EtatComposant::Disponible)->where('propriete', ProprieteComposant::Ecole))])
            ->withSum(['lots as disponibles_lots' => fn (Builder $q) => $dansLabo($q)], DB::raw('quantite_totale - quantite_reservee'));
        if (! $request->boolean('tous')) {
            $requete->where('actif', true);
        }
        if ($request->filled('categorie_id')) {
            $requete->where('categorie_id', $request->query('categorie_id'));
        }
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->where(fn (Builder $q) => $q->where('designation', 'ilike', $motif)->orWhere('reference', 'ilike', $motif)->orWhere('fabricant', 'ilike', $motif));
        }

        return ModeleResource::collection(Listes::trier($requete, $request, ['designation', 'created_at'], 'designation')->paginate(Listes::parPage($request)));
    }

    public function emplacements(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $requete = Emplacement::with('laboratoire')->withCount('composants')->orderBy('nom');
        if (! $moi->estAdministrateur()) {
            $requete->whereIn('laboratoire_id', $moi->laboratoiresGeres());
        }

        return response()->json(['data' => $requete->get()->map(fn (Emplacement $e): array => [
            'id' => $e->id, 'nom' => $e->nom, 'type' => ['code' => $e->type->value, 'libelle' => $e->type->libelle()], 'description' => $e->description,
            'laboratoire' => ['id' => $e->laboratoire->id, 'nom' => $e->laboratoire->nom], 'composants' => (int) $e->getAttribute('composants_count'),
        ])->values()]);
    }

    public function composants(Request $request): AnonymousResourceCollection
    {
        $request->validate(['etat' => ['nullable', Rule::enum(EtatComposant::class)], 'emplacement_id' => ['nullable', 'uuid'], 'modele_id' => ['nullable', 'uuid']]);
        $moi = $this->moi($request);
        $requete = Composant::with(ComposantResource::relations());
        if (! $moi->estAdministrateur()) {
            $requete->whereHas('emplacement', fn (Builder $q) => $q->whereIn('laboratoire_id', $moi->laboratoiresGeres()));
        }
        foreach (['etat', 'emplacement_id', 'modele_id'] as $filtre) {
            if ($request->filled($filtre)) {
                $requete->where($filtre, $request->query($filtre));
            }
        }
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->where(fn (Builder $q) => $q->where('identifiant', 'ilike', $motif)->orWhereHas('modele', fn (Builder $m) => $m->where('designation', 'ilike', $motif)->orWhere('reference', 'ilike', $motif)));
        }

        return ComposantResource::collection(Listes::trier($requete, $request, ['identifiant', 'created_at'], '-created_at')->paginate(Listes::parPage($request)));
    }

    /** Fiche d'un composant (lecture d'étiquette) et son historique d'affectations. */
    public function composant(Request $request, Composant $composant): JsonResponse
    {
        $moi = $this->moi($request);
        $composant->load(ComposantResource::relations());
        $affectations = Affectation::with('projet.equipe')->where('composant_id', $composant->id)->latest('remis_le')->get();
        $implique = $affectations->contains(fn (Affectation $a): bool => $a->projet->equipe->aPourMembre($moi) || $a->projet->estEncadrePar($moi));
        abort_unless($moi->estAdministrateur() || $moi->gereLaboratoire($composant->emplacement?->laboratoire_id) || $implique, 403);

        return response()->json(['data' => [
            ...(new ComposantResource($composant))->resolve($request),
            'historique' => $affectations->map(fn (Affectation $a): array => [
                'projet' => $a->projet->titre, 'equipe' => $a->projet->equipe->nom, 'remis_le' => $a->remis_le->toIso8601String(),
                'restitue_le' => $a->restitue_le?->toIso8601String(), 'statut' => $a->statut->libelle(),
            ])->values(),
        ]]);
    }

    /** Lecture d'une étiquette : fiche du composant à partir de son identifiant imprimé. */
    public function parIdentifiant(Request $request, string $identifiant): JsonResponse
    {
        $composant = Composant::where('identifiant', mb_strtoupper(trim($identifiant)))->orWhere('identifiant', trim($identifiant))->first();
        abort_if($composant === null, 404, 'Aucun composant ne porte cet identifiant.');

        return $this->composant($request, $composant);
    }

    /**
     * Matériel utilisé par les projets antérieurs comparables (même type, mots clés communs ou projet repris),
     * avec la quantité disponible dans le laboratoire du projet : une aide à l'exploration du stock (v1).
     */
    public function similaire(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('view', $projet);
        $projet->loadMissing('sujet');
        $motsCles = array_values(array_filter(array_map(fn (mixed $m): string => mb_strtolower(trim((string) $m)), (array) ($projet->sujet->mots_cles ?? []))));
        $precedents = Projet::query()->where('statut', 'CLOTURE')->where('type_projet', $projet->type_projet)->whereKeyNot($projet->id)
            ->where(function (Builder $q) use ($projet, $motsCles): void {
                $q->where('id', $projet->projet_source_id ?? '00000000-0000-0000-0000-000000000000');
                foreach ($motsCles as $mot) {
                    $q->orWhereHas('sujet', fn (Builder $s) => $s->whereRaw('lower(mots_cles::text) like ?', ['%'.addcslashes($mot, '%_\\').'%']));
                }
            })->pluck('id');
        $lignes = DB::table('affectations')->join('composants', 'composants.id', '=', 'affectations.composant_id')
            ->join('modeles_composant as modeles', 'modeles.id', '=', 'composants.modele_id')
            ->whereIn('affectations.projet_id', $precedents)
            ->groupBy('modeles.id', 'modeles.designation', 'modeles.reference')
            ->select('modeles.id', 'modeles.designation', 'modeles.reference')
            ->selectRaw('count(distinct affectations.projet_id) as projets')->selectRaw('count(*) as utilisations')
            ->orderByDesc('projets')->orderBy('modeles.designation')->limit(50)->get();
        $dansLabo = fn (Builder $q) => $q->where('laboratoire_id', $projet->laboratoire_id ?? '');

        return response()->json(['data' => $lignes->map(fn (object $l): array => [
            'modele_id' => $l->id, 'designation' => $l->designation, 'reference' => $l->reference,
            'projets' => (int) $l->projets, 'utilisations' => (int) $l->utilisations,
            'disponible' => Composant::where('modele_id', $l->id)->where('etat', EtatComposant::Disponible)->where('propriete', ProprieteComposant::Ecole)->whereHas('emplacement', $dansLabo)->count()
                + (int) Lot::where('modele_id', $l->id)->whereHas('emplacement', $dansLabo)->sum(DB::raw('quantite_totale - quantite_reservee')),
        ])->values()]);
    }

    public function lots(Request $request): AnonymousResourceCollection
    {
        $moi = $this->moi($request);
        $requete = Lot::with(LotResource::relations());
        if (! $moi->estAdministrateur()) {
            $requete->whereHas('emplacement', fn (Builder $q) => $q->whereIn('laboratoire_id', $moi->laboratoiresGeres()));
        }
        if ($request->filled('q')) {
            $motif = Listes::motif((string) $request->query('q'));
            $requete->whereHas('modele', fn (Builder $m) => $m->where('designation', 'ilike', $motif)->orWhere('reference', 'ilike', $motif));
        }

        return LotResource::collection($requete->orderBy('created_at', 'desc')->paginate(Listes::parPage($request)));
    }

    /** Stock disponible dans le laboratoire du projet, pour les réservations de l'équipe. */
    public function disponible(Request $request, Projet $projet): JsonResponse
    {
        Gate::authorize('view', $projet);
        if ($projet->laboratoire_id === null) {
            return response()->json(['data' => ['composants' => [], 'lots' => []], 'meta' => ['laboratoire' => null]]);
        }
        $motif = $request->filled('q') ? Listes::motif((string) $request->query('q')) : null;
        $filtreModele = fn (Builder $q) => $motif === null ? $q : $q->whereHas('modele', fn (Builder $m) => $m->where('designation', 'ilike', $motif)->orWhere('reference', 'ilike', $motif));
        $composants = $filtreModele(Composant::with(ComposantResource::relations())->where('etat', EtatComposant::Disponible)->where('propriete', ProprieteComposant::Ecole)
            ->whereHas('emplacement', fn (Builder $q) => $q->where('laboratoire_id', $projet->laboratoire_id)))->limit(200)->get();
        $lots = $filtreModele(Lot::with(LotResource::relations())->whereColumn('quantite_totale', '>', 'quantite_reservee')
            ->whereHas('emplacement', fn (Builder $q) => $q->where('laboratoire_id', $projet->laboratoire_id)))->limit(200)->get();

        return response()->json([
            'data' => ['composants' => ComposantResource::collection($composants)->resolve($request), 'lots' => LotResource::collection($lots)->resolve($request)],
            'meta' => ['laboratoire' => $projet->laboratoire?->nom],
        ]);
    }

    // ----- Écritures (laboratoire) -----

    public function creerEmplacement(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'laboratoire_id' => ['required', 'uuid'], 'nom' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(TypeEmplacement::class)], 'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->verifierLaboratoire($request, (string) $donnees['laboratoire_id']);
        $emplacement = $this->stock->creerEmplacement((string) $donnees['laboratoire_id'], (string) $donnees['nom'], TypeEmplacement::from((string) $donnees['type']), $donnees['description'] ?? null, $this->moi($request));

        return response()->json(['message' => 'Emplacement créé.', 'data' => ['id' => $emplacement->id]], 201);
    }

    public function enregistrerCategorie(Request $request, ?CategorieComposant $categorie = null): JsonResponse
    {
        $this->verifierGestion($request);
        $donnees = $request->validate([
            'libelle' => [$categorie ? 'sometimes' : 'required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'], 'parent_id' => ['nullable', 'uuid'],
        ]);
        /** @var array{libelle?: string, description?: string|null, parent_id?: string|null} $donnees */
        $categorie = $this->stock->enregistrerCategorie($categorie, $donnees, $this->moi($request));

        return response()->json(['message' => 'Catégorie enregistrée.', 'data' => ['id' => $categorie->id]], 201);
    }

    public function desactiverCategorie(Request $request, CategorieComposant $categorie): JsonResponse
    {
        $this->verifierGestion($request);
        $this->stock->desactiverCategorie($categorie, $this->moi($request));

        return response()->json(['message' => 'Catégorie désactivée.']);
    }

    public function enregistrerModele(Request $request, ?ModeleComposant $modele = null): JsonResponse
    {
        $this->verifierGestion($request);
        $obligatoire = $modele ? 'sometimes' : 'required';
        $donnees = $request->validate([
            'categorie_id' => [$obligatoire, 'uuid'], 'designation' => [$obligatoire, 'string', 'min:2', 'max:200'],
            'reference' => ['nullable', 'string', 'max:100'], 'fabricant' => ['nullable', 'string', 'max:100'], 'caracteristiques' => ['nullable', 'string', 'max:5000'],
            'prix_indicatif' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'mode_suivi' => [$obligatoire, Rule::enum(ModeSuivi::class)],
        ]);
        $modele = $this->stock->enregistrerModele($modele, $donnees, $this->moi($request));

        return response()->json(['message' => 'Modèle enregistré.', 'data' => (new ModeleResource($modele->load('categorie')))->resolve($request)], 201);
    }

    public function desactiverModele(Request $request, ModeleComposant $modele): JsonResponse
    {
        $this->verifierGestion($request);
        $this->stock->desactiverModele($modele, $this->moi($request));

        return response()->json(['message' => 'Modèle retiré du catalogue.']);
    }

    public function enregistrerComposant(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'modele_id' => ['required', 'uuid'], 'emplacement_id' => ['required', 'uuid'], 'quantite' => ['nullable', 'integer', 'min:1', 'max:200'],
            'identifiant' => ['nullable', 'string', 'max:50', 'unique:composants,identifiant'], 'origine' => ['nullable', Rule::enum(OrigineComposant::class)],
            'date_acquisition' => ['nullable', 'date'],
        ]);
        $this->verifierEmplacement($request, (string) $donnees['emplacement_id']);
        $nombre = (int) ($donnees['quantite'] ?? 1);
        if ($nombre > 1 && ! empty($donnees['identifiant'])) {
            throw ValidationException::withMessages(['identifiant' => 'Laissez l\'identifiant vide pour enregistrer plusieurs exemplaires.']);
        }
        $ids = [];
        for ($i = 0; $i < $nombre; $i++) {
            /** @var array{modele_id: string, emplacement_id: string, identifiant?: string|null, origine?: string|null, date_acquisition?: string|null} $donnees */
            $ids[] = $this->stock->enregistrerComposant($donnees, $this->moi($request))->id;
        }

        return response()->json(['message' => $nombre > 1 ? $nombre.' composants enregistrés.' : 'Composant enregistré.', 'data' => ['ids' => $ids]], 201);
    }

    public function modeleImport(): Response
    {
        return Tableur::telecharger('csv', 'modele-import-composants', ['reference', 'emplacement', 'identifiant', 'origine', 'date_acquisition'], [
            ['ARD-UNO-R3', 'Armoire A', '', 'ACHAT_ECOLE', '2025-10-01'],
            ['RPI-4B-4G', 'Armoire A', 'EPO-RPI-0001', 'DON', ''],
        ]);
    }

    /** Import CSV / XLSX : chaque ligne désigne un modèle (référence ou désignation) et un emplacement par leur nom. */
    public function importer(Request $request, LecteurTableur $lecteur): JsonResponse
    {
        $request->validate(['fichier' => ['required', 'file', 'max:2048', 'extensions:csv,txt,xlsx']]);
        $moi = $this->moi($request);
        $this->verifierGestion($request);
        $lignes = $lecteur->lire($request->file('fichier'), 1000);
        $emplacements = Emplacement::query()->when(! $moi->estAdministrateur(), fn (Builder $q) => $q->whereIn('laboratoire_id', $moi->laboratoiresGeres()))->get()
            ->keyBy(fn (Emplacement $e): string => mb_strtolower($e->nom));
        $erreurs = [];
        $resolues = [];
        foreach ($lignes as $ligne) {
            $cle = mb_strtolower($ligne['reference'] ?? $ligne['modele'] ?? '');
            $modele = ModeleComposant::where('actif', true)->where(fn (Builder $q) => $q->whereRaw('lower(reference) = ?', [$cle])->orWhereRaw('lower(designation) = ?', [$cle]))->first();
            $emplacement = $emplacements->get(mb_strtolower($ligne['emplacement'] ?? ''));
            if ($modele === null || $emplacement === null) {
                $erreurs[] = 'Ligne '.$ligne['_ligne'].' : '.($modele === null ? 'modèle « '.($ligne['reference'] ?? '').' » introuvable' : 'emplacement « '.($ligne['emplacement'] ?? '').' » introuvable');

                continue;
            }
            $resolues[] = ['modele_id' => $modele->id, 'emplacement_id' => $emplacement->id, 'identifiant' => ($ligne['identifiant'] ?? '') ?: null,
                'origine' => ($ligne['origine'] ?? '') ?: null, 'date_acquisition' => $this->date($ligne['date_acquisition'] ?? '')];
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages(['fichier' => array_slice($erreurs, 0, 20)]);
        }
        $nombre = $this->stock->importerComposants($resolues, $moi);

        return response()->json(['message' => $nombre.' composant(s) importé(s).', 'data' => ['importes' => $nombre]], 201);
    }

    public function deplacer(Request $request, Composant $composant): JsonResponse
    {
        $this->verifierComposant($request, $composant);
        $donnees = $request->validate(['emplacement_id' => ['required', 'uuid']]);
        $destination = $this->verifierEmplacement($request, (string) $donnees['emplacement_id']);
        $this->stock->deplacer($composant, $destination, $this->moi($request));

        return response()->json(['message' => 'Composant déplacé.']);
    }

    public function retirer(Request $request, Composant $composant): JsonResponse
    {
        $this->verifierComposant($request, $composant);
        $donnees = $request->validate(['motif' => ['required', 'string', 'min:3', 'max:1000']]);
        $this->stock->retirer($composant, (string) $donnees['motif'], $this->moi($request));

        return response()->json(['message' => 'Composant retiré du stock.']);
    }

    public function horsService(Request $request, Composant $composant): JsonResponse
    {
        $this->verifierComposant($request, $composant);
        $donnees = $request->validate(['motif' => ['required', 'string', 'min:3', 'max:1000']]);
        $this->stock->mettreHorsService($composant, (string) $donnees['motif'], $this->moi($request));

        return response()->json(['message' => 'Composant mis hors service.']);
    }

    /** Planche d'étiquettes PDF (code-barres Code 128 de l'identifiant). */
    public function etiquettes(Request $request): Response
    {
        $donnees = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:60'], 'ids.*' => ['uuid']]);
        $composants = Composant::with('modele', 'emplacement.laboratoire')->whereIn('id', $donnees['ids'])->get();
        abort_if($composants->isEmpty(), 404);
        foreach ($composants as $composant) {
            $this->verifierComposant($request, $composant);
        }
        $etablissement = Etablissement::query()->first();
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('stock.etiquettes', [
            'etablissement' => $etablissement->nom ?? 'EPOTracer',
            'etiquettes' => $composants->map(fn (Composant $c): array => [
                'designation' => $c->modele->designation, 'identifiant' => $c->identifiant, 'barres' => CodeBarres::html($c->identifiant, 0.9, 26),
                'qr' => QrCode::png(QrCode::adresseComposant($c->identifiant)),
                'lieu' => $c->emplacement ? $c->emplacement->laboratoire->nom.' · '.$c->emplacement->nom : '',
            ])->all(),
        ])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        foreach ($composants as $composant) {
            $this->stock->compterImpression($composant, $this->moi($request));
        }

        return response((string) $pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="etiquettes.pdf"']);
    }

    public function entreeLot(Request $request): JsonResponse
    {
        $donnees = $request->validate(['modele_id' => ['required', 'uuid'], 'emplacement_id' => ['required', 'uuid'], 'quantite' => ['required', 'integer', 'min:1', 'max:1000000'], 'motif' => ['nullable', 'string', 'max:1000']]);
        $this->verifierEmplacement($request, (string) $donnees['emplacement_id']);
        $lot = $this->stock->entreeLot((string) $donnees['modele_id'], (string) $donnees['emplacement_id'], (int) $donnees['quantite'], $donnees['motif'] ?? null, $this->moi($request));

        return response()->json(['message' => 'Entrée en stock enregistrée.', 'data' => (new LotResource($lot->load(LotResource::relations())))->resolve($request)], 201);
    }

    public function ajusterLot(Request $request, Lot $lot): JsonResponse
    {
        $this->verifierLaboratoire($request, $lot->emplacement->laboratoire_id);
        $donnees = $request->validate(['delta' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'], 'motif' => ['required', 'string', 'min:3', 'max:1000']]);
        $lot = $this->stock->ajusterLot($lot, (int) $donnees['delta'], (string) $donnees['motif'], $this->moi($request));

        return response()->json(['message' => 'Lot ajusté.', 'data' => (new LotResource($lot->load(LotResource::relations())))->resolve($request)]);
    }

    // ----- Contrôles d'accès -----

    private function verifierGestion(Request $request): void
    {
        abort_unless(Gate::allows('gerer-stock'), 403);
    }

    private function verifierLaboratoire(Request $request, string $laboratoireId): void
    {
        $moi = $this->moi($request);
        abort_unless($moi->estAdministrateur() || $moi->gereLaboratoire($laboratoireId), 403);
    }

    private function verifierEmplacement(Request $request, string $emplacementId): Emplacement
    {
        $emplacement = Emplacement::query()->find($emplacementId);
        if ($emplacement === null) {
            throw ValidationException::withMessages(['emplacement_id' => 'Emplacement introuvable.']);
        }
        $this->verifierLaboratoire($request, $emplacement->laboratoire_id);

        return $emplacement;
    }

    private function verifierComposant(Request $request, Composant $composant): void
    {
        $laboratoire = $composant->emplacement?->laboratoire_id;
        abort_if($laboratoire === null && ! $this->moi($request)->estAdministrateur(), 403);
        if ($laboratoire !== null) {
            $this->verifierLaboratoire($request, $laboratoire);
        }
    }

    private function date(string $valeur): ?string
    {
        if ($valeur === '') {
            return null;
        }
        $date = \DateTime::createFromFormat('d/m/Y', $valeur) ?: \DateTime::createFromFormat('Y-m-d', $valeur);

        return $date ? $date->format('Y-m-d') : null;
    }

    private function moi(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}

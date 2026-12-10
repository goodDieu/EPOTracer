<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EtatComposant;
use App\Enums\StatutAffectation;
use App\Enums\StatutDefaut;
use App\Enums\StatutListe;
use App\Enums\StatutMembre;
use App\Enums\StatutParrainage;
use App\Enums\StatutProjet;
use App\Enums\StatutRencontre;
use App\Enums\StatutSoutenance;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\JournalAuditResource;
use App\Models\AccesDocument;
use App\Models\Affectation;
use App\Models\AnneeAcademique;
use App\Models\BudgetEquipe;
use App\Models\Composant;
use App\Models\Defaut;
use App\Models\DemandeParrainage;
use App\Models\Echeance;
use App\Models\Equipe;
use App\Models\JournalAudit;
use App\Models\ListeAchat;
use App\Models\MembreEquipe;
use App\Models\Projet;
use App\Models\Rencontre;
use App\Models\Soutenance;
use App\Models\Sujet;
use App\Models\Transmission;
use App\Models\Utilisateur;
use App\Services\Depenses;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tableau de bord personnel, construit à partir des données de l'utilisateur.
 * Un indicateur sans donnée vaut null (affiché « - » par l'interface).
 */
class TableauDeBordController extends Controller
{
    public function __construct(private readonly Depenses $depenses) {}

    /**
     * Dépense réelle et taux de réemploi : le projet de l'étudiant, les projets encadrés de l'enseignant,
     * tout le département pour son chef, tout l'établissement pour le CSAF et le laboratoire.
     *
     * @return array{taux_reemploi: float|null, depense_reelle: int|null, economies_reemploi: int|null, plus_empruntes: list<array{designation: string, reference: string|null, emprunts: int}>, cartes_metier: array<string, int|null>}
     */
    private function indicateursMateriel(Utilisateur $moi, ?Equipe $equipe): array
    {
        $annee = AnneeAcademique::ouverte()?->id;
        $cartes = [];
        switch (true) {
            case $moi->type_profil === TypeProfil::Etudiant:
                $projetIds = $equipe?->projet ? [$equipe->projet->id] : [];
                $depense = $projetIds === [] ? null : $this->depenses->reelleProjets($projetIds);
                break;
            case $moi->departementDirigeId() !== null:
                $departement = (string) $moi->departementDirigeId();
                /** @var list<string> $projetIds */
                $projetIds = Projet::where('departement_id', $departement)->pluck('id')->all();
                $depense = $this->depenses->reelleDepartement($departement, $annee);
                break;
            case $moi->type_profil === TypeProfil::Enseignant:
                /** @var list<string> $projetIds */
                $projetIds = Projet::whereHas('sujet.encadrements', fn (Builder $q) => $q->where('enseignant_id', $moi->id))->pluck('id')->all();
                $depense = null;
                break;
            case $moi->type_profil === TypeProfil::Csaf:
                $projetIds = null;
                $depense = $this->depenses->reelleTotale($annee);
                $cartes = [
                    'listes_a_traiter' => ListeAchat::where('statut', StatutListe::Soumise)->count(),
                    'listes_a_transmettre' => ListeAchat::whereIn('statut', [StatutListe::Validee, StatutListe::Ajustee])->whereDoesntHave('transmission')->count(),
                    'budget_alloue' => (int) BudgetEquipe::whereHas('equipe.annee', fn (Builder $q) => $q->where('id', $annee))->sum('montant'),
                ];
                break;
            case $moi->type_profil === TypeProfil::ResponsableLaboratoire:
                $labos = $moi->laboratoiresGeres();
                /** @var list<string> $projetIds */
                $projetIds = Projet::whereIn('laboratoire_id', $labos)->pluck('id')->all();
                $depense = null;
                $dansLabo = fn (Builder $q) => $q->whereIn('laboratoire_id', $labos);
                $cartes = [
                    'composants_disponibles' => Composant::where('etat', EtatComposant::Disponible)->whereHas('emplacement', $dansLabo)->count(),
                    'materiel_remis' => Affectation::where('statut', StatutAffectation::EnCours)->whereHas('projet', $dansLabo)->count(),
                    'approvisionnements_en_cours' => Transmission::whereIn('laboratoire_id', $labos)->whereDoesntHave('rapport')->count(),
                    'defauts_ouverts' => Defaut::where('statut', StatutDefaut::Ouvert)->whereHas('composant.emplacement', $dansLabo)->count(),
                    'composants_suivis' => Composant::where('etat', '!=', EtatComposant::Sorti)->whereHas('emplacement', $dansLabo)->count(),
                ];
                break;
            case $moi->type_profil === TypeProfil::Entreprise:
                $entreprise = $moi->representant->entreprise_id ?? '';

                return ['taux_reemploi' => null, 'depense_reelle' => null, 'economies_reemploi' => null, 'plus_empruntes' => [], 'cartes_metier' => [
                    'sujets_proposes' => Sujet::where('entreprise_id', $entreprise)->count(),
                    'projets_parraines' => Projet::where('entreprise_parrain_id', $entreprise)->count(),
                    'demandes_en_attente' => DemandeParrainage::where('entreprise_id', $entreprise)->where('statut', StatutParrainage::EnAttente)->count(),
                    'livrables_partages' => AccesDocument::where('entreprise_id', $entreprise)->count(),
                    'evaluations_a_faire' => Projet::where('entreprise_parrain_id', $entreprise)->whereIn('statut', [StatutProjet::Soutenu, StatutProjet::Cloture])
                        ->whereDoesntHave('evaluations', fn (Builder $q) => $q->where('entreprise_id', $entreprise)->where('statut', 'PUBLIEE'))->count(),
                ]];
            default:
                return ['taux_reemploi' => null, 'depense_reelle' => null, 'economies_reemploi' => null, 'plus_empruntes' => [], 'cartes_metier' => []];
        }

        // Économies du réemploi et matériel le plus emprunté : utiles au CSAF (achats évités) et au laboratoire.
        $gestionMateriel = in_array($moi->type_profil, [TypeProfil::Csaf, TypeProfil::ResponsableLaboratoire], true);

        return [
            'taux_reemploi' => $projetIds === [] ? null : $this->depenses->tauxReemploi($projetIds),
            'depense_reelle' => $depense,
            'economies_reemploi' => $projetIds === [] ? null : $this->depenses->economiesReemploi($projetIds),
            'plus_empruntes' => $gestionMateriel ? $this->depenses->plusEmpruntes(5) : [],
            'cartes_metier' => $cartes,
        ];
    }

    public function __invoke(Request $request): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $request->user();

        $equipe = null;
        $invitations = 0;
        $equipeIds = [];
        if ($moi->type_profil === TypeProfil::Etudiant) {
            $equipe = Equipe::actives()->whereHas('membres', fn (Builder $q) => $q->where('etudiant_id', $moi->id))
                ->with(['membres.etudiant', 'chef.etudiant', 'projet'])->latest()->first();
            $invitations = MembreEquipe::where('etudiant_id', $moi->id)->where('statut', StatutMembre::EnAttente)->count();
            $equipeIds = MembreEquipe::where('etudiant_id', $moi->id)->pluck('equipe_id')->all();
        }

        $activite = JournalAudit::query()
            ->where(fn (Builder $q) => $q->where('utilisateur_id', $moi->id)
                ->orWhere(fn (Builder $s) => $s->where('sujet_type', 'Equipe')->whereIn('sujet_id', $equipeIds)))
            ->whereNotIn('action', ['CONNEXION', 'DECONNEXION'])
            ->latest('id')->limit(8)->get();

        return response()->json(['data' => [
            'etat_projets' => [
                'statut' => $equipe ? 'EQUIPE_FORMEE' : ($invitations > 0 ? 'INVITATION' : 'SANS_EQUIPE'),
                'equipe' => $equipe ? [
                    'id' => $equipe->id,
                    'nom' => $equipe->nom,
                    'membres' => $equipe->membres->count(),
                    'chef' => $equipe->chef?->etudiant->nom_complet,
                    'type_projet' => $equipe->type_projet->libelle(),
                ] : null,
                'invitations_en_attente' => $invitations,
                'projet' => $equipe?->projet ? [
                    'id' => $equipe->projet->id,
                    'titre' => $equipe->projet->titre,
                    'statut' => $equipe->projet->statut->libelle(),
                    'avancement' => $equipe->projet->statut->avancement(),
                ] : null,
            ],
            ...$this->indicateursMateriel($moi, $equipe),
            'rencontres' => $this->rencontres($moi),
            'activite_recente' => $activite->map(fn (JournalAudit $e): array => [
                'id' => $e->id,
                'phrase' => JournalAuditResource::phrase($e),
                'date' => $e->created_at->toIso8601String(),
            ])->values(),
            'prochaines_echeances' => $this->prochainesEcheances($moi),
        ]]);
    }

    /** @return Builder<Rencontre> */
    private function mesRencontres(Utilisateur $moi): Builder
    {
        return match ($moi->type_profil) {
            TypeProfil::Etudiant => Rencontre::whereHas('participants', fn (Builder $q) => $q->where('etudiant_id', $moi->id)),
            TypeProfil::Enseignant => Rencontre::where('enseignant_id', $moi->id),
            default => Rencontre::whereRaw('false'),
        };
    }

    /**
     * @return array{a_venir: int, passees: int, prochaine: string|null}
     */
    private function rencontres(Utilisateur $moi): array
    {
        $ouvertes = [StatutRencontre::Planifiee, StatutRencontre::Reportee];
        $prochaine = $this->mesRencontres($moi)->whereIn('statut', $ouvertes)->where('date_prevue', '>=', now())->orderBy('date_prevue')->first();

        return [
            'a_venir' => $this->mesRencontres($moi)->whereIn('statut', $ouvertes)->where('date_prevue', '>=', now())->count(),
            'passees' => $this->mesRencontres($moi)->where('statut', StatutRencontre::Terminee)->count(),
            'prochaine' => $prochaine?->date_prevue->toIso8601String(),
        ];
    }

    /**
     * Échéances du département, rencontres et soutenances à venir, triées par date.
     *
     * @return list<array{libelle: string, date: string, type: string, lien: string|null}>
     */
    private function prochainesEcheances(Utilisateur $moi): array
    {
        $elements = [];
        $departement = $moi->departementId() ?? $moi->departementDirigeId();
        $annee = AnneeAcademique::ouverte();
        if ($departement !== null && $annee !== null) {
            foreach (Echeance::where('departement_id', $departement)->where('annee_id', $annee->id)->where('date_limite', '>=', today())->orderBy('date_limite')->limit(6)->get() as $e) {
                $elements[] = ['libelle' => $e->nature->libelle().' ('.$e->type_projet->value.')', 'date' => $e->date_limite->toDateString(), 'type' => 'echeance', 'lien' => null];
            }
        }
        foreach ($this->mesRencontres($moi)->with('projet.equipe')->whereIn('statut', [StatutRencontre::Planifiee, StatutRencontre::Reportee])->where('date_prevue', '>=', now())->orderBy('date_prevue')->limit(5)->get() as $r) {
            $elements[] = ['libelle' => 'Rencontre : '.$r->objet.($moi->type_profil === TypeProfil::Enseignant ? ' ('.$r->projet->equipe->nom.')' : ''), 'date' => $r->date_prevue->toIso8601String(), 'type' => 'rencontre', 'lien' => '/reunions'];
        }
        $soutenances = Soutenance::with('projet')->where('statut', StatutSoutenance::Planifiee)->where('date_soutenance', '>=', now());
        $soutenances = match ($moi->type_profil) {
            TypeProfil::Etudiant => $soutenances->whereHas('projet.equipe.membres', fn (Builder $q) => $q->where('etudiant_id', $moi->id)),
            TypeProfil::Enseignant => $soutenances->where(fn (Builder $q) => $q->whereHas('jury', fn (Builder $j) => $j->where('enseignant_id', $moi->id))
                ->when($moi->departementDirigeId(), fn (Builder $d, string $dep) => $d->orWhereHas('projet', fn (Builder $p) => $p->where('departement_id', $dep)))),
            default => $soutenances->whereRaw('false'),
        };
        foreach ($soutenances->orderBy('date_soutenance')->limit(5)->get() as $s) {
            $elements[] = ['libelle' => 'Soutenance : '.$s->projet->titre, 'date' => $s->date_soutenance->toIso8601String(), 'type' => 'soutenance', 'lien' => '/soutenances'];
        }
        usort($elements, fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

        return array_slice($elements, 0, 8);
    }
}

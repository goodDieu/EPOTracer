<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StatutMembre;
use App\Enums\StatutRencontre;
use App\Enums\StatutSoutenance;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\JournalAuditResource;
use App\Models\AnneeAcademique;
use App\Models\Echeance;
use App\Models\Equipe;
use App\Models\JournalAudit;
use App\Models\MembreEquipe;
use App\Models\Rencontre;
use App\Models\Soutenance;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tableau de bord personnel, construit à partir des données de l'utilisateur.
 * Les indicateurs des phases suivantes (dépenses, rencontres, échéances) valent null tant qu'ils n'existent pas.
 */
class TableauDeBordController extends Controller
{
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
            'taux_reemploi' => null,
            'depense_reelle' => null,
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

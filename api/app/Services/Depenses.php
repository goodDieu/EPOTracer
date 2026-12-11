<?php

namespace App\Services;

use App\Enums\EtatComposant;
use App\Enums\StatutAffectation;
use App\Enums\StatutListe;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs financiers et de réemploi : montants engagés (listes validées), dépense réelle (réceptions au prix réel
 * et achats personnels déclarés) et taux de réemploi (composants remis qui avaient déjà servi à un autre projet).
 */
class Depenses
{
    private const VALIDEES = [StatutListe::Validee->value, StatutListe::Ajustee->value];

    public function engageEquipe(string $equipeId): int
    {
        return (int) DB::table('listes_achat')->join('projets', 'projets.id', '=', 'listes_achat.projet_id')
            ->where('projets.equipe_id', $equipeId)->whereIn('listes_achat.statut', self::VALIDEES)->sum('listes_achat.total_valide');
    }

    public function reelleEquipe(string $equipeId): int
    {
        return $this->reelle(fn (Builder $q) => $q->where('projets.equipe_id', $equipeId));
    }

    /** Dépense réelle sur le budget de l'école (sans les achats personnels des étudiants). */
    public function ecoleEquipe(string $equipeId): int
    {
        return $this->reelle(fn (Builder $q) => $q->where('projets.equipe_id', $equipeId), false);
    }

    /** @param  list<string>  $projetIds */
    public function reelleProjets(array $projetIds): int
    {
        return $projetIds === [] ? 0 : $this->reelle(fn (Builder $q) => $q->whereIn('projets.id', $projetIds));
    }

    public function reelleDepartement(string $departementId, ?string $anneeId = null): int
    {
        return $this->reelle(fn (Builder $q) => $q->where('projets.departement_id', $departementId)->when($anneeId !== null, fn (Builder $a) => $a->where('projets.annee_id', $anneeId)));
    }

    public function reelleTotale(?string $anneeId = null): int
    {
        return $this->reelle(fn (Builder $q) => $q->when($anneeId !== null, fn (Builder $a) => $a->where('projets.annee_id', $anneeId)));
    }

    /** @param  callable(Builder): mixed  $filtre */
    private function reelle(callable $filtre, bool $avecPersonnels = true): int
    {
        $receptions = DB::table('lignes_approvisionnement')
            ->join('transmissions', 'transmissions.id', '=', 'lignes_approvisionnement.transmission_id')
            ->join('listes_achat', 'listes_achat.id', '=', 'transmissions.liste_id')
            ->join('projets', 'projets.id', '=', 'listes_achat.projet_id')
            ->where('lignes_approvisionnement.statut', 'RECUE');
        $filtre($receptions);
        $personnels = DB::table('achats_personnels')
            ->join('lignes_remise', 'lignes_remise.id', '=', 'achats_personnels.ligne_remise_id')
            ->join('bons_remise', 'bons_remise.id', '=', 'lignes_remise.bon_id')
            ->join('projets', 'projets.id', '=', 'bons_remise.projet_id');
        $filtre($personnels);
        $ecole = (int) $receptions->sum(DB::raw('lignes_approvisionnement.quantite_recue * lignes_approvisionnement.prix_reel_unitaire'));

        return $avecPersonnels ? $ecole + (int) $personnels->sum(DB::raw('achats_personnels.prix_declare')) : $ecole;
    }

    /**
     * Part (en %) des composants remis aux projets ciblés qui avaient déjà été remis à un projet antérieur.
     *
     * @param  list<string>|null  $projetIds  null = tous les projets
     */
    public function tauxReemploi(?array $projetIds): ?float
    {
        $remis = DB::table('affectations')->when($projetIds !== null, fn (Builder $q) => $q->whereIn('projet_id', $projetIds ?? []));
        $total = (clone $remis)->count();
        if ($total === 0) {
            return null;
        }
        $reemployes = (clone $remis)->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('affectations as anterieure')
            ->whereColumn('anterieure.composant_id', 'affectations.composant_id')
            ->whereColumn('anterieure.remis_le', '<', 'affectations.remis_le')
            ->where('anterieure.statut', StatutAffectation::Cloturee->value))->count();

        return round($reemployes * 100 / $total, 1);
    }

    /**
     * Économies réalisées grâce au réemploi, en FCFA.
     * Formule : pour chaque remise d'un composant à un projet alors que ce composant avait déjà servi
     * à un projet antérieur (affectation clôturée plus ancienne), on compte le prix indicatif de son modèle :
     * c'est un achat que l'école n'a pas eu à refaire. Les modèles sans prix indicatif comptent pour 0.
     *
     * @param  list<string>|null  $projetIds  null = tous les projets
     */
    public function economiesReemploi(?array $projetIds): int
    {
        return (int) DB::table('affectations')
            ->join('composants', 'composants.id', '=', 'affectations.composant_id')
            ->join('modeles_composant', 'modeles_composant.id', '=', 'composants.modele_id')
            ->when($projetIds !== null, fn (Builder $q) => $q->whereIn('affectations.projet_id', $projetIds ?? []))
            ->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('affectations as anterieure')
                ->whereColumn('anterieure.composant_id', 'affectations.composant_id')
                ->whereColumn('anterieure.remis_le', '<', 'affectations.remis_le')
                ->where('anterieure.statut', StatutAffectation::Cloturee->value))
            ->sum(DB::raw('COALESCE(modeles_composant.prix_indicatif, 0)'));
    }

    /**
     * Modèles de composants les plus empruntés (nombre de remises à des projets).
     *
     * @return list<array{designation: string, reference: string|null, emprunts: int}>
     */
    public function plusEmpruntes(int $limite = 5): array
    {
        return array_values(DB::table('affectations')
            ->join('composants', 'composants.id', '=', 'affectations.composant_id')
            ->join('modeles_composant', 'modeles_composant.id', '=', 'composants.modele_id')
            ->groupBy('modeles_composant.id', 'modeles_composant.designation', 'modeles_composant.reference')
            ->orderByDesc('emprunts')->orderBy('modeles_composant.designation')
            ->limit($limite)
            ->get(['modeles_composant.designation', 'modeles_composant.reference', DB::raw('COUNT(*) as emprunts')])
            ->map(fn (object $l): array => ['designation' => (string) $l->designation, 'reference' => $l->reference !== null ? (string) $l->reference : null, 'emprunts' => (int) $l->emprunts])
            ->all());
    }

    /**
     * Composants suivis individuellement (étiquette) : tous sauf ceux sortis du stock.
     *
     * @return array{suivis: int, disponibles: int}
     */
    public function composantsSuivis(): array
    {
        $parEtat = DB::table('composants')->selectRaw('etat, COUNT(*) as total')->groupBy('etat')->pluck('total', 'etat');

        return [
            'suivis' => (int) $parEtat->except([EtatComposant::Sorti->value])->sum(),
            'disponibles' => (int) ($parEtat[EtatComposant::Disponible->value] ?? 0),
        ];
    }

    /** Projets publiés dans la base de connaissances (EPOTracer et archives), documentés pour les promotions suivantes. */
    public function projetsDocumentes(): int
    {
        return DB::table('projets')->where('statut', 'CLOTURE')->where('publie_base_connaissances', true)->count()
            + DB::table('projets_archives')->where('publie', true)->whereNull('deleted_at')->count();
    }
}

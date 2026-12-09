<?php

namespace App\Services;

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
}

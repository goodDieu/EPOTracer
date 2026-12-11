<?php

namespace App\Services;

use App\Enums\StatutProjet;
use App\Support\Listes;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Base de connaissances : projets publiés d'EPOTracer et projets antérieurs archivés (publiés),
 * consultables par toute l'école, tous départements confondus, avec recherche et filtres.
 */
class BaseConnaissances
{
    /**
     * @param  array{q?: string|null, annee?: string|null, departement_id?: string|null, type_projet?: string|null, etat_prototype?: string|null}  $filtres
     * @return LengthAwarePaginator<int, object>
     */
    public function lister(array $filtres, int $parPage): LengthAwarePaginator
    {
        $projets = DB::table('projets')
            ->join('sujets', 'sujets.id', '=', 'projets.sujet_id')
            ->join('departements', 'departements.id', '=', 'projets.departement_id')
            ->join('annees_academiques', 'annees_academiques.id', '=', 'projets.annee_id')
            ->leftJoin('fiches_passation', 'fiches_passation.projet_id', '=', 'projets.id')
            ->where('projets.statut', StatutProjet::Cloture->value)
            ->where('projets.publie_base_connaissances', true)
            ->selectRaw("projets.id, 'PROJET' as nature, projets.titre, annees_academiques.libelle as annee, projets.departement_id, departements.nom as departement,
                projets.type_projet, coalesce(fiches_passation.etat_confirme, fiches_passation.etat_prototype) as etat_prototype,
                sujets.mots_cles::text as mots_cles, sujets.description as resume, projets.publie_le, sujets.titre as titre_recherche");

        $archives = DB::table('projets_archives')
            ->join('departements', 'departements.id', '=', 'projets_archives.departement_id')
            ->where('projets_archives.publie', true)
            ->whereNull('projets_archives.deleted_at')
            ->selectRaw("projets_archives.id, 'ARCHIVE' as nature, projets_archives.titre, projets_archives.annee, projets_archives.departement_id, departements.nom as departement,
                projets_archives.type_projet, projets_archives.etat_prototype, projets_archives.mots_cles::text as mots_cles, projets_archives.resume,
                projets_archives.publie_le, projets_archives.titre as titre_recherche");

        $requete = DB::query()->fromSub($projets->unionAll($archives), 'base');
        if (! empty($filtres['q'])) {
            $motif = Listes::motif($filtres['q']);
            $requete->where(fn (Builder $q) => $q
                ->whereRaw('public.epo_normaliser(base.titre) ilike public.epo_normaliser(?)', [$motif])
                ->orWhereRaw('public.epo_normaliser(base.mots_cles) ilike public.epo_normaliser(?)', [$motif])
                ->orWhereRaw('public.epo_normaliser(coalesce(base.resume, \'\')) ilike public.epo_normaliser(?)', [$motif]));
        }
        foreach (['annee', 'departement_id', 'type_projet', 'etat_prototype'] as $filtre) {
            if (! empty($filtres[$filtre])) {
                $requete->where('base.'.$filtre, $filtres[$filtre]);
            }
        }

        return $requete->orderByDesc('base.annee')->orderBy('base.titre')->paginate($parPage);
    }

    /** @return list<string> années présentes, de la plus récente à la plus ancienne (filtre). */
    public function annees(): array
    {
        $projets = DB::table('projets')->join('annees_academiques', 'annees_academiques.id', '=', 'projets.annee_id')
            ->where('projets.statut', StatutProjet::Cloture->value)->where('projets.publie_base_connaissances', true)->select('annees_academiques.libelle as annee');
        $archives = DB::table('projets_archives')->where('publie', true)->whereNull('deleted_at')->select('annee');

        return array_values(DB::query()->fromSub($projets->union($archives), 'a')->orderByDesc('annee')->pluck('annee')->map(fn (mixed $a): string => (string) $a)->all());
    }
}

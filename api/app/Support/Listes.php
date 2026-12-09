<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pagination et tri uniformes pour toutes les listes.
 * Paramètres : `page`, `par_page` (1 à 100, 20 par défaut), `tri` (ex. « nom » ou « -created_at »).
 */
final class Listes
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $requete
     * @param  list<string>  $colonnesTriables
     * @return Builder<TModel>
     */
    public static function trier(Builder $requete, Request $request, array $colonnesTriables, string $defaut): Builder
    {
        $tri = (string) $request->query('tri', $defaut);
        $descendant = str_starts_with($tri, '-');
        $colonne = ltrim($tri, '-');

        if (! in_array($colonne, $colonnesTriables, true)) {
            $descendant = str_starts_with($defaut, '-');
            $colonne = ltrim($defaut, '-');
        }

        return $requete->orderBy($colonne, $descendant ? 'desc' : 'asc');
    }

    public static function parPage(Request $request): int
    {
        return max(1, min(100, (int) $request->query('par_page', '20')));
    }

    /** Échappe les jokers LIKE d'une recherche libre. */
    public static function motif(string $recherche): string
    {
        return '%'.addcslashes(trim($recherche), '%_\\').'%';
    }
}

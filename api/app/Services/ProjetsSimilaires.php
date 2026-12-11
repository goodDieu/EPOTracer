<?php

namespace App\Services;

use App\Enums\StatutProjet;
use App\Enums\StatutSujet;
use App\Enums\TypeProfil;
use App\Models\Utilisateur;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sujets et projets publiés proches d'un texte (titre, description, mots clés), pour éviter
 * de refaire un projet déjà traité. Recherche plein texte française sans accents et
 * similarité de titres par trigrammes (PostgreSQL : unaccent, pg_trgm), avec la raison du rapprochement.
 * Portée : sujets du département de l'utilisateur (tous pour l'administration et les entreprises) ;
 * projets réalisés et archives publiés de toute l'école (pas pour les entreprises).
 */
class ProjetsSimilaires
{
    private const LIMITE = 5;

    /** Seuil de similarité des titres (0 à 1) à partir duquel on parle de « titre proche ». */
    private const TITRE_PROCHE = 0.3;

    /**
     * @param  list<string>  $motsCles
     * @return array{sujets: list<array<string, mixed>>, projets: list<array<string, mixed>>}
     */
    public function rechercher(Utilisateur $moi, string $titre, ?string $description = null, array $motsCles = [], ?string $exclureSujet = null): array
    {
        $titre = trim($titre);
        $texte = trim($titre.' '.implode(' ', $motsCles).' '.Str::limit((string) $description, 1000, ''));
        if (mb_strlen($titre) < 4 && count($motsCles) === 0) {
            return ['sujets' => [], 'projets' => []];
        }

        return [
            'sujets' => $this->sujets($moi, $titre, $texte, $motsCles, $exclureSujet),
            'projets' => $this->projets($moi, $titre, $texte, $motsCles, $exclureSujet),
        ];
    }

    /**
     * @param  list<string>  $motsCles
     * @return list<array<string, mixed>>
     */
    private function sujets(Utilisateur $moi, string $titre, string $texte, array $motsCles, ?string $exclure): array
    {
        $requete = DB::table('sujets')
            ->leftJoin('departements', 'departements.id', '=', 'sujets.departement_id')
            ->where('sujets.statut', '!=', StatutSujet::Brouillon->value)
            ->when($exclure !== null, fn (Builder $q) => $q->where('sujets.id', '!=', $exclure));

        // Étudiants et entreprises : seulement les sujets ouverts aux équipes (comme le catalogue).
        if (in_array($moi->type_profil, [TypeProfil::Entreprise, TypeProfil::Etudiant], true)) {
            $requete->whereIn('sujets.statut', [StatutSujet::Disponible->value, StatutSujet::Attribue->value]);
        }
        // Département de l'utilisateur ; tous pour l'administration et les entreprises.
        if ($moi->type_profil !== TypeProfil::Entreprise && ! $moi->estAdministrateur()) {
            $departement = $moi->departementId() ?? $moi->departementDirigeId();
            if ($departement === null) {
                return [];
            }
            $requete->where('sujets.departement_id', $departement);
        }

        $requete->select(['sujets.id', 'sujets.titre', 'sujets.statut', 'sujets.mots_cles', 'departements.nom as departement']);
        $lignes = $this->filtrer($requete, 'sujets', $titre, $texte)->get();

        return array_values($lignes->map(function (object $l) use ($motsCles): array {
            $statut = StatutSujet::from((string) $l->statut);

            return [
                'id' => (string) $l->id,
                'titre' => (string) $l->titre,
                'statut' => ['code' => $statut->value, 'libelle' => $statut->libelle()],
                'departement' => $l->departement !== null ? (string) $l->departement : null,
                'raisons' => $this->raisons($l, $motsCles),
            ];
        })->all());
    }

    /**
     * Projets déjà réalisés : projets publiés d'EPOTracer et projets antérieurs archivés publiés,
     * de tous les départements (base de connaissances commune à l'école).
     *
     * @param  list<string>  $motsCles
     * @return list<array<string, mixed>>
     */
    private function projets(Utilisateur $moi, string $titre, string $texte, array $motsCles, ?string $exclureSujet): array
    {
        if ($moi->type_profil === TypeProfil::Entreprise) {
            return [];
        }
        $projets = DB::table('projets')
            ->join('sujets', 'sujets.id', '=', 'projets.sujet_id')
            ->leftJoin('annees_academiques', 'annees_academiques.id', '=', 'projets.annee_id')
            ->leftJoin('departements', 'departements.id', '=', 'projets.departement_id')
            ->where('projets.statut', StatutProjet::Cloture->value)
            ->where('projets.publie_base_connaissances', true)
            ->when($exclureSujet !== null, fn (Builder $q) => $q->where('projets.sujet_id', '!=', $exclureSujet))
            ->select(['projets.id', 'projets.titre', 'sujets.mots_cles', 'annees_academiques.libelle as annee', 'departements.nom as departement'])
            ->selectRaw("'PROJET' as nature");
        $archives = DB::table('projets_archives')
            ->leftJoin('departements', 'departements.id', '=', 'projets_archives.departement_id')
            ->where('projets_archives.publie', true)
            ->whereNull('projets_archives.deleted_at')
            ->select(['projets_archives.id', 'projets_archives.titre', 'projets_archives.mots_cles', 'projets_archives.annee', 'departements.nom as departement'])
            ->selectRaw("'ARCHIVE' as nature");

        $lignes = $this->filtrer($projets, 'projets', $titre, $texte)->get()
            ->concat($this->filtrer($archives, 'archives', $titre, $texte)->get())
            ->sortByDesc(fn (object $l): float => (float) ((array) $l)['score'])
            ->take(self::LIMITE);

        return array_values($lignes->map(function (object $ligne) use ($motsCles): array {
            $l = (array) $ligne;

            return [
                'id' => (string) $l['id'],
                'nature' => (string) $l['nature'],
                'titre' => (string) $l['titre'],
                'annee' => $l['annee'] !== null ? (string) $l['annee'] : null,
                'departement' => $l['departement'] !== null ? (string) $l['departement'] : null,
                'raisons' => $this->raisons($ligne, $motsCles),
            ];
        })->all());
    }

    /** Similarité du titre (trigrammes, sans accents ni casse), selon la table interrogée. */
    private const SIMILARITE_TITRE = [
        'sujets' => 'similarity(public.epo_normaliser(sujets.titre), public.epo_normaliser(?))',
        'projets' => 'similarity(public.epo_normaliser(projets.titre), public.epo_normaliser(?))',
        'archives' => 'similarity(public.epo_normaliser(projets_archives.titre), public.epo_normaliser(?))',
    ];

    /** Document plein texte (titre, mots clés, description ou résumé), selon la table interrogée. */
    private const DOCUMENT = [
        'sujets' => 'public.epo_document_sujet(sujets.titre, sujets.description, sujets.mots_cles)',
        'projets' => 'public.epo_document_sujet(sujets.titre, sujets.description, sujets.mots_cles)',
        'archives' => 'public.epo_document_sujet(projets_archives.titre, projets_archives.resume, projets_archives.mots_cles)',
    ];

    /** Requête plein texte : tous les termes significatifs du texte, reliés par « ou ». */
    private const REQUETE_TEXTE = "coalesce(nullif(replace(plainto_tsquery('french', public.epo_normaliser(?))::text, '&', '|'), '')::tsquery, ''::tsquery)";

    /**
     * Titre proche (trigrammes) ou document qui partage des termes (plein texte), classés par pertinence.
     *
     * @param  'sujets'|'projets'|'archives'  $table
     */
    private function filtrer(Builder $requete, string $table, string $titre, string $texte): Builder
    {
        $similarite = self::SIMILARITE_TITRE[$table];
        $document = self::DOCUMENT[$table];

        return $requete->selectRaw($similarite.' as similarite_titre', [$titre])
            ->selectRaw('ts_rank('.$document.', '.self::REQUETE_TEXTE.') as rang', [$texte])
            ->selectRaw('('.$similarite.' + ts_rank('.$document.', '.self::REQUETE_TEXTE.')) as score', [$titre, $texte])
            ->where(fn (Builder $q) => $q
                ->whereRaw($similarite.' >= 0.2', [$titre])
                ->orWhereRaw($document.' @@ '.self::REQUETE_TEXTE, [$texte]))
            ->orderByRaw('('.$similarite.' + ts_rank('.$document.', '.self::REQUETE_TEXTE.')) desc', [$titre, $texte])
            ->limit(self::LIMITE);
    }

    /**
     * Pourquoi ce rapprochement : mots clés communs, titre proche, contenu proche.
     *
     * @param  list<string>  $motsCles
     * @return list<string>
     */
    private function raisons(object $ligne, array $motsCles): array
    {
        $valeurs = (array) $ligne;
        $normaliser = fn (string $m): string => Str::lower(Str::ascii(trim($m)));
        $siens = array_map('strval', (array) json_decode((string) ($valeurs['mots_cles'] ?? '[]'), true));
        $communs = array_values(array_filter($siens, fn (string $m): bool => in_array($normaliser($m), array_map($normaliser, $motsCles), true)));

        $raisons = [];
        if ($communs !== []) {
            $raisons[] = 'Mots clés communs : '.implode(', ', $communs);
        }
        if ((float) ($valeurs['similarite_titre'] ?? 0) >= self::TITRE_PROCHE) {
            $raisons[] = 'Titre proche';
        }
        if ($raisons === [] || (float) ($valeurs['rang'] ?? 0) > 0.1) {
            $raisons[] = 'Contenu proche';
        }

        return array_values(array_unique($raisons));
    }
}

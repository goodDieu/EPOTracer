<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Recherche de sujets et projets similaires : plein texte français sans accents (unaccent)
 * et similarité de titres par trigrammes (pg_trgm). Les deux extensions sont « de confiance » :
 * le propriétaire de la base peut les créer (PostgreSQL local, Neon).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        // unaccent() n'est pas IMMUTABLE : enveloppe figée pour pouvoir l'indexer.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION epo_normaliser(texte text) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
            AS $$ SELECT lower(public.unaccent('public.unaccent'::regdictionary, texte)) $$
        SQL);
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION epo_document_sujet(titre text, description text, mots_cles jsonb) RETURNS tsvector
            LANGUAGE sql IMMUTABLE PARALLEL SAFE
            AS $$ SELECT setweight(to_tsvector('french', public.epo_normaliser(coalesce(titre, ''))), 'A')
                      || setweight(to_tsvector('french', public.epo_normaliser(coalesce(mots_cles::text, ''))), 'A')
                      || setweight(to_tsvector('french', public.epo_normaliser(coalesce(description, ''))), 'B') $$
        SQL);

        DB::statement('CREATE INDEX sujets_titre_trgm ON sujets USING gin (epo_normaliser(titre) gin_trgm_ops)');
        DB::statement('CREATE INDEX sujets_document_fts ON sujets USING gin (epo_document_sujet(titre, description, mots_cles))');
        DB::statement('CREATE INDEX projets_titre_trgm ON projets USING gin (epo_normaliser(titre) gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS projets_titre_trgm');
        DB::statement('DROP INDEX IF EXISTS sujets_document_fts');
        DB::statement('DROP INDEX IF EXISTS sujets_titre_trgm');
        DB::statement('DROP FUNCTION IF EXISTS epo_document_sujet(text, text, jsonb)');
        DB::statement('DROP FUNCTION IF EXISTS epo_normaliser(text)');
    }
};

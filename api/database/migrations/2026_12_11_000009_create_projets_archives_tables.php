<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Projets antérieurs archivés : projets des années passées, menés avant EPOTracer (sans équipe ni comptes),
 * saisis ou importés par le chef de département ou l'administration. Ressources (fichiers privés et liens)
 * communes aux archives et aux projets publiés d'EPOTracer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projets_archives', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('departement_id')->constrained('departements')->restrictOnDelete();
            $table->foreignUuid('filiere_id')->nullable()->constrained('filieres')->nullOnDelete();
            $table->string('classe', 100)->nullable();
            $table->string('annee', 9);
            $table->string('type_projet', 10)->nullable();
            $table->string('reference', 50)->nullable();
            $table->string('titre', 255);
            $table->text('resume');
            $table->text('objectifs')->nullable();
            $table->text('resultats')->nullable();
            $table->string('etat_prototype', 20)->nullable();
            $table->text('difficultes')->nullable();
            $table->text('pistes_amelioration')->nullable();
            $table->jsonb('mots_cles')->default('[]');
            $table->jsonb('etudiants')->default('[]');
            $table->jsonb('encadrants')->default('[]');
            $table->string('entreprise', 255)->nullable();
            $table->jsonb('materiel')->default('[]');
            $table->boolean('publie')->default(false)->index();
            $table->timestamp('publie_le')->nullable();
            $table->foreignUuid('cree_par_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
        DB::statement("ALTER TABLE projets_archives ADD CONSTRAINT projets_archives_annee_format CHECK (annee ~ '^[0-9]{4}-[0-9]{4}$')");
        // Doublon : même titre (sans accents ni casse), même année, même département, hors corbeille.
        DB::statement('CREATE UNIQUE INDEX projets_archives_sans_doublon ON projets_archives (departement_id, annee, public.epo_normaliser(titre)) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX projets_archives_titre_trgm ON projets_archives USING gin (public.epo_normaliser(titre) gin_trgm_ops)');
        DB::statement('CREATE INDEX projets_archives_document_fts ON projets_archives USING gin (public.epo_document_sujet(titre, resume, mots_cles))');

        // Encadrants ayant un compte, rattachés à l'archive : ils peuvent en compléter les ressources.
        Schema::create('encadrants_archives', function (Blueprint $table): void {
            $table->foreignUuid('archive_id')->constrained('projets_archives')->cascadeOnDelete();
            $table->foreignUuid('enseignant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->primary(['archive_id', 'enseignant_id']);
        });

        Schema::create('ressources_projets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('archive_id')->nullable()->constrained('projets_archives')->cascadeOnDelete();
            $table->foreignUuid('projet_id')->nullable()->constrained('projets')->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('libelle', 255);
            $table->string('url', 1000)->nullable();
            $table->string('chemin', 500)->nullable();
            $table->string('format_mime', 120)->nullable();
            $table->unsignedBigInteger('taille_octets')->nullable();
            $table->foreignUuid('ajoute_par_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamps();
            $table->index(['archive_id']);
            $table->index(['projet_id']);
        });
        DB::statement('ALTER TABLE ressources_projets ADD CONSTRAINT ressources_projets_un_rattachement CHECK ((archive_id IS NULL) <> (projet_id IS NULL))');
        DB::statement("ALTER TABLE ressources_projets ADD CONSTRAINT ressources_projets_contenu CHECK ((type = 'FICHIER' AND chemin IS NOT NULL) OR (type = 'LIEN' AND url IS NOT NULL))");

        // Compléments de la base de connaissances sur les projets publiés d'EPOTracer.
        Schema::table('projets', function (Blueprint $table): void {
            $table->text('difficultes_complement')->nullable();
            $table->text('pistes_complement')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projets', function (Blueprint $table): void {
            $table->dropColumn(['difficultes_complement', 'pistes_complement']);
        });
        Schema::dropIfExists('ressources_projets');
        Schema::dropIfExists('encadrants_archives');
        Schema::dropIfExists('projets_archives');
    }
};

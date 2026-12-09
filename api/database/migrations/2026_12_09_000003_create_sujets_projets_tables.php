<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lignes d'en-tête de la fiche de projet (modèle IGIT).
        Schema::table('etablissement', function (Blueprint $table): void {
            $table->string('secretariat', 255)->nullable()->after('ministere');
            $table->string('direction_adjointe', 255)->nullable()->after('direction');
        });

        Schema::create('projets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('equipe_id')->unique()->constrained('equipes')->restrictOnDelete();
            $table->uuid('sujet_id');
            $table->foreignUuid('annee_id')->constrained('annees_academiques')->restrictOnDelete();
            $table->foreignUuid('departement_id')->constrained('departements')->restrictOnDelete();
            $table->uuid('projet_source_id')->nullable();
            $table->foreignUuid('laboratoire_id')->nullable()->constrained('laboratoires')->nullOnDelete();
            $table->foreignUuid('entreprise_parrain_id')->nullable()->constrained('entreprises')->nullOnDelete();
            $table->string('titre', 255);
            $table->string('type_projet', 10);
            $table->string('statut', 30)->index();
            $table->string('mode_affectation', 20);
            $table->text('motif_exception')->nullable();
            $table->boolean('aucun_achat_necessaire')->default(false);
            $table->date('date_affectation');
            $table->boolean('publie_base_connaissances')->default(false);
            $table->timestamp('publie_le')->nullable();
            $table->timestamps();
        });

        Schema::create('sujets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('departement_id')->constrained('departements')->restrictOnDelete();
            $table->string('origine', 20)->index();
            $table->foreignUuid('proposant_id')->constrained('utilisateurs')->restrictOnDelete();
            $table->foreignUuid('equipe_id')->nullable()->constrained('equipes')->nullOnDelete();
            $table->foreignUuid('entreprise_id')->nullable()->constrained('entreprises')->nullOnDelete();
            $table->foreignUuid('projet_source_id')->nullable()->constrained('projets')->nullOnDelete();
            $table->string('type_projet', 10);
            $table->string('statut', 20)->index();
            $table->unsignedSmallInteger('version')->default(0);
            $table->text('motif_refus')->nullable();
            // Rubriques de la fiche de projet, dans l'ordre du modèle.
            $table->string('titre', 255);
            $table->string('nature', 20)->default('ACADEMIQUE');
            $table->text('description')->nullable();
            $table->text('objectif_general')->nullable();
            $table->jsonb('objectifs_specifiques')->default('[]');
            $table->jsonb('taches')->default('[]');
            $table->jsonb('mots_cles')->default('[]');
            $table->string('niveau_etude', 60)->nullable();
            $table->foreignUuid('filiere_id')->nullable()->constrained('filieres')->nullOnDelete();
            $table->text('competences')->nullable();
            $table->jsonb('bibliographies')->default('[]');
            $table->timestamp('soumis_le')->nullable();
            $table->timestamps();
        });
        // Une seule idée en cours d'évaluation par équipe.
        DB::statement("CREATE UNIQUE INDEX sujets_une_idee_en_cours ON sujets (equipe_id) WHERE equipe_id IS NOT NULL AND statut IN ('SOUMIS', 'EN_EVALUATION')");

        Schema::table('projets', function (Blueprint $table): void {
            $table->foreign('sujet_id')->references('id')->on('sujets')->restrictOnDelete();
            $table->foreign('projet_source_id')->references('id')->on('projets')->nullOnDelete();
        });
        // Un sujet n'est attribué qu'à une équipe par année, sauf affectation exceptionnelle motivée.
        DB::statement('CREATE UNIQUE INDEX projets_sujet_annee_unique ON projets (sujet_id, annee_id) WHERE motif_exception IS NULL');

        // Versions successives de la fiche (contenu figé à chaque soumission ou modification).
        Schema::create('versions_sujet', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('sujet_id')->constrained('sujets')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->jsonb('contenu');
            $table->foreignUuid('auteur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['sujet_id', 'numero']);
        });

        // Historique des états d'un sujet ou d'un projet (ajout seul).
        Schema::create('historique_etats', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('sujet_id')->nullable()->constrained('sujets')->cascadeOnDelete();
            $table->foreignUuid('projet_id')->nullable()->constrained('projets')->cascadeOnDelete();
            $table->foreignUuid('auteur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('etat_avant', 30)->nullable();
            $table->string('etat_apres', 30);
            $table->text('commentaire')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
        DB::statement('ALTER TABLE historique_etats ADD CONSTRAINT historique_etats_cible CHECK ((sujet_id IS NOT NULL) <> (projet_id IS NOT NULL))');
        DB::statement('CREATE TRIGGER historique_etats_ajout_seul BEFORE UPDATE OR DELETE ON historique_etats FOR EACH ROW WHEN (pg_trigger_depth() = 0) EXECUTE FUNCTION journal_audit_ajout_seul()');

        // Avis de pertinence des enseignants pendant l'évaluation.
        Schema::create('avis_pertinence', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('sujet_id')->constrained('sujets')->cascadeOnDelete();
            $table->foreignUuid('enseignant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->string('sens', 20);
            $table->text('commentaire')->nullable();
            $table->timestamps();
            $table->unique(['sujet_id', 'enseignant_id']);
        });

        // Encadrement : un encadrant et un co-encadrant au plus par sujet.
        Schema::create('encadrements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('sujet_id')->constrained('sujets')->cascadeOnDelete();
            $table->foreignUuid('enseignant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->string('role', 20);
            $table->timestamps();
            $table->unique(['sujet_id', 'role']);
            $table->unique(['sujet_id', 'enseignant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('encadrements');
        Schema::dropIfExists('avis_pertinence');
        Schema::dropIfExists('historique_etats');
        Schema::dropIfExists('versions_sujet');
        Schema::table('projets', function (Blueprint $table): void {
            $table->dropForeign(['sujet_id']);
            $table->dropForeign(['projet_source_id']);
        });
        Schema::dropIfExists('sujets');
        Schema::dropIfExists('projets');
        Schema::table('etablissement', fn (Blueprint $table) => $table->dropColumn(['secretariat', 'direction_adjointe']));
    }
};

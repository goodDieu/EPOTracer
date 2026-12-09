<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 : parrainage par les entreprises, accès aux livrables, grilles et évaluations,
 * cahier des charges des sujets d'entreprise, exports (rapports) générés en tâche de fond.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sujets', function (Blueprint $table): void {
            $table->string('specification_chemin', 500)->nullable();
            $table->string('specification_nom', 255)->nullable();
        });

        Schema::create('demandes_parrainage', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('projet_id')->constrained('projets')->cascadeOnDelete();
            $table->foreignUuid('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignUuid('representant_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->text('message')->nullable();
            $table->string('statut', 20)->index();
            $table->text('motif_refus')->nullable();
            $table->foreignUuid('decide_par_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('decidee_le')->nullable();
            $table->timestamps();
        });
        DB::statement("CREATE UNIQUE INDEX demandes_parrainage_une_en_attente ON demandes_parrainage (projet_id, entreprise_id) WHERE statut = 'EN_ATTENTE'");

        Schema::create('acces_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignUuid('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignUuid('accorde_par_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamps();
            $table->unique(['document_id', 'entreprise_id']);
        });

        Schema::create('grilles_evaluation', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('intitule', 150);
            $table->string('version', 20)->default('1');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('criteres_evaluation', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('grille_id')->constrained('grilles_evaluation')->cascadeOnDelete();
            $table->string('intitule', 150);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('bareme');
            $table->decimal('poids', 5, 2);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('evaluations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('projet_id')->constrained('projets')->cascadeOnDelete();
            $table->foreignUuid('grille_id')->constrained('grilles_evaluation')->restrictOnDelete();
            $table->foreignUuid('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignUuid('evaluateur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->text('commentaire')->nullable();
            $table->decimal('note_globale', 5, 2)->nullable();
            $table->string('statut', 20);
            $table->timestamp('publiee_le')->nullable();
            $table->timestamps();
            $table->unique(['projet_id', 'entreprise_id']);
        });

        Schema::create('notes_critere', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('evaluation_id')->constrained('evaluations')->cascadeOnDelete();
            $table->foreignUuid('critere_id')->constrained('criteres_evaluation')->cascadeOnDelete();
            $table->decimal('note', 6, 2);
            $table->text('commentaire')->nullable();
            $table->timestamps();
            $table->unique(['evaluation_id', 'critere_id']);
        });

        Schema::create('exports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('format', 10);
            $table->jsonb('filtres')->nullable();
            $table->string('statut', 20)->index();
            $table->string('nom', 255)->nullable();
            $table->string('chemin', 500)->nullable();
            $table->unsignedInteger('lignes')->nullable();
            $table->text('erreur')->nullable();
            $table->timestamp('termine_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['exports', 'notes_critere', 'evaluations', 'criteres_evaluation', 'grilles_evaluation', 'acces_documents', 'demandes_parrainage'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('sujets', function (Blueprint $table): void {
            $table->dropColumn(['specification_chemin', 'specification_nom']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Échéances fixées par le département pour une année et un type de projet.
        Schema::create('echeances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('annee_id')->constrained('annees_academiques')->cascadeOnDelete();
            $table->foreignUuid('departement_id')->constrained('departements')->cascadeOnDelete();
            $table->string('nature', 30);
            $table->string('type_projet', 10);
            $table->date('date_limite');
            $table->timestamps();
            $table->unique(['annee_id', 'departement_id', 'nature', 'type_projet']);
        });

        Schema::create('soutenances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('projet_id')->constrained('projets')->cascadeOnDelete();
            $table->dateTime('date_soutenance');
            $table->string('lieu', 150);
            $table->string('statut', 20)->index();
            $table->text('motif_annulation')->nullable();
            $table->text('resultat')->nullable();
            $table->decimal('note', 4, 2)->nullable();
            $table->timestamps();
        });
        DB::statement("CREATE UNIQUE INDEX soutenances_une_active ON soutenances (projet_id) WHERE statut IN ('PLANIFIEE', 'TENUE')");

        Schema::create('membres_jury', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('soutenance_id')->constrained('soutenances')->cascadeOnDelete();
            $table->foreignUuid('enseignant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->string('role', 20);
            $table->unique(['soutenance_id', 'enseignant_id']);
        });

        // Rencontres entre une équipe et son encadrant.
        Schema::create('rencontres', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('projet_id')->constrained('projets')->cascadeOnDelete();
            $table->foreignUuid('enseignant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignUuid('demandee_par_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('objet', 255);
            $table->string('forme', 20);
            $table->string('lieu', 255)->nullable();
            $table->dateTime('date_initiale');
            $table->dateTime('date_prevue')->index();
            $table->dateTime('date_effective')->nullable();
            $table->string('statut', 20)->index();
            $table->text('motif_report')->nullable();
            $table->text('motif_annulation')->nullable();
            $table->timestamps();
        });

        Schema::create('participants_rencontre', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('rencontre_id')->constrained('rencontres')->cascadeOnDelete();
            $table->foreignUuid('etudiant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->boolean('present')->nullable();
            $table->unique(['rencontre_id', 'etudiant_id']);
        });

        // Compte rendu d'une rencontre : rédigé par l'équipe, examiné par l'encadrant, versionné.
        Schema::create('comptes_rendus', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('rencontre_id')->unique()->constrained('rencontres')->cascadeOnDelete();
            $table->string('statut', 30)->index();
            $table->unsignedInteger('revision')->default(1);
            $table->text('grandes_lignes');
            $table->text('recommandations')->nullable();
            $table->text('suggestions')->nullable();
            $table->text('remarques')->nullable();
            $table->text('constat')->nullable();
            $table->string('etat_satisfaction', 40)->nullable();
            $table->text('commentaire_enseignant')->nullable();
            $table->foreignUuid('redacteur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('versions_compte_rendu', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('compte_rendu_id')->constrained('comptes_rendus')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->jsonb('contenu');
            $table->foreignUuid('redacteur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('decision', 30)->nullable();
            $table->text('commentaire_enseignant')->nullable();
            $table->foreignUuid('examinateur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('soumis_le');
            $table->timestamp('examine_le')->nullable();
            $table->unique(['compte_rendu_id', 'version']);
        });

        // Livrables et documents d'un projet (stockage privé).
        Schema::create('documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('projet_id')->constrained('projets')->cascadeOnDelete();
            $table->foreignUuid('depose_par_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('type', 30)->index();
            $table->string('nom', 255);
            $table->string('chemin', 500);
            $table->string('format_mime', 120);
            $table->unsignedBigInteger('taille_octets');
            $table->timestamps();
        });

        Schema::create('avis_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignUuid('enseignant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->text('critique');
            $table->text('remarques')->nullable();
            $table->text('suggestions')->nullable();
            $table->timestamps();
            $table->unique(['document_id', 'enseignant_id']);
        });

        Schema::create('fiches_passation', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('projet_id')->unique()->constrained('projets')->cascadeOnDelete();
            $table->foreignUuid('redacteur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('etat_prototype', 20);
            $table->text('difficultes')->nullable();
            $table->text('pistes_amelioration')->nullable();
            $table->string('statut', 20);
            $table->string('etat_confirme', 20)->nullable();
            $table->text('commentaire_enseignant')->nullable();
            $table->foreignUuid('confirmeur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('confirme_le')->nullable();
            $table->timestamps();
        });

        Schema::create('signalements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('projet_id')->constrained('projets')->cascadeOnDelete();
            $table->foreignUuid('utilisateur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->text('description');
            $table->string('statut', 20)->index();
            $table->text('reponse')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['signalements', 'fiches_passation', 'avis_documents', 'documents', 'versions_compte_rendu', 'comptes_rendus',
            'participants_rencontre', 'rencontres', 'membres_jury', 'soutenances', 'echeances'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Règles d'équipe par département et type de projet (taille maximale).
        Schema::create('regles_departement', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('departement_id')->constrained('departements')->cascadeOnDelete();
            $table->string('type_projet', 10);
            $table->unsignedSmallInteger('taille_equipe_max');
            $table->timestamps();
            $table->unique(['departement_id', 'type_projet']);
        });

        Schema::create('equipes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('annee_id')->constrained('annees_academiques')->restrictOnDelete();
            $table->foreignUuid('departement_id')->constrained('departements')->restrictOnDelete();
            $table->foreignUuid('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->string('nom', 150);
            $table->string('type_projet', 10);
            $table->string('statut', 20)->index();
            $table->timestamp('dissoute_le')->nullable();
            $table->timestamps();
            $table->index(['departement_id', 'annee_id']);
        });
        // Nom unique parmi les équipes actives d'un département pour une année.
        DB::statement("CREATE UNIQUE INDEX equipes_nom_unique ON equipes (departement_id, annee_id, lower(nom)) WHERE statut = 'ACTIVE'");

        Schema::create('membres_equipe', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('equipe_id')->constrained('equipes')->cascadeOnDelete();
            $table->foreignUuid('etudiant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignUuid('annee_id')->constrained('annees_academiques')->restrictOnDelete();
            $table->string('statut', 20)->index();
            $table->string('role', 20)->nullable();
            $table->foreignUuid('invite_par_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('repondu_le')->nullable();
            $table->timestamps();
            $table->index(['etudiant_id', 'annee_id']);
        });
        // Un étudiant n'appartient qu'à une équipe par année ; une seule invitation par équipe à la fois.
        DB::statement("CREATE UNIQUE INDEX membres_une_equipe_par_annee ON membres_equipe (etudiant_id, annee_id) WHERE statut = 'ACCEPTEE'");
        DB::statement("CREATE UNIQUE INDEX membres_une_invitation_par_equipe ON membres_equipe (equipe_id, etudiant_id) WHERE statut IN ('ACCEPTEE', 'EN_ATTENTE')");
        DB::statement("CREATE UNIQUE INDEX membres_un_chef_par_equipe ON membres_equipe (equipe_id) WHERE role = 'CHEF' AND statut = 'ACCEPTEE'");
    }

    public function down(): void
    {
        Schema::dropIfExists('membres_equipe');
        Schema::dropIfExists('equipes');
        Schema::dropIfExists('regles_departement');
    }
};

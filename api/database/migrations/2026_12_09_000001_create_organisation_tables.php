<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Réglages de l'établissement (une seule ligne : une installation par établissement).
        Schema::create('etablissement', function (Blueprint $table): void {
            $table->id();
            $table->string('nom', 200);
            $table->string('sigle', 30)->nullable();
            $table->string('ministere', 255)->nullable();
            $table->string('direction', 255)->nullable();
            $table->string('pays', 100)->default('Burkina Faso');
            $table->string('devise', 150)->nullable();
            $table->string('ville', 100)->nullable();
            $table->string('email_expediteur', 255)->nullable();
            $table->string('nom_expediteur', 150)->nullable();
            $table->string('logo_chemin', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('instituts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('nom', 150)->unique();
            $table->string('code', 20)->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('departements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('institut_id')->nullable()->constrained('instituts')->nullOnDelete();
            $table->string('nom', 150)->unique();
            $table->string('code', 20)->unique();
            $table->unsignedSmallInteger('duree_reservation_jours')->default(14);
            $table->timestamps();
        });

        Schema::create('filieres', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('departement_id')->constrained('departements')->restrictOnDelete();
            $table->string('nom', 150);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['departement_id', 'nom']);
        });

        Schema::create('classes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('departement_id')->constrained('departements')->restrictOnDelete();
            $table->foreignUuid('filiere_id')->nullable()->constrained('filieres')->nullOnDelete();
            $table->string('nom', 100);
            $table->timestamps();
            $table->unique(['departement_id', 'nom']);
        });

        Schema::create('annees_academiques', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('libelle', 20)->unique();
            $table->date('date_debut');
            $table->date('date_fin');
            $table->string('statut', 20)->index();
            $table->timestamps();
        });
        // Une seule année universitaire ouverte à la fois.
        DB::statement("CREATE UNIQUE INDEX annees_academiques_une_ouverte ON annees_academiques (statut) WHERE statut = 'OUVERTE'");

        Schema::create('laboratoires', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('nom', 150)->unique();
            $table->string('code', 20)->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('laboratoire_responsable', function (Blueprint $table): void {
            $table->foreignUuid('laboratoire_id')->constrained('laboratoires')->cascadeOnDelete();
            $table->foreignUuid('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->primary(['laboratoire_id', 'utilisateur_id']);
        });

        // Profils détaillés.
        Schema::create('etudiants', function (Blueprint $table): void {
            $table->foreignUuid('utilisateur_id')->primary()->constrained('utilisateurs')->cascadeOnDelete();
            $table->string('ine', 30)->unique();
            $table->foreignUuid('departement_id')->nullable()->constrained('departements')->nullOnDelete();
            $table->foreignUuid('filiere_id')->nullable()->constrained('filieres')->nullOnDelete();
            $table->foreignUuid('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('enseignants', function (Blueprint $table): void {
            $table->foreignUuid('utilisateur_id')->primary()->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignUuid('departement_id')->nullable()->constrained('departements')->nullOnDelete();
            $table->string('grade', 60)->nullable();
            $table->string('specialite', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('administrateurs', function (Blueprint $table): void {
            $table->foreignUuid('utilisateur_id')->primary()->constrained('utilisateurs')->cascadeOnDelete();
            $table->string('fonction', 100)->nullable();
            // Hachage du mot de passe par défaut : jamais stocké en clair ni renvoyé.
            $table->string('mot_de_passe_par_defaut')->nullable();
            $table->timestamp('mot_de_passe_par_defaut_defini_le')->nullable();
            $table->timestamps();
        });

        // Chef de département : affectation datée, un seul chef actif par département.
        Schema::create('chefs_departement', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('departement_id')->constrained('departements')->cascadeOnDelete();
            $table->foreignUuid('enseignant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->date('date_debut');
            $table->date('date_fin')->nullable();
            $table->timestamps();
            $table->index(['enseignant_id', 'date_fin']);
        });
        DB::statement('CREATE UNIQUE INDEX chefs_departement_un_actif ON chefs_departement (departement_id) WHERE date_fin IS NULL');

        // Entreprises partenaires.
        Schema::create('entreprises', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('raison_sociale', 200);
            $table->string('secteur_activite', 100)->nullable();
            $table->string('adresse', 255)->nullable();
            $table->string('ville', 100)->nullable();
            $table->string('pays', 100)->nullable();
            $table->string('telephone', 30)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('site_web', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('representants_entreprise', function (Blueprint $table): void {
            $table->foreignUuid('utilisateur_id')->primary()->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignUuid('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('poste', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('demandes_compte_entreprise', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignUuid('representant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignUuid('departement_id')->nullable()->constrained('departements')->nullOnDelete();
            $table->string('statut', 20)->index();
            $table->text('motif_refus')->nullable();
            $table->foreignUuid('decide_par_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('decide_le')->nullable();
            $table->timestamps();
        });

        // Liste officielle des étudiants de l'établissement.
        Schema::create('etudiants_autorises', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('ine', 30)->unique();
            $table->string('email', 255)->unique();
            $table->foreignUuid('institut_id')->nullable()->constrained('instituts')->nullOnDelete();
            $table->foreignUuid('departement_id')->constrained('departements')->restrictOnDelete();
            $table->foreignUuid('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignUuid('utilisateur_id')->nullable()->unique()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('inscrit_le')->nullable();
            $table->timestamps();
        });

        // Imports en deux temps : le fichier est analysé, puis confirmé.
        Schema::create('imports_etudiants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->string('nom_fichier', 255);
            $table->string('format', 10);
            $table->string('statut', 20)->index();
            $table->jsonb('lignes');
            $table->jsonb('resume');
            $table->timestamp('confirme_le')->nullable();
            $table->timestamps();
        });

        // Notifications internes (format Laravel, identifiants UUID).
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->uuidMorphs('notifiable');
            $table->jsonb('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        // Comptes : suppression logique et e-mail unique parmi les comptes non supprimés.
        Schema::table('utilisateurs', function (Blueprint $table): void {
            $table->softDeletes();
            $table->dropUnique('utilisateurs_email_unique');
        });
        DB::statement('CREATE UNIQUE INDEX utilisateurs_email_actif_unique ON utilisateurs (email) WHERE deleted_at IS NULL');

        // Journal : profil de l'acteur figé au moment de l'action.
        Schema::table('journal_audit', function (Blueprint $table): void {
            $table->string('acteur_profil', 30)->nullable()->after('acteur_libelle');
        });
    }

    public function down(): void
    {
        Schema::table('journal_audit', fn (Blueprint $table) => $table->dropColumn('acteur_profil'));
        DB::statement('DROP INDEX IF EXISTS utilisateurs_email_actif_unique');
        Schema::table('utilisateurs', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->unique('email');
        });

        foreach (['notifications', 'imports_etudiants', 'etudiants_autorises', 'demandes_compte_entreprise', 'representants_entreprise',
            'entreprises', 'chefs_departement', 'administrateurs', 'enseignants', 'etudiants', 'laboratoire_responsable',
            'laboratoires', 'annees_academiques', 'classes', 'filieres', 'departements', 'instituts', 'etablissement'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 : stock du laboratoire (catalogue, composants, lots, réservations, inventaires),
 * achats (budgets, listes, décisions du CSAF, transmissions, approvisionnement) et remise / restitution du matériel.
 * Les montants sont en francs CFA entiers.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ----- Catalogue et stock -----
        Schema::create('emplacements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('laboratoire_id')->constrained('laboratoires')->cascadeOnDelete();
            $table->string('nom', 100);
            $table->string('type', 30);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['laboratoire_id', 'nom']);
        });

        Schema::create('categories_composant', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('parent_id')->nullable();
            $table->string('libelle', 100);
            $table->text('description')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
        Schema::table('categories_composant', function (Blueprint $table): void {
            $table->foreign('parent_id')->references('id')->on('categories_composant')->restrictOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX categories_libelle_unique ON categories_composant (COALESCE(parent_id::text, \'\'), lower(libelle))');

        Schema::create('modeles_composant', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('categorie_id')->constrained('categories_composant')->restrictOnDelete();
            $table->string('designation', 200);
            $table->string('reference', 100)->nullable();
            $table->string('fabricant', 100)->nullable();
            $table->text('caracteristiques')->nullable();
            $table->unsignedInteger('prix_indicatif')->nullable();
            $table->string('mode_suivi', 20);
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->index('designation');
        });

        Schema::create('composants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('modele_id')->constrained('modeles_composant')->restrictOnDelete();
            $table->foreignUuid('emplacement_id')->nullable()->constrained('emplacements')->nullOnDelete();
            $table->foreignUuid('proprietaire_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('identifiant', 50)->unique();
            $table->string('etat', 20)->index();
            $table->string('propriete', 20);
            $table->string('origine', 20);
            $table->date('date_acquisition')->nullable();
            $table->text('motif_hors_service')->nullable();
            $table->unsignedInteger('impressions_etiquette')->default(0);
            $table->timestamp('etiquette_imprimee_le')->nullable();
            $table->timestamps();
        });

        Schema::create('lots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('modele_id')->constrained('modeles_composant')->restrictOnDelete();
            $table->foreignUuid('emplacement_id')->constrained('emplacements')->restrictOnDelete();
            $table->unsignedInteger('quantite_totale');
            $table->unsignedInteger('quantite_reservee')->default(0);
            $table->timestamps();
            $table->unique(['modele_id', 'emplacement_id']);
        });
        DB::statement('ALTER TABLE lots ADD CONSTRAINT lots_reservee_coherente CHECK (quantite_reservee <= quantite_totale)');

        Schema::create('mouvements_stock', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('lot_id')->constrained('lots')->cascadeOnDelete();
            $table->foreignUuid('projet_id')->nullable()->constrained('projets')->nullOnDelete();
            $table->foreignUuid('utilisateur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('type', 20);
            $table->integer('quantite');
            $table->text('motif')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('projet_id')->constrained('projets')->cascadeOnDelete();
            $table->foreignUuid('etudiant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignUuid('composant_id')->nullable()->constrained('composants')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->nullable()->constrained('lots')->cascadeOnDelete();
            $table->foreignUuid('annulee_par_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            // Matériel acheté pour le projet : réservé automatiquement à la réception.
            $table->uuid('ligne_achat_id')->nullable();
            $table->unsignedInteger('quantite');
            $table->timestamp('expire_le');
            $table->string('statut', 20)->index();
            $table->text('motif_annulation')->nullable();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_cible CHECK ((composant_id IS NULL) <> (lot_id IS NULL))');

        Schema::create('affectations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('composant_id')->constrained('composants')->cascadeOnDelete();
            $table->foreignUuid('projet_id')->constrained('projets')->cascadeOnDelete();
            $table->timestamp('remis_le');
            $table->timestamp('restitue_le')->nullable();
            $table->string('statut', 20);
            $table->timestamps();
        });
        DB::statement("CREATE UNIQUE INDEX affectations_une_en_cours ON affectations (composant_id) WHERE statut = 'EN_COURS'");

        Schema::create('defauts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('composant_id')->constrained('composants')->cascadeOnDelete();
            $table->foreignUuid('etudiant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignUuid('affectation_id')->nullable()->constrained('affectations')->nullOnDelete();
            $table->foreignUuid('responsable_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->text('description');
            $table->string('statut', 20)->index();
            $table->string('decision', 30)->nullable();
            $table->text('commentaire')->nullable();
            $table->timestamp('traite_le')->nullable();
            $table->timestamps();
        });

        Schema::create('inventaires', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('laboratoire_id')->constrained('laboratoires')->cascadeOnDelete();
            $table->foreignUuid('responsable_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('statut', 20);
            $table->timestamp('termine_le')->nullable();
            $table->timestamps();
        });
        DB::statement("CREATE UNIQUE INDEX inventaires_un_en_cours ON inventaires (laboratoire_id) WHERE statut = 'EN_COURS'");

        Schema::create('lignes_inventaire', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('inventaire_id')->constrained('inventaires')->cascadeOnDelete();
            $table->foreignUuid('composant_id')->nullable()->constrained('composants')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->nullable()->constrained('lots')->cascadeOnDelete();
            $table->unsignedInteger('quantite_theorique');
            // NULL = pas encore compté ; 0 = compté, absent.
            $table->unsignedInteger('quantite_reelle')->nullable();
            $table->boolean('regularise')->default(false);
            $table->timestamps();
        });

        // ----- Achats -----
        Schema::create('budgets_equipe', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('equipe_id')->unique()->constrained('equipes')->cascadeOnDelete();
            $table->foreignUuid('agent_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->unsignedInteger('montant');
            $table->timestamps();
        });

        Schema::create('modifications_budget', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('budget_id')->constrained('budgets_equipe')->cascadeOnDelete();
            $table->foreignUuid('agent_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->unsignedInteger('ancien_montant')->nullable();
            $table->unsignedInteger('nouveau_montant');
            $table->text('motif');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('listes_achat', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('projet_id')->constrained('projets')->cascadeOnDelete();
            $table->foreignUuid('redacteur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->foreignUuid('agent_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->uuid('liste_principale_id')->nullable();
            $table->unsignedSmallInteger('version');
            $table->string('type', 20);
            $table->string('statut', 20)->index();
            $table->timestamp('soumise_le')->nullable();
            $table->timestamp('decidee_le')->nullable();
            $table->text('motif_rejet')->nullable();
            $table->text('commentaire_csaf')->nullable();
            $table->unsignedBigInteger('total_estime')->default(0);
            $table->unsignedBigInteger('total_valide')->nullable();
            $table->timestamps();
            $table->unique(['projet_id', 'version']);
        });
        Schema::table('listes_achat', function (Blueprint $table): void {
            $table->foreign('liste_principale_id')->references('id')->on('listes_achat')->nullOnDelete();
        });

        Schema::create('lignes_achat', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('liste_id')->constrained('listes_achat')->cascadeOnDelete();
            $table->foreignUuid('modele_id')->nullable()->constrained('modeles_composant')->nullOnDelete();
            $table->string('designation', 255);
            $table->unsignedInteger('quantite_demandee');
            $table->unsignedInteger('quantite_accordee')->nullable();
            $table->unsignedInteger('prix_unitaire');
            $table->text('justification')->nullable();
            $table->string('statut', 20);
            $table->text('motif_refus')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::table('reservations', function (Blueprint $table): void {
            $table->foreign('ligne_achat_id')->references('id')->on('lignes_achat')->nullOnDelete();
        });

        Schema::create('amendements_liste', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('liste_id')->constrained('listes_achat')->cascadeOnDelete();
            $table->foreignUuid('agent_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->text('motif');
            $table->jsonb('avant');
            $table->jsonb('apres');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('transmissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('liste_id')->unique()->constrained('listes_achat')->cascadeOnDelete();
            $table->foreignUuid('laboratoire_id')->constrained('laboratoires')->restrictOnDelete();
            $table->foreignUuid('agent_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->text('commentaire')->nullable();
            $table->timestamps();
        });

        Schema::create('lignes_approvisionnement', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('transmission_id')->constrained('transmissions')->cascadeOnDelete();
            $table->foreignUuid('ligne_achat_id')->unique()->constrained('lignes_achat')->cascadeOnDelete();
            $table->string('statut', 20);
            $table->unsignedInteger('quantite_recue')->nullable();
            $table->unsignedInteger('prix_reel_unitaire')->nullable();
            $table->string('fournisseur', 150)->nullable();
            $table->date('commandee_le')->nullable();
            $table->date('recue_le')->nullable();
            $table->text('motif_indisponibilite')->nullable();
            $table->timestamps();
        });

        Schema::create('rapports_approvisionnement', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('transmission_id')->unique()->constrained('transmissions')->cascadeOnDelete();
            $table->foreignUuid('responsable_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->text('commentaire')->nullable();
            $table->unsignedBigInteger('total_reel');
            $table->timestamps();
        });

        // ----- Remise et restitution -----
        Schema::create('bons_remise', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('projet_id')->constrained('projets')->cascadeOnDelete();
            $table->foreignUuid('laboratoire_id')->constrained('laboratoires')->restrictOnDelete();
            $table->foreignUuid('responsable_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('statut', 20);
            $table->timestamp('confirme_le')->nullable();
            $table->timestamps();
        });
        DB::statement("CREATE UNIQUE INDEX bons_remise_un_en_cours ON bons_remise (projet_id) WHERE statut = 'EN_COURS'");

        Schema::create('lignes_remise', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('bon_id')->constrained('bons_remise')->cascadeOnDelete();
            $table->foreignUuid('ligne_achat_id')->nullable()->constrained('lignes_achat')->nullOnDelete();
            $table->foreignUuid('reservation_id')->nullable()->constrained('reservations')->nullOnDelete();
            $table->foreignUuid('composant_id')->nullable()->constrained('composants')->nullOnDelete();
            $table->foreignUuid('lot_id')->nullable()->constrained('lots')->nullOnDelete();
            $table->foreignUuid('affectation_id')->nullable()->unique()->constrained('affectations')->nullOnDelete();
            $table->string('designation', 255);
            $table->unsignedInteger('quantite_attendue');
            $table->unsignedInteger('quantite_remise')->default(0);
            $table->string('statut', 20);
            $table->text('commentaire')->nullable();
            $table->timestamps();
        });

        Schema::create('accuses_reception', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('bon_id')->constrained('bons_remise')->cascadeOnDelete();
            $table->foreignUuid('etudiant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->string('type_piece', 20);
            $table->string('reference_piece', 100)->nullable();
            $table->timestamps();
            $table->unique(['bon_id', 'etudiant_id']);
        });

        Schema::create('propositions_alternative', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ligne_remise_id')->constrained('lignes_remise')->cascadeOnDelete();
            $table->foreignUuid('modele_id')->nullable()->constrained('modeles_composant')->nullOnDelete();
            $table->foreignUuid('responsable_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->foreignUuid('repondant_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->text('description');
            $table->unsignedInteger('prix_estime')->nullable();
            $table->string('statut', 20);
            $table->timestamp('repondue_le')->nullable();
            $table->timestamps();
        });

        Schema::create('achats_personnels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ligne_remise_id')->unique()->constrained('lignes_remise')->cascadeOnDelete();
            $table->foreignUuid('etudiant_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignUuid('composant_id')->nullable()->constrained('composants')->nullOnDelete();
            $table->string('designation', 255);
            $table->unsignedInteger('quantite');
            $table->unsignedInteger('prix_declare');
            $table->timestamps();
        });

        Schema::create('restitutions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('projet_id')->unique()->constrained('projets')->cascadeOnDelete();
            $table->foreignUuid('responsable_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->text('commentaire')->nullable();
            $table->timestamps();
        });

        Schema::create('lignes_restitution', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('restitution_id')->constrained('restitutions')->cascadeOnDelete();
            $table->foreignUuid('affectation_id')->nullable()->unique()->constrained('affectations')->nullOnDelete();
            $table->string('etat', 30);
            $table->string('decision', 30);
            $table->text('commentaire')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['lignes_restitution', 'restitutions', 'achats_personnels', 'propositions_alternative', 'accuses_reception', 'lignes_remise', 'bons_remise',
            'rapports_approvisionnement', 'lignes_approvisionnement', 'transmissions', 'amendements_liste', 'lignes_achat', 'listes_achat',
            'modifications_budget', 'budgets_equipe', 'lignes_inventaire', 'inventaires', 'defauts', 'affectations', 'reservations',
            'mouvements_stock', 'lots', 'composants', 'modeles_composant', 'categories_composant', 'emplacements'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Hiérarchie stricte Département → Filière → Classe.
 * - une classe appartient toujours à une filière, son nom n'est unique que dans sa filière ;
 * - étudiant, ligne de la liste officielle, équipe et projet archivé restent cohérents avec cette hiérarchie
 *   (clés étrangères composées : impossible de mélanger une classe et une filière ou un département étrangers).
 *
 * Reprise des données existantes : une classe sans filière est rattachée à l'unique filière de son département
 * s'il n'y en a qu'une, sinon à une filière « Filière à préciser » créée dans ce département (à renommer ou
 * redistribuer par l'administration). Même règle pour les projets archivés sans filière.
 */
return new class extends Migration
{
    public const A_PRECISER = 'Filière à préciser';

    public function up(): void
    {
        $this->reprendre('classes');
        $this->reprendre('projets_archives');

        // Étudiants et liste officielle : filière et département déduits de la classe quand elle est connue.
        Schema::table('etudiants_autorises', function (Blueprint $table): void {
            $table->foreignUuid('filiere_id')->nullable()->after('departement_id');
        });
        foreach (['etudiants', 'etudiants_autorises'] as $table) {
            DB::statement("UPDATE {$table} t SET filiere_id = c.filiere_id, departement_id = c.departement_id FROM classes c WHERE t.classe_id = c.id");
        }
        DB::statement('UPDATE etudiants e SET departement_id = f.departement_id FROM filieres f WHERE e.filiere_id = f.id AND e.departement_id IS DISTINCT FROM f.departement_id');

        // Classe : filière obligatoire, nom unique dans la filière.
        Schema::table('classes', function (Blueprint $table): void {
            $table->dropForeign(['filiere_id']);
            $table->dropUnique(['departement_id', 'nom']);
        });
        DB::statement('ALTER TABLE classes ALTER COLUMN filiere_id SET NOT NULL');
        DB::statement('ALTER TABLE projets_archives ALTER COLUMN filiere_id SET NOT NULL');
        DB::statement('ALTER TABLE classes ADD CONSTRAINT classes_filiere_nom_unique UNIQUE (filiere_id, nom)');

        // Clés composées : une filière appartient à un département, une classe à une filière (et donc à ce département).
        DB::statement('ALTER TABLE filieres ADD CONSTRAINT filieres_id_departement_unique UNIQUE (id, departement_id)');
        DB::statement('ALTER TABLE classes ADD CONSTRAINT classes_id_filiere_unique UNIQUE (id, filiere_id)');
        DB::statement('ALTER TABLE classes ADD CONSTRAINT classes_id_departement_unique UNIQUE (id, departement_id)');
        DB::statement('ALTER TABLE classes ADD CONSTRAINT classes_filiere_departement_fk FOREIGN KEY (filiere_id, departement_id)
            REFERENCES filieres (id, departement_id) ON UPDATE CASCADE ON DELETE RESTRICT');

        foreach (['etudiants', 'etudiants_autorises'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_classe_filiere_fk FOREIGN KEY (classe_id, filiere_id)
                REFERENCES classes (id, filiere_id) ON UPDATE CASCADE ON DELETE SET NULL (classe_id)");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_filiere_departement_fk FOREIGN KEY (filiere_id, departement_id)
                REFERENCES filieres (id, departement_id) ON UPDATE CASCADE ON DELETE SET NULL (filiere_id)");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_classe_avec_filiere CHECK (classe_id IS NULL OR filiere_id IS NOT NULL)");
        }
        DB::statement('ALTER TABLE etudiants ADD CONSTRAINT etudiants_filiere_avec_departement CHECK (filiere_id IS NULL OR departement_id IS NOT NULL)');
        DB::statement('ALTER TABLE equipes ADD CONSTRAINT equipes_classe_departement_fk FOREIGN KEY (classe_id, departement_id)
            REFERENCES classes (id, departement_id) ON UPDATE CASCADE ON DELETE SET NULL (classe_id)');
        DB::statement('ALTER TABLE projets_archives ADD CONSTRAINT projets_archives_filiere_departement_fk FOREIGN KEY (filiere_id, departement_id)
            REFERENCES filieres (id, departement_id) ON UPDATE CASCADE ON DELETE RESTRICT');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE projets_archives DROP CONSTRAINT IF EXISTS projets_archives_filiere_departement_fk');
        DB::statement('ALTER TABLE equipes DROP CONSTRAINT IF EXISTS equipes_classe_departement_fk');
        DB::statement('ALTER TABLE etudiants DROP CONSTRAINT IF EXISTS etudiants_filiere_avec_departement');
        foreach (['etudiants', 'etudiants_autorises'] as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_classe_avec_filiere");
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_filiere_departement_fk");
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_classe_filiere_fk");
        }
        DB::statement('ALTER TABLE classes DROP CONSTRAINT IF EXISTS classes_filiere_departement_fk');
        DB::statement('ALTER TABLE classes DROP CONSTRAINT IF EXISTS classes_id_departement_unique');
        DB::statement('ALTER TABLE classes DROP CONSTRAINT IF EXISTS classes_id_filiere_unique');
        DB::statement('ALTER TABLE filieres DROP CONSTRAINT IF EXISTS filieres_id_departement_unique');
        DB::statement('ALTER TABLE classes DROP CONSTRAINT IF EXISTS classes_filiere_nom_unique');
        DB::statement('ALTER TABLE projets_archives ALTER COLUMN filiere_id DROP NOT NULL');
        DB::statement('ALTER TABLE classes ALTER COLUMN filiere_id DROP NOT NULL');
        Schema::table('classes', function (Blueprint $table): void {
            $table->foreign('filiere_id')->references('id')->on('filieres')->nullOnDelete();
            $table->unique(['departement_id', 'nom']);
        });
        Schema::table('etudiants_autorises', function (Blueprint $table): void {
            $table->dropColumn('filiere_id');
        });
    }

    /** Rattache à une filière les lignes qui n'en ont pas (unique filière du département, sinon « Filière à préciser »). */
    private function reprendre(string $table): void
    {
        $departements = DB::table($table)->whereNull('filiere_id')->distinct()->pluck('departement_id');
        foreach ($departements as $departementId) {
            $filieres = DB::table('filieres')->where('departement_id', $departementId)->pluck('id');
            $filiere = $filieres->count() === 1 ? $filieres->first() : DB::table('filieres')->where('departement_id', $departementId)->where('nom', self::A_PRECISER)->value('id');
            if ($filiere === null) {
                $filiere = (string) Str::uuid7();
                DB::table('filieres')->insert(['id' => $filiere, 'departement_id' => $departementId, 'nom' => self::A_PRECISER,
                    'description' => 'Créée automatiquement pour les classes et projets sans filière : renommez-la ou déplacez-les.', 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table($table)->whereNull('filiere_id')->where('departement_id', $departementId)->update(['filiere_id' => $filiere]);
        }
    }
};

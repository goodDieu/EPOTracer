<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reprise : un chef de département dont le compte a été supprimé n'est plus chef (fonction close à la date
 * de suppression). Le département attend qu'on désigne un nouveau chef.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('UPDATE chefs_departement c SET date_fin = u.deleted_at::date FROM utilisateurs u
            WHERE c.enseignant_id = u.id AND c.date_fin IS NULL AND u.deleted_at IS NOT NULL');
    }

    public function down(): void
    {
        // Rien à défaire : la date de fin reflète une suppression bien réelle.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Préférences d'affichage et de notification, propres à chaque utilisateur. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('utilisateurs', function (Blueprint $table): void {
            $table->jsonb('preferences')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('utilisateurs', function (Blueprint $table): void {
            $table->dropColumn('preferences');
        });
    }
};
